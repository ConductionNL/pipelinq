<?php

/**
 *  Pipelinq billing entry marking.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * Marks time entries pending, synced or failed after a handoff and persists them.
 * The host class provides the object service and logger.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait MarksBillingEntries {

	/**
	 * Persist a mutated time entry back to OpenRegister.
	 *
	 * @param array<string, mixed> $entry The mutated time entry data.
	 *
	 * @return void
	 */
	private function persistEntry(array $entry): void {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		$uuid = (string)($entry['id'] ?? '');
		if ($register === '' || $schema === '' || $uuid === '') {
			return;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return;
		}

		try {
			$objectService->saveObject(
				object: $entry,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TimeBillingHandoffService: failed to persist time entry billing status',
				['exception' => $e->getMessage(), 'uuid' => $uuid]
			);
		}//end try
	}//end persistEntry()

	/**
	 * Mark every entry `synced` against the invoice and return the synced outcome.
	 *
	 * @param array<int, array<string, mixed>> $entries The batch entries.
	 * @param array<string, mixed> $outcome The intake result and the deterministic batch id.
	 *
	 * @return array<string, mixed> The synced outcome.
	 */
	private function markSynced(array $entries, array $outcome): array {
		$batchId = (string) $outcome['batchId'];
		$result = $outcome['result'];
		$invoiceId = (string)($result['invoiceId'] ?? '');
		$invoiceNumber = (string)($result['invoiceNumber'] ?? '');
		$duplicated = (bool)($result['duplicated'] ?? false);

		$this->stampSynced(entries: $entries, invoiceId: $invoiceId);

		return [
			'status' => 'synced',
			'batchId' => $batchId,
			'invoiceId' => $invoiceId,
			'invoiceNumber' => $invoiceNumber,
			'duplicated' => $duplicated,
			'entryCount' => count($entries),
		];
	}//end markSynced()

	/**
	 * Stamp every entry `pending` with the batch id and persist it.
	 *
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 * @param string $batchId The deterministic batch id.
	 *
	 * @return array<int, array<string, mixed>> The stamped entries.
	 */
	private function markPending(array $entries, string $batchId): array {
		foreach ($entries as &$entry) {
			$entry['billingSyncStatus'] = 'pending';
			$entry['billingBatchId'] = $batchId;
			$this->persistEntry(entry: $entry);
		}

		unset($entry);

		return $entries;
	}//end markPending()

	/**
	 * Settle a batch after the intake call: failed, conflict/unmapped, or synced.
	 *
	 * @param array<string, mixed> $outcome The intake result or failure outcome.
	 * @param array{entries: array<int, array<string, mixed>>, clientName: string, clientId: string} $batch The batch entries,
	 *                                                                                               the client's name and UUID.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function settleBatch(array $outcome, array $batch): array {
		if (($outcome['status'] ?? '') === 'failed') {
			return $this->failBatch(batch: $batch, outcome: $outcome);
		}

		if (isset($outcome['status']) === true) {
			return $outcome;
		}

		return $this->markSynced(entries: $batch['entries'], outcome: $outcome);
	}//end settleBatch()

	/**
	 * Mark every entry `synced` with the invoice id and persist it.
	 *
	 * @param array<int, array<string, mixed>> $entries The batch entries.
	 * @param string $invoiceId The shillinq invoice id.
	 *
	 * @return void
	 */
	private function stampSynced(array $entries, string $invoiceId): void {
		foreach ($entries as $entry) {
			$entry['billingSyncStatus'] = 'synced';
			$entry['billingInvoiceId'] = $invoiceId;
			$this->persistEntry(entry: $entry);
		}
	}//end stampSynced()
}//end trait
