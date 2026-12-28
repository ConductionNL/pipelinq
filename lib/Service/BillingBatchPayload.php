<?php

/**
 * Pipelinq BillingBatchPayload.
 *
 * Builds the shillinq time-intake request body and its deterministic batch id.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The request body for a billing batch and the id that makes a re-send a replay.
 *
 * The batch id is a UUIDv5 over (client UUID, period start and end, sorted entry
 * UUIDs), so the same selection always yields the same id.
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */
class BillingBatchPayload {

	/**
	 * The namespace UUID of the batch id (RFC 4122 URL namespace).
	 */
	private const BATCH_NAMESPACE_UUID = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

	/**
	 * The billing model the intake receives; time and materials is the only one sent.
	 */
	private const BILLING_MODEL = 't_and_m';

	/**
	 * Build the intake request body without batch id and organisation reference.
	 *
	 * @param ClientBillingPeriod $period The client and period.
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 * @param string $currency The currency code of the batch.
	 *
	 * @return array<string, mixed> The intake request body.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function body(ClientBillingPeriod $period, array $entries, string $currency): array {
		return [
			'currency' => $currency,
			'billingModel' => self::BILLING_MODEL,
			'period' => [
				'start' => $period->periodStart,
				'end' => $period->periodEnd,
			],
			// Always null in the MVP: shillinq's rate cards resolve defaults.
			'rateCardId' => null,
			// Batching is per client and period, so each entry carries its own project.
			'projectRef' => null,
			'notes' => '',
			'entries' => array_map(fn (array $entry): array => $this->entryPayload(entry: $entry), array_values($entries)),
			// Expenses are accepted and ignored by this slice.
			'expenses' => [],
		];
	}//end body()

	/**
	 * Compute the deterministic UUIDv5 batch id.
	 *
	 * @param ClientBillingPeriod $period The client and period.
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 *
	 * @return string The deterministic batch id.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function batchId(ClientBillingPeriod $period, array $entries): string {
		$entryIds = array_map(
			static fn (array $entry): string => (string)($entry['id'] ?? ''),
			$entries
		);
		sort($entryIds);

		$name = sprintf(
			'pipelinq:billing-batch:%s:%s:%s:%s',
			$period->clientId,
			$period->periodStart,
			$period->periodEnd,
			implode(',', $entryIds)
		);

		return $this->uuidV5(namespace: self::BATCH_NAMESPACE_UUID, name: $name);
	}//end batchId()

	/**
	 * Build one time entry of the intake request body.
	 *
	 * @param array<string, mixed> $entry The selected time entry.
	 *
	 * @return array<string, mixed> The entry as the intake request carries it.
	 */
	private function entryPayload(array $entry): array {
		$projectRef = (string)($entry['project'] ?? '');
		if ($projectRef === '') {
			$projectRef = null;
		}

		return [
			'externalId' => (string)($entry['id'] ?? ''),
			'date' => (string)($entry['date'] ?? ''),
			'minutes' => (int)round(((float)($entry['hours'] ?? 0)) * 60.0),
			'description' => (string)($entry['description'] ?? ($entry['title'] ?? '')),
			'hourlyRate' => null,
			'rateRef' => null,
			'projectRef' => $projectRef,
		];
	}//end entryPayload()

	/**
	 * Compute an RFC 4122 UUIDv5 (name-based, SHA-1) without an external
	 * dependency (the app has no ramsey/uuid requirement).
	 *
	 * @param string $namespace The namespace UUID.
	 * @param string $name The name to hash within the namespace.
	 *
	 * @return string The UUIDv5 string.
	 */
	private function uuidV5(string $namespace, string $name): string {
		$namespaceHex = str_replace(['-', '{', '}'], '', $namespace);
		$namespaceBin = '';
		for ($i = 0, $length = strlen($namespaceHex); $i < $length; $i += 2) {
			$namespaceBin .= chr((int)hexdec($namespaceHex[$i] . $namespaceHex[$i + 1]));
		}

		$hash = sha1($namespaceBin . $name);

		return sprintf(
			'%08s-%04s-%04x-%04x-%12s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			(hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000,
			(hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000,
			substr($hash, 20, 12)
		);
	}//end uuidV5()
}//end class
