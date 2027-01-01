<?php

/**
 * Pipelinq OptOutPeriod.
 *
 * Decides whether a stored opt-out flag covers today.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Util\SerialisedToArray;
use Throwable;

/**
 * A flag is active from its effective date until its end date, both in UTC.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
 */
class OptOutPeriod {
	use SerialisedToArray;

	/**
	 * The restrictions of every row whose period includes today, each once.
	 *
	 * @param mixed $results The stored opt-out rows.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
	 */
	public function activeRestrictions(mixed $results): array {
		$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$restrictions = [];
		foreach (($results ?? []) as $object) {
			$arr = $this->toArray(value: $object);
			if ($this->isActive(arr: $arr, today: $today) === true) {
				$restrictions = [...$restrictions, ...array_map('strval', (array) ($arr['limited'] ?? []))];
			}
		}

		return array_values(array_unique($restrictions));
	}//end activeRestrictions()

	/**
	 * The first row whose period includes today, or null.
	 *
	 * @param mixed $results The stored opt-out rows.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	public function firstActive(mixed $results): ?array {
		$today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		foreach (($results ?? []) as $object) {
			$arr = $this->toArray(value: $object);
			if ($this->isActive(arr: $arr, today: $today) === true) {
				return $arr;
			}
		}

		return null;
	}//end firstActive()

	/**
	 * Today in UTC as Y-m-d.
	 *
	 * @return string The date.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	public function today(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
	}//end today()

	/**
	 * Returns true when the opt-out is active today (ingangsdatum <= today <= einddatum-or-null).
	 *
	 * @param array<string,mixed> $arr Opt-out object as array.
	 * @param DateTimeImmutable $today Today's UTC date.
	 *
	 * @return bool
	 */
	private function isActive(array $arr, DateTimeImmutable $today): bool {
		$ingang = (string)($arr['effectiveDate'] ?? '');
		$endDate = $arr['endDate'] ?? null;
		if ($this->hasStarted(ingang: $ingang, today: $today) === false) {
			return false;
		}

		return $this->hasNotEnded(endDate: $endDate, today: $today);
	}//end isActive()

	/**
	 * Whether a readable effective date has been reached.
	 *
	 * @param string            $ingang The effective date.
	 * @param DateTimeImmutable $today  Today's UTC date.
	 *
	 * @return bool
	 */
	private function hasStarted(string $ingang, DateTimeImmutable $today): bool {
		if ($ingang === '') {
			return false;
		}

		try {
			$ingangDt = new DateTimeImmutable($ingang, new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			return false;
		}

		if ($ingangDt > $today) {
			return false;
		}

		return true;
	}//end hasStarted()

	/**
	 * Whether the end date, if any, has not passed; an unreadable end date never ends.
	 *
	 * @param mixed             $endDate The end date, or null.
	 * @param DateTimeImmutable $today   Today's UTC date.
	 *
	 * @return bool
	 */
	private function hasNotEnded(mixed $endDate, DateTimeImmutable $today): bool {
		if ($endDate !== null && $endDate !== '') {
			try {
				$endDt = new DateTimeImmutable((string)$endDate, new DateTimeZone('UTC'));
			} catch (Throwable $e) {
				return true;
			}

			// Compare calendar days: the flag still holds on its own end date.
			if ($today->format('Y-m-d') > $endDt->format('Y-m-d')) {
				return false;
			}
		}

		return true;
	}//end hasNotEnded()
}//end class
