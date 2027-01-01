<?php

/**
 * Pipelinq BulkJobRows.
 *
 * Turns the bulk jobs OpenRegister returns into the rows of the Bulk changes page.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BulkJob;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Keeps the client and contact jobs, newest first, and derives what a row shows.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
class BulkJobRows {
	/**
	 * Build the rows for the jobs of one register and its schemas.
	 *
	 * A reversal job is left out: it is shown on the job it undid.
	 *
	 * @param array<int, array<string, mixed>> $jobs     The jobs, as OpenRegister serialises them.
	 * @param string                           $register The register id.
	 * @param array<int, string>               $schemas  The client and contact schema ids.
	 * @param DateTimeInterface                $now      The moment the undo window is compared with.
	 *
	 * @return array<int, array<string, mixed>> The rows, newest first.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	public function rows(array $jobs, string $register, array $schemas, DateTimeInterface $now): array {
		$schemas = array_values(array_filter(array: array_map('strval', $schemas), callback: static fn (string $id): bool => $id !== ''));
		$kept    = array_values(
			array_filter(
				array: $jobs,
				callback: static fn (mixed $job): bool => is_array($job)
					&& (string) ($job['registerId'] ?? '') === $register
					&& in_array(needle: (string) ($job['schemaId'] ?? ''), haystack: $schemas, strict: true)
					&& empty($job['reversesJobId'])
			)
		);

		usort(
			array: $kept,
			callback: static fn (array $left, array $right): int => strcmp((string) ($right['created'] ?? ''), (string) ($left['created'] ?? ''))
		);

		return array_map(fn (array $job): array => $this->row(job: $job, now: $now), $kept);
	}//end rows()

	/**
	 * One row.
	 *
	 * @param array<string, mixed> $job The job.
	 * @param DateTimeInterface    $now The moment the undo window is compared with.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $job, DateTimeInterface $now): array {
		$properties = $job['parameters']['properties'] ?? [];
		$fields     = [];
		if (is_array($properties) === true && array_is_list($properties) === false) {
			$fields = array_keys($properties);
		}

		$until = null;
		if (is_string($job['reversibleUntil'] ?? null) === true && $job['reversibleUntil'] !== '') {
			$until = $job['reversibleUntil'];
		}

		$undone     = empty($job['reversedByJobId']) === false;

		return [
			'id'        => $job['id'] ?? null,
			'created'   => $job['created'] ?? null,
			'state'     => $this->stateOf(job: $job, undone: $undone),
			'fields'    => implode(separator: ', ', array: $fields),
			'records'   => $this->changedCount(job: $job),
			'until'     => $until,
			'undone'    => $undone,
			'canUndo'   => $this->canUndo(job: $job, until: $until, undone: $undone, now: $now),
		];
	}//end row()

	/**
	 * The state the row shows: `undone` once a reversal exists, else the job's own state.
	 *
	 * @param array<string, mixed> $job    The job.
	 * @param bool                 $undone Whether a reversal exists.
	 *
	 * @return string|null The state.
	 */
	private function stateOf(array $job, bool $undone): ?string {
		if ($undone === true) {
			return 'undone';
		}

		return $job['state'] ?? null;
	}//end stateOf()

	/**
	 * How many records a job changed: what it applied once it ran, else how many it holds.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return int The count.
	 */
	private function changedCount(array $job): int {
		$applied = $job['counts']['applied'] ?? ($job['applied'] ?? null);
		if (($job['state'] ?? null) === 'completed' && is_numeric($applied) === true) {
			return (int) $applied;
		}

		if (is_numeric($job['total'] ?? null) === true) {
			return (int) $job['total'];
		}

		return 0;
	}//end changedCount()

	/**
	 * Whether Undo is offered: completed, reversible, not yet undone and inside its window.
	 *
	 * @param array<string, mixed> $job   The job.
	 * @param string|null          $until The end of the undo window.
	 * @param bool                 $undone Whether a reversal exists.
	 * @param DateTimeInterface    $now   The moment to compare with.
	 *
	 * @return bool Whether Undo is offered.
	 */
	private function canUndo(array $job, ?string $until, bool $undone, DateTimeInterface $now): bool {
		if (($job['reversible'] ?? false) !== true || ($job['state'] ?? null) !== 'completed' || $undone === true || $until === null) {
			return false;
		}

		$end = date_create_immutable(datetime: $until);

		return $end instanceof DateTimeImmutable && $end > $now;
	}//end canUndo()
}//end class
