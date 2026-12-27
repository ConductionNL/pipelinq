<?php

/**
 *  Pipelinq billing handoff payload.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\ClientBillingPeriod;

/**
 * Builds the billing intake request for a client period: the batch id and the entry rows.
 * The host class provides the CastingPayloadToArray trait.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait BuildsBillingPayload {

	/**
	 * Compute the deterministic UUIDv5 batch id.
	 *
	 * @param ClientBillingPeriod $period The client and period.
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 *
	 * @return string The deterministic batch id.
	 */
	private function computeBatchId(ClientBillingPeriod $period, array $entries): string {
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
	}//end computeBatchId()

	/**
	 * Build the period and entries part of the shillinq time-intake request body.
	 *
	 * The caller puts the batch id and organisation reference in front of it.
	 *
	 * @param ClientBillingPeriod $period The client and period.
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 *
	 * @return array<string, mixed> The intake request body without batch id and organisation reference.
	 */
	private function buildPayload(ClientBillingPeriod $period, array $entries): array {
		return [
			'currency' => $this->appConfig->getValueString(AppIdentity::APP_ID, 'currency', 'EUR'),
			'billingModel' => self::BILLING_MODEL,
			'period' => [
				'start' => $period->periodStart,
				'end' => $period->periodEnd,
			],
			// Always null in the MVP — shillinq's rate cards resolve
			// defaults (design.md, deferred question resolved provisionally).
			'rateCardId' => null,
			// Batching is per client + period, not per project, so no single
			// batch-level project applies; each entry carries its own.
			'projectRef' => null,
			'notes' => '',
			'entries' => array_map(fn (array $entry): array => $this->entryPayload(entry: $entry), array_values($entries)),
			// Expenses are accepted-and-ignored by this slice (proposal.md).
			'expenses' => [],
		];
	}//end buildPayload()

	/**
	 * Build one time entry of the shillinq time-intake request body.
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
			'minutes' => (int)round(((float)($entry['hours'] ?? 0)) * 60),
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
}//end trait
