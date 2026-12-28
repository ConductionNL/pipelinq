<?php

/**
 * Pipelinq ComplianceWithdrawal.
 *
 * Consent withdrawal and delivery opt-out of the compliance service.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\BlastDeliveryCollection;
use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use OCA\Pipelinq\Util\ObjectServiceTarget;
use Throwable;

/**
 * Consent withdrawal and delivery opt-out of the compliance service.
 *
 * @spec exclude shared plumbing of ComplianceService, no spec surface of its own.
 */
trait ComplianceWithdrawal {
	/**
	 * Default BlastDelivery schema slug — used by withdrawal to skip
	 * queued rows. Wired through to BlastService in member 04.
	 */
	private const DEFAULT_BLAST_DELIVERY_SCHEMA_SLUG = 'blastDelivery';

	/**
	 * Delivery statuses that should be transitioned to
	 * "unsubscribed-before-send" on a withdrawal — the queue is still
	 * upstream of the provider, so the message has not left the system.
	 *
	 * @var array<int, string>
	 */
	private const QUEUED_DELIVERY_STATUSES = ['queued'];

	/**
	 * The withdrawal-side delivery status applied by
	 * `recordConsentWithdrawal()` to queued rows.
	 */
	private const STATUS_UNSUBSCRIBED_BEFORE_SEND = 'unsubscribed-before-send';

	/**
	 * Withdraw consent for a (contact, channel) pair and skip any
	 * queued BlastDelivery rows for that contact.
	 *
	 * Sets `withdrawnAt` to the current UTC ISO-8601 timestamp and
	 * `withdrawnReason` to the supplied reason. Queued BlastDelivery
	 * rows for the contact are transitioned to
	 * `"unsubscribed-before-send"` so they are skipped before the
	 * provider receives them. Member 04 wires the deeper BlastService
	 * counter roll-up; until then this method updates the rows directly
	 * via ObjectService so the audit trail is preserved on the
	 * delivery rows themselves.
	 *
	 * Idempotent: a record that is already withdrawn is left unchanged.
	 * A missing ConsentRecord is created so the audit ledger always
	 * reflects the withdrawal event — this matches GDPR Art. 7(3) which
	 * grants a withdrawal even when consent was never formally captured.
	 *
	 * @param string $contactId Contact UUID / slug.
	 * @param string $channel "email" or "sms".
	 * @param string $reason Withdrawal reason
	 *                       ("user-unsubscribed", "bounce-hard",
	 *                       "bounce-soft-x5", "admin-removed",
	 *                       "complaint").
	 * @param string|null $sourceBlastId Blast UUID that triggered the
	 *                                   withdrawal (for audit context).
	 * @param string|null $listId MailingList id when the withdrawal ends one
	 *                            list membership; null withdraws the
	 *                            channel-wide record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-consent-withdrawal-propagates
	 * @spec openspec/changes/archive/2026-11-28-opt-out-before-send/specs/consent-in-integriq/spec.md#requirement-pipelinq-writes-every-wish-to-integriq-req-cii-003
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) One branch over: the integriq write-through
	 *   (opt-out-before-send) returns early before the unchanged local ledger path.
	 */
	public function recordConsentWithdrawal(
		string $contactId,
		string $channel,
		string $reason,
		?string $sourceBlastId = null,
		?string $listId = null,
	): void {
		$channel = strtolower(trim($channel));
		if ($contactId === '' || $channel === '' || $reason === '') {
			return;
		}

		$this->withdrawConsent(
			withdrawal: new ConsentWithdrawal(
				key: new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: $listId),
				reason: $reason,
				sourceBlastId: $sourceBlastId,
				withdrawnAt: gmdate('Y-m-d\TH:i:s\Z'),
			)
		);
	}//end recordConsentWithdrawal()

	/**
	 * Record a withdrawal: in integriq after the cutover, otherwise on the
	 * pipelinq ConsentRecord; either way the contact's queued deliveries
	 * are transitioned and the withdrawal is logged.
	 *
	 * A bounce is not a wish and stays in pipelinq, as does a wish integriq
	 * did not take.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function withdrawConsent(ConsentWithdrawal $withdrawal): void {
		if ($this->withdrawnInIntegriq(withdrawal: $withdrawal) === true) {
			$this->transitionDeliveriesOf(withdrawal: $withdrawal);
			$this->logIntegriqWithdrawal(withdrawal: $withdrawal);
			return;
		}

		$this->writeWithdrawal(withdrawal: $withdrawal);
		$this->transitionDeliveriesOf(withdrawal: $withdrawal);
		$this->logWithdrawal(withdrawal: $withdrawal);
	}//end withdrawConsent()

	/**
	 * Whether integriq is active and took the withdrawal.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return bool True when integriq holds it now.
	 */
	private function withdrawnInIntegriq(ConsentWithdrawal $withdrawal): bool {
		$key = $withdrawal->key;
		return $this->integriq->isActive() === true
			&& $this->integriq->recordWithdrawal(
				contactId: $key->contactId,
				channel: $key->channel,
				reason: $withdrawal->reason,
				listId: $key->listId
			) === true;
	}//end withdrawnInIntegriq()

	/**
	 * Transition the withdrawn contact's queued deliveries.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function transitionDeliveriesOf(ConsentWithdrawal $withdrawal): void {
		$this->transitionQueuedDeliveries(contactId: $withdrawal->key->contactId, sourceBlastId: $withdrawal->sourceBlastId);
	}//end transitionDeliveriesOf()

	/**
	 * Write a withdrawal on the pipelinq ConsentRecord: a ledger row when
	 * there is none, nothing when it was already withdrawn (the first
	 * withdrawal timestamp is kept), the withdrawal otherwise.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function writeWithdrawal(ConsentWithdrawal $withdrawal): void {
		$record = $this->findConsentRecord(key: $withdrawal->key);
		if ($record === null) {
			$this->persistWithdrawalLedger(withdrawal: $withdrawal);
			return;
		}

		if ($this->isWithdrawnRecord(record: $record) === true) {
			$this->logAlreadyWithdrawn(withdrawal: $withdrawal);
			return;
		}

		$record['withdrawnAt'] = $withdrawal->withdrawnAt;
		$record['withdrawnReason'] = $withdrawal->reason;
		$this->persistConsentObject(payload: $record, id: $this->extractObjectId(payload: $record));
	}//end writeWithdrawal()

	/**
	 * Whether a ConsentRecord already carries a withdrawal.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return bool True when `withdrawnAt` is a non-blank string.
	 */
	private function isWithdrawnRecord(array $record): bool {
		$existingWithdrawnAt = $record['withdrawnAt'] ?? null;
		return (is_string($existingWithdrawnAt) === true && trim($existingWithdrawnAt) !== '');
	}//end isWithdrawnRecord()

	/**
	 * Log a withdrawal of a record that was already withdrawn.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function logAlreadyWithdrawn(ConsentWithdrawal $withdrawal): void {
		$this->logger->info(
			'ComplianceService.recordConsentWithdrawal: already withdrawn',
			[
				'contactId' => $withdrawal->key->contactId,
				'channel' => $withdrawal->key->channel,
				'listId' => $withdrawal->key->listId,
				'sourceBlastId' => $withdrawal->sourceBlastId,
			]
		);
	}//end logAlreadyWithdrawn()

	/**
	 * Log a withdrawal that integriq took.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function logIntegriqWithdrawal(ConsentWithdrawal $withdrawal): void {
		$this->logger->info(
			'ComplianceService.recordConsentWithdrawal: withdrawal recorded in integriq',
			[
				'contactId' => $withdrawal->key->contactId,
				'channel' => $withdrawal->key->channel,
				'listId' => $withdrawal->key->listId,
				'reason' => $withdrawal->reason,
			]
		);
	}//end logIntegriqWithdrawal()

	/**
	 * Log a withdrawal recorded in pipelinq.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function logWithdrawal(ConsentWithdrawal $withdrawal): void {
		$this->logger->info(
			'ComplianceService.recordConsentWithdrawal: withdrawal recorded',
			[
				'contactId' => $withdrawal->key->contactId,
				'channel' => $withdrawal->key->channel,
				'listId' => $withdrawal->key->listId,
				'reason' => $withdrawal->reason,
				'sourceBlastId' => $withdrawal->sourceBlastId,
			]
		);
	}//end logWithdrawal()

	/**
	 * Persist a ConsentRecord, creating it when no id is supplied.
	 *
	 * One saver for the create and the update path, so the register/schema
	 * resolution and the failure logging cannot drift apart between them.
	 *
	 * @param array<string, mixed> $payload Record payload.
	 * @param string|null $id Existing record id, or null to create.
	 *
	 * @return void
	 */
	private function persistConsentObject(array $payload, ?string $id): void {
		$register = $this->getRegisterSlug();
		$schema = $this->getConsentRecordSchemaSlug();
		if ($register === '' || $schema === '') {
			return;
		}

		$this->writeConsentObject(payload: $payload, id: $id, register: $register, schema: $schema);
	}//end persistConsentObject()

	/**
	 * Update (with an id) or create the consent object, logging a failed write.
	 *
	 * Update and create stay two different calls, as they were before
	 * mailing lists existed. `saveObject(uuid:)` would serve both, but
	 * swapping the update path onto it changes which OpenRegister code
	 * path a withdrawal takes, and a consent withdrawal is not the place
	 * to find out what else that changed.
	 *
	 * @param array<string, mixed> $payload The consent payload.
	 * @param string|null $id The existing object id, or null to create.
	 * @param string $register The register slug.
	 * @param string $schema The consentRecord schema slug.
	 *
	 * @return void
	 */
	private function writeConsentObject(array $payload, string|null $id, string $register, string $schema): void {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		try {
			if ($id !== null && $id !== '') {
				$objectService->updateObject(id: $id, object: $payload, register: $register, schema: $schema);
				return;
			}

			$objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->warning('ComplianceService.persistConsentObject: write failed', ['id' => $id, 'exception' => $e->getMessage()]);
		}//end try
	}//end writeConsentObject()

	/**
	 * Write a synthetic ConsentRecord at withdrawal time when none existed.
	 *
	 * Preserves the audit ledger for GDPR Art. 7(3), which grants a
	 * withdrawal even where consent was never formally captured. The list
	 * id is written only when the withdrawal is scoped to one list.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return void
	 */
	private function persistWithdrawalLedger(ConsentWithdrawal $withdrawal): void {
		$payload = $this->withdrawalLedgerRow(withdrawal: $withdrawal);
		$listId = $withdrawal->key->listId;
		if ($listId !== null && $listId !== '') {
			$payload['listId'] = $listId;
		}

		$this->persistConsentObject(payload: $payload, id: null);
	}//end persistWithdrawalLedger()

	/**
	 * The ledger row of a withdrawal without a prior ConsentRecord.
	 *
	 * @param ConsentWithdrawal $withdrawal The withdrawal.
	 *
	 * @return array<string, mixed> The row, without a list id.
	 */
	private function withdrawalLedgerRow(ConsentWithdrawal $withdrawal): array {
		return [
			'contactId' => $withdrawal->key->contactId,
			'channel' => $withdrawal->key->channel,
			'lawfulBasis' => 'consent',
			'consentSource' => 'auto-withdrawal-ledger',
			'consentedAt' => $withdrawal->withdrawnAt,
			'withdrawnAt' => $withdrawal->withdrawnAt,
			'withdrawnReason' => $withdrawal->reason,
			'softBounceCount' => 0,
		];
	}//end withdrawalLedgerRow()

	/**
	 * Transition queued BlastDelivery rows for the contact to
	 * `unsubscribed-before-send` so they are skipped on dispatch.
	 *
	 * Member 04 wires this through BlastService::transitionQueuedDeliveries
	 * for centralised counter roll-up. Until that lands the rows are
	 * updated directly so the audit trail and skip behaviour are still
	 * correct end-to-end.
	 *
	 * @param string $contactId Contact UUID / slug.
	 * @param string|null $sourceBlastId Blast UUID for audit context.
	 *
	 * @return void
	 */
	private function transitionQueuedDeliveries(string $contactId, ?string $sourceBlastId): void {
		$register = $this->getRegisterSlug();
		$schema = $this->getBlastDeliverySchemaSlug();
		if ($register === '' || $schema === '') {
			return;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		$deliveries = new BlastDeliveryCollection(objectService: $objectService, register: $register, schema: $schema);
		$rows = $this->findContactDeliveries(deliveries: $deliveries, contactId: $contactId);
		foreach ($rows as $row) {
			$array = $this->toArray(value: $row);
			if ($this->isTransitionable(delivery: $array, sourceBlastId: $sourceBlastId) === false) {
				continue;
			}

			$this->markUnsubscribedBeforeSend(deliveries: $deliveries, delivery: $array);
		}
	}//end transitionQueuedDeliveries()

	/**
	 * Every BlastDelivery row of a contact, or none when the lookup fails.
	 *
	 * @param BlastDeliveryCollection $deliveries The BlastDelivery collection.
	 * @param string                  $contactId  Contact UUID / slug.
	 *
	 * @return mixed The rows (a list from OpenRegister), or an empty array on failure.
	 */
	private function findContactDeliveries(BlastDeliveryCollection $deliveries, string $contactId): mixed {
		try {
			$rows = $deliveries->objectService->findAll(
				config: ['filters' => $this->deliveryFilters(deliveries: $deliveries, contactId: $contactId)]
			);
		} catch (Throwable $e) {
			$this->logger->info(
				'ComplianceService.transitionQueuedDeliveries: findAll failed',
				[
					'contactId' => $contactId,
					'exception' => $e->getMessage(),
				]
			);
			return [];
		}

		return ($rows ?? []);
	}//end findContactDeliveries()

	/**
	 * The findAll filters that select one contact's BlastDelivery rows.
	 *
	 * @param BlastDeliveryCollection $deliveries The BlastDelivery collection.
	 * @param string                  $contactId  Contact UUID / slug.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function deliveryFilters(BlastDeliveryCollection $deliveries, string $contactId): array {
		return [
			'contactId' => $contactId,
			'register' => $deliveries->register,
			'schema' => $deliveries->schema,
		];
	}//end deliveryFilters()

	/**
	 * Whether a delivery is still queued and, when a sourcing blast is
	 * pinned, does not belong to a different blast.
	 *
	 * @param array<string, mixed> $delivery      The delivery payload.
	 * @param string|null          $sourceBlastId Blast UUID that triggered the withdrawal.
	 *
	 * @return bool True when the delivery should move to unsubscribed-before-send.
	 */
	private function isTransitionable(array $delivery, ?string $sourceBlastId): bool {
		if ($delivery === []) {
			return false;
		}

		$status = strtolower((string)($delivery['status'] ?? ''));
		if (in_array($status, self::QUEUED_DELIVERY_STATUSES, true) === false) {
			return false;
		}

		// A delivery of a different blast than the sourcing one is left alone.
		return $this->isOtherBlast(delivery: $delivery, sourceBlastId: $sourceBlastId) === false;
	}//end isTransitionable()

	/**
	 * Whether a sourcing blast is pinned and the delivery belongs to a different one.
	 *
	 * @param array<string, mixed> $delivery      The delivery payload.
	 * @param string|null          $sourceBlastId Blast UUID that triggered the withdrawal.
	 *
	 * @return bool True when the delivery is another blast's.
	 */
	private function isOtherBlast(array $delivery, ?string $sourceBlastId): bool {
		if ($sourceBlastId === null || $sourceBlastId === '') {
			return false;
		}

		$rowBlast = (string)($delivery['blastId'] ?? '');
		return $rowBlast !== '' && $rowBlast !== $sourceBlastId;
	}//end isOtherBlast()

	/**
	 * Move one delivery to unsubscribed-before-send; a delivery without an
	 * id is left alone and a failed write is logged.
	 *
	 * @param BlastDeliveryCollection $deliveries The BlastDelivery collection.
	 * @param array<string, mixed>    $delivery   The delivery payload.
	 *
	 * @return void
	 */
	private function markUnsubscribedBeforeSend(BlastDeliveryCollection $deliveries, array $delivery): void {
		$id = $this->extractObjectId(payload: $delivery);
		if ($id === '') {
			return;
		}

		$delivery['status'] = self::STATUS_UNSUBSCRIBED_BEFORE_SEND;
		$delivery['unsubscribedAt'] = gmdate('Y-m-d\TH:i:s\Z');

		try {
			$deliveries->objectService->updateObject(
				id: $id,
				object: $delivery,
				register: $deliveries->register,
				schema: $deliveries->schema,
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ComplianceService.transitionQueuedDeliveries: updateObject failed',
				[
					'id' => $id,
					'exception' => $e->getMessage(),
				]
			);
		}
	}//end markUnsubscribedBeforeSend()

	/**
	 * Resolve the BlastDelivery schema slug from app config.
	 *
	 * @return string Schema slug.
	 */
	private function getBlastDeliverySchemaSlug(): string {
		$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'blast_delivery_schema', '');
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_BLAST_DELIVERY_SCHEMA_SLUG;
	}//end getBlastDeliverySchemaSlug()
}//end trait
