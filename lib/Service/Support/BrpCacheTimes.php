<?php

/**
 * Pipelinq BrpCacheTimes.
 *
 * The time rules of the BRP cache: when an entry expires and which one is the latest valid one.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Util\SerialisedToArray;
use Throwable;

/**
 * Expiry stamps and the latest unexpired row of a BRP cache lookup.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
 */
class BrpCacheTimes {
	use SerialisedToArray;

	/**
	 * Stamp a person with the time it was fetched and the time its cache entry expires.
	 *
	 * @param array<string, mixed> $person   The person row.
	 * @param int                  $ttlHours Hours the entry stays valid; at least one.
	 *
	 * @return array<string, mixed> The person with `fetchedOn` and `retentionTo` set.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
	 */
	public function stamped(array $person, int $ttlHours): array {
		$now       = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$retention = $now->modify('+' . max(1, $ttlHours) . ' hours');

		$person['fetchedOn']   = $person['fetchedOn'] ?? $now->format(DATE_ATOM);
		$person['retentionTo'] = $retention->format(DATE_ATOM);

		return $person;
	}//end stamped()

	/**
	 * The instant just before now, which marks a cache entry as expired.
	 *
	 * @return string An ATOM timestamp.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
	 */
	public function expiredAt(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 second')->format(DATE_ATOM);
	}//end expiredAt()

	/**
	 * The most recently fetched row whose retention has not passed, or null.
	 *
	 * @param mixed $results The cached rows.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
	 */
	public function latestUnexpired(mixed $results): array|null {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$latest = null;
		foreach (($results ?? []) as $object) {
			$arr = $this->toArray(value: $object);
			if ($this->isUnexpired(row: $arr, now: $now) === false) {
				continue;
			}

			$latest = $this->laterFetched(latest: $latest, row: $arr);
		}

		return $latest;
	}//end latestUnexpired()

	/**
	 * Whether a cached row carries a retention date still in the future.
	 *
	 * @param array<string,mixed> $row The cached row.
	 * @param DateTimeImmutable   $now The current time (UTC).
	 *
	 * @return bool
	 */
	private function isUnexpired(array $row, DateTimeImmutable $now): bool {
		$retentionDt = $this->retentionMoment(row: $row);

		return ($retentionDt !== null && $retentionDt > $now);
	}//end isUnexpired()

	/**
	 * The row's retention date in UTC, or null when it is absent or unparsable.
	 *
	 * @param array<string,mixed> $row A cached or stored person row.
	 *
	 * @return DateTimeImmutable|null
	 */
	public function retentionMoment(array $row): DateTimeImmutable|null {
		$retentionTo = (string)($row['retentionTo'] ?? '');
		if ($retentionTo === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($retentionTo, new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			return null;
		}
	}//end retentionMoment()

	/**
	 * The later-fetched of the best row so far and a candidate.
	 *
	 * @param array<string,mixed>|null $latest The best row so far.
	 * @param array<string,mixed>      $row    The candidate.
	 *
	 * @return array<string,mixed>
	 */
	private function laterFetched(array|null $latest, array $row): array {
		if ($latest === null) {
			return $row;
		}

		$latestFetched = (string)($latest['fetchedOn'] ?? '');
		$currentFetched = (string)($row['fetchedOn'] ?? '');
		if ($currentFetched > $latestFetched) {
			return $row;
		}

		return $latest;
	}//end laterFetched()
}//end class
