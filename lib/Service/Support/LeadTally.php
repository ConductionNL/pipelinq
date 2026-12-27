<?php

/**
 * Pipelinq LeadTally.
 *
 * Counts the leads created since a moment and names the latest one.
 *
 * @category Service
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
 *
 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Reads each lead's creation time from its `@self` block and tallies the recent ones.
 *
 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md
 */
class LeadTally {

	/**
	 * How many leads were created since the cutoff, and when the last one was ('' when none).
	 *
	 * @param iterable<mixed>   $leads  The colleague's leads.
	 * @param DateTimeImmutable $cutoff The start of the window.
	 *
	 * @return array{0: int, 1: string}
	 *
	 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md
	 */
	public function since(iterable $leads, DateTimeImmutable $cutoff): array {
		$count = 0;
		$last = '';
		foreach ($leads as $lead) {
			$created = $this->createdAt(lead: $lead);
			if ($created === null || $created < $cutoff) {
				continue;
			}

			$count++;
			// In UTC, so the ISO strings of different offsets compare in time order.
			$last = max($last, $created->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM));
		}

		return [$count, $last];
	}//end since()

	/**
	 * When a lead was created, from its metadata.
	 *
	 * @param mixed $lead The lead entity or array.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function createdAt(mixed $lead): ?DateTimeImmutable {
		$created = $this->createdOf(lead: $lead);
		if ($created === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($created);
		} catch (\Exception $e) {
			return null;
		}
	}//end createdAt()

	/**
	 * The creation moment a lead's metadata records, as stored; '' when it records none.
	 *
	 * @param mixed $lead The lead, as an array or a serialisable entity.
	 *
	 * @return string The stored creation moment, or ''.
	 */
	private function createdOf(mixed $lead): string {
		if (is_object($lead) === true && method_exists($lead, 'jsonSerialize') === true) {
			$lead = $lead->jsonSerialize();
		}

		if (is_array($lead) === true && is_array($lead['@self'] ?? null) === true) {
			return (string)($lead['@self']['created'] ?? '');
		}

		return '';
	}//end createdOf()
}//end class
