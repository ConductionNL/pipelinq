<?php

/**
 * Pipelinq ReceiptLogHistory.
 *
 * The receipt history of a transaction: its successful prints and mails, and the newest of each.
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
 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-a-transaction-page-shows-its-receipt-history
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Split and pick receipt log entries.
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-a-transaction-page-shows-its-receipt-history
 */
final class ReceiptLogHistory {

	/**
	 * The successful log entries, split into prints and mails.
	 *
	 * @param iterable<array<string, mixed>> $logs The log entries of a transaction.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} The prints, then the mails.
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-a-transaction-page-shows-its-receipt-history
	 */
	public function successful(iterable $logs): array {
		$prints = [];
		$mails  = [];
		foreach ($logs as $log) {
			if ((string)($log['status'] ?? 'success') === 'failed') {
				continue;
			}

			if ((string)($log['action'] ?? '') === 'email') {
				$mails[] = $log;
				continue;
			}

			$prints[] = $log;
		}

		return [$prints, $mails];
	}//end successful()


	/**
	 * The newest of some receipt log entries, by printedAt.
	 *
	 * @param array<int, array<string, mixed>> $logs The entries.
	 *
	 * @return array<string, mixed> The newest entry, or [] for none.
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-a-transaction-page-shows-its-receipt-history
	 */
	public function newest(array $logs): array {
		$newest = [];
		foreach ($logs as $log) {
			if (strcmp((string)($log['printedAt'] ?? ''), (string)($newest['printedAt'] ?? '')) > 0) {
				$newest = $log;
			}
		}

		return $newest;
	}//end newest()

}//end class
