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
 * third parties; a sink flagged as the municipality's own system is exempt, and
 * its caller does not ask the guard. A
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
	 * The result of a check that could not be read: the contact is refused, with no hash to audit.
	 */
	private const UNRESOLVED = '';

	/**
	 * Whether this guard already logged that it checks nothing because a schema is not configured.
	 *
	 * @var boolean
	 */
	private bool $idleLogged = false;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig               $appConfig     App config.
	 * @param LoggerInterface          $logger        Logger.
	 * @param ObjectServiceInterface   $objectService OpenRegister's published object service.
	 * @param OptOutService            $optOut        Reads the active opt-out restrictions.
	 * @param BsnAuditServiceInterface $audit         Writes the audit entry of a refusal.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly OptOutService $optOut,
		private readonly BsnAuditServiceInterface $audit,
	) {
	}//end __construct()

	/**
	 * Whether a contact may be passed to a sink; a refusal is audited.
	 *
	 * @param array<string, mixed> $contact The contact, with its `id` (or `@self.id`).
	 * @param string               $sink    One of the SINK_* constants.
	 *
	 * @return bool True when the transfer is allowed.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function mayTransfer(array $contact, string $sink): bool {
		$contactId = (string) ($contact['@self']['id'] ?? $contact['id'] ?? '');
		if ($this->isIdle(sink: $sink) === true) {
			return true;
		}

		$shieldedHash = $this->checkedShieldedHash(contactId: $contactId, sink: $sink);
		if ($shieldedHash === null) {
			return true;
		}

		$this->logger->warning(self::REFUSAL_MESSAGE, ['contactId' => $contactId, 'sink' => $sink]);
		$this->recordRefusal(bsnHash: $shieldedHash, contactId: $contactId, sink: $sink);
		return false;
	}//end mayTransfer()

	/**
	 * Whether the guard has nothing to check because the BRP person or opt-out schema is not configured.
	 *
	 * Without those schemas no opt-out can be registered, so no contact can be shielded and the transfer
	 * is allowed. The first time per guard an administrator is told in the log that the guard is idle.
	 *
	 * @param string $sink The sink asked for, for the log line.
	 *
	 * @return bool True when a schema is missing.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	private function isIdle(string $sink): bool {
		$missing = [];
		foreach (['brpPersoon_schema', 'optOutVlag_schema'] as $key) {
			if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') === '') {
				$missing[] = $key;
			}
		}

		if ($missing === []) {
			return false;
		}

		if ($this->idleLogged === false) {
			$this->idleLogged = true;
			$this->logger->warning(
				'Third-party transfer guard is idle: no opt-out can be checked until these schemas are configured',
				['missing' => $missing, 'sink' => $sink]
			);
		}

		return true;
	}//end isIdle()

	/**
	 * The contacts that may be passed to a sink; every refused one is audited.
	 *
	 * @param array<int, array<string, mixed>> $contacts The contacts.
	 * @param string                           $sink     One of the SINK_* constants.
	 *
	 * @return list<array<string, mixed>> The allowed contacts, in their order.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function transferable(array $contacts, string $sink): array {
		return array_values(
			array_filter(
				$contacts,
				fn (array $contact): bool => $this->mayTransfer(contact: $contact, sink: $sink)
			)
		);
	}//end transferable()

	/**
	 * The shielding hash, null when the contact is not shielded, or an empty string
	 * when the check itself failed (the contact is then refused too).
	 *
	 * @param string $contactId The contact UUID.
	 * @param string $sink      The sink asked for, for the log line.
	 *
	 * @return string|null The hash that refuses the transfer, or null.
	 */
	private function checkedShieldedHash(string $contactId, string $sink): ?string {
		try {
			return $this->shieldedHash(contactId: $contactId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Third-party transfer refused: opt-out check failed',
				['contactId' => $contactId, 'sink' => $sink, 'error' => $e->getMessage()]
			);
			return self::UNRESOLVED;
		}
	}//end checkedShieldedHash()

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
		$hashes = [];
		foreach ($this->linkedPersons(contactId: $contactId) as $person) {
			$hash = (string) ($this->toArray(value: $person)['bsnHash'] ?? '');
			if ($hash !== '') {
				$hashes[] = $hash;
			}
		}

		return array_values(array_unique($hashes));
	}//end linkedHashes()

	/**
	 * The BRP persons linked to a contact (`gekoppeldContact`).
	 *
	 * @param string $contactId The contact UUID.
	 *
	 * @return iterable<mixed> The stored persons; none when the contact or the schema is unknown.
	 */
	private function linkedPersons(string $contactId): iterable {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($contactId === '' || $schema === '') {
			return [];
		}

		$filters = ['gekoppeldContact' => $contactId, 'register' => $this->resolvedRegisterId(), 'schema' => $schema];
		return ($this->getObjectService()->findAll(config: ['filters' => $filters]) ?? []);
	}//end linkedPersons()

	/**
	 * Write the audit entry of a refused transfer.
	 *
	 * @param string $bsnHash   The hash of the shielded person (empty when the check itself failed).
	 * @param string $contactId The refused contact, named in the reason when there is no hash.
	 * @param string $sink      The sink that was refused.
	 *
	 * @return void
	 */
	private function recordRefusal(string $bsnHash, string $contactId, string $sink): void {
		$reason = 'Doorgifte aan derden: '.$sink;
		if ($bsnHash === self::UNRESOLVED) {
			$reason .= ' (opt-out check failed for contact '.$contactId.')';
		}

		$this->audit->recordLookup(
			actor: 'system',
			lookup: new LookupAudit(
				subject: new LookupSubject(rawBsn: '', bsnHash: $bsnHash),
				reason: new LookupReason(
					verzoekreden: $reason,
					purposeBinding: 'REQ-BSN-006-03',
					linkedRequest: null,
					vogScreening: false
				),
				result: new LookupResult(outcome: 'refused-third-party', action: 'third-party-transfer-refused')
			)
		);
	}//end recordRefusal()
}//end class
