<?php

/**
 * Pipelinq ThirdPartyTransferGuard.
 *
 * Decides whether a contact's data may be passed to a third party, and audits
 * every refusal.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Service\BsnAudit\LookupAudit;
use OCA\Pipelinq\Service\BsnAudit\LookupReason;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\BsnAudit\LookupSubject;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The one guard every outbound path asks before a contact leaves the municipality.
 *
 * External sinks (a CRM sync, the webhook and n8n outbox, the BI export) count as
 * third parties; a sink flagged as the municipality's own system is exempt. A
 * contact is refused when a BRP person linked to it carries an active opt-out
 * whose restrictions include `commerciele-derden`. When the flags cannot be read
 * the contact is refused too: data is never passed on unchecked.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */
class ThirdPartyTransferGuard {
	use InjectedObjectService;
	use ResolvesRegister;
	use SerialisedToArray;

	/**
	 * The message a refused transfer carries.
	 */
	public const REFUSAL_MESSAGE = 'Doorgifte aan derden niet toegestaan voor dit Contact (BRP-geheimhouding)';

	/**
	 * The opt-out restriction that shields a person from third parties.
	 */
	public const RESTRICTION = 'commerciele-derden';

	/**
	 * Sink: a contact sync to an external CRM.
	 */
	public const SINK_CRM = 'crm-sync';

	/**
	 * Sink: the webhook and n8n outbox.
	 */
	public const SINK_OUTBOX = 'webhook-outbox';

	/**
	 * Sink: the BI export.
	 */
	public const SINK_BI_EXPORT = 'bi-export';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig               $appConfig     App config.
	 * @param LoggerInterface          $logger        Logger.
	 * @param ObjectServiceInterface   $objectService OpenRegister's published object service.
	 * @param OptOutServiceInterface   $optOut        Reads the active opt-out restrictions.
	 * @param BsnAuditServiceInterface $audit         Writes the audit entry of a refusal.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly OptOutServiceInterface $optOut,
		private readonly BsnAuditServiceInterface $audit,
	) {
	}//end __construct()

	/**
	 * Whether a contact may be passed to a sink; a refusal is audited.
	 *
	 * @param array<string, mixed> $contact   The contact, with its `id` (or `@self.id`).
	 * @param string               $sink      One of the SINK_* constants.
	 * @param bool                 $ownSystem True when the sink is flagged as the municipality's own system.
	 *
	 * @return bool True when the transfer is allowed.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function mayTransfer(array $contact, string $sink, bool $ownSystem=false): bool {
		if ($ownSystem === true) {
			return true;
		}

		$contactId = (string) ($contact['@self']['id'] ?? $contact['id'] ?? '');
		try {
			$shieldedHash = $this->shieldedHash(contactId: $contactId);
		} catch (Throwable $e) {
			$this->logger->error('Third-party transfer refused: opt-out check failed', ['contactId' => $contactId, 'sink' => $sink, 'error' => $e->getMessage()]);
			$this->recordRefusal(bsnHash: 'unresolved', sink: $sink);
			return false;
		}

		if ($shieldedHash === null) {
			return true;
		}

		$this->logger->warning(self::REFUSAL_MESSAGE, ['contactId' => $contactId, 'sink' => $sink]);
		$this->recordRefusal(bsnHash: $shieldedHash, sink: $sink);
		return false;
	}//end mayTransfer()

	/**
	 * The contacts that may be passed to a sink; every refused one is audited.
	 *
	 * @param array<int, array<string, mixed>> $contacts  The contacts.
	 * @param string                           $sink      One of the SINK_* constants.
	 * @param bool                             $ownSystem True when the sink is the municipality's own system.
	 *
	 * @return list<array<string, mixed>> The allowed contacts, in their order.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function transferable(array $contacts, string $sink, bool $ownSystem=false): array {
		return array_values(
			array_filter(
				$contacts,
				fn (array $contact): bool => $this->mayTransfer(contact: $contact, sink: $sink, ownSystem: $ownSystem)
			)
		);
	}//end transferable()

	/**
	 * The BSN hash of a linked person whose opt-out shields the contact, or null.
	 *
	 * @param string $contactId The contact UUID.
	 *
	 * @return string|null The shielding hash, or null when the contact is not shielded.
	 *
	 * @throws RuntimeException When the linked persons or their flags cannot be read.
	 */
	private function shieldedHash(string $contactId): ?string {
		foreach ($this->linkedHashes(contactId: $contactId) as $hash) {
			if (in_array(self::RESTRICTION, $this->optOut->restrictionsForHash(bsnHash: $hash), true) === true) {
				return $hash;
			}
		}

		return null;
	}//end shieldedHash()

	/**
	 * The BSN hashes of the BRP persons linked to a contact.
	 *
	 * @param string $contactId The contact UUID.
	 *
	 * @return list<string> The hashes.
	 */
	private function linkedHashes(string $contactId): array {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($contactId === '' || $schema === '') {
			return [];
		}

		$persons = $this->getObjectService()->findAll(
			config: [
				'filters' => [
					'gekoppeldContact' => $contactId,
					'register' => $this->resolvedRegisterId(),
					'schema' => $schema,
				],
			]
		);

		$hashes = [];
		foreach (($persons ?? []) as $person) {
			$hash = (string) ($this->toArray(value: $person)['bsnHash'] ?? '');
			if ($hash !== '') {
				$hashes[] = $hash;
			}
		}

		return array_values(array_unique($hashes));
	}//end linkedHashes()

	/**
	 * Write the audit entry of a refused transfer.
	 *
	 * @param string $bsnHash The hash of the shielded person ('unresolved' when the check itself failed).
	 * @param string $sink    The sink that was refused.
	 *
	 * @return void
	 */
	private function recordRefusal(string $bsnHash, string $sink): void {
		$this->audit->recordLookup(
			actor: 'system',
			lookup: new LookupAudit(
				subject: new LookupSubject(rawBsn: '', bsnHash: $bsnHash),
				reason: new LookupReason(
					verzoekreden: 'Doorgifte aan derden: '.$sink,
					purposeBinding: 'REQ-BSN-006-03',
					linkedRequest: null,
					vogScreening: false
				),
				result: new LookupResult(outcome: 'refused-third-party', action: 'third-party-transfer-refused')
			)
		);
	}//end recordRefusal()
}//end class
