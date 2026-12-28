<?php

/**
 * Pipelinq PosCustomerHistory.
 *
 * Summarises a customer's point-of-sale history.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * Summarises a customer's point-of-sale history: the sales totals, the newest
 * transactions with their line counts, and one transaction as a summary row.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait PosCustomerHistory {

	/**
	 * Summarise the real sales among transaction rows (drafts and parked carts excluded).
	 *
	 * @param array<int, mixed> $rows The transaction rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function summariseSales(array $rows): array {
		$history = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			$status = (string)($data['status'] ?? '');
			if (in_array($status, ['draft', 'parked'], true) === true) {
				continue;
			}

			$history[] = $this->summariseTransaction(data: $data);
		}

		return $history;
	}//end summariseSales()

	/**
	 * Sort history newest first, cap it and add each sale's line count.
	 *
	 * @param array<int, array<string, mixed>> $history  The summarised sales.
	 * @param int                              $cap      Max history rows.
	 * @param string                           $register The register.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function newestWithItemCounts(array $history, int $cap, string $register): array {
		usort(
			$history,
			static fn (array $a, array $b): int => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? ''))
		);

		$history = array_slice($history, 0, $cap);
		foreach ($history as $index => $row) {
			$history[$index]['itemCount'] = $this->countLines(transactionId: (string)$row['id'], register: $register);
		}

		return $history;
	}//end newestWithItemCounts()

	/**
	 * How many lines a sale has: the history's Items column.
	 *
	 * @param string $transactionId The sale.
	 * @param string $register      The register.
	 *
	 * @return int The number of lines; 0 when they cannot be read.
	 */
	private function countLines(string $transactionId, string $register): int {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'posTransactionLine_schema', '');
		if ($transactionId === '' || $schema === '') {
			return 0;
		}

		try {
			$lines = $this->getObjectService()->findAll(
				config: [
					'filters' => ['register' => $register, 'schema' => $schema, 'transaction' => $transactionId],
					'limit' => 500,
				]
			);
		} catch (Throwable $e) {
			return 0;
		}

		return count((array)$lines);
	}//end countLines()

	/**
	 * Summarise a transaction into the history-panel shape used by the UI.
	 *
	 * @param array<string, mixed> $data The raw transaction data.
	 *
	 * @return array<string, mixed> The summarised history row.
	 */
	private function summariseTransaction(array $data): array {
		$self = [];
		if (is_array($data['@self'] ?? null) === true) {
			$self = $data['@self'];
		}

		return [
			'id' => (string)($data['id'] ?? $data['uuid'] ?? ($self['id'] ?? '')),
			'reference' => (string)($data['reference'] ?? ''),
			'createdAt' => (string)($data['confirmedAt'] ?? $data['settledAt'] ?? ($self['created'] ?? '')),
			'total' => (float)($data['total'] ?? 0),
			'totalTax' => (float)($data['totalTax'] ?? 0),
			'tenderType' => (string)($data['tenderType'] ?? 'cash'),
			'status' => (string)($data['status'] ?? ''),
		];
	}//end summariseTransaction()
}//end trait
