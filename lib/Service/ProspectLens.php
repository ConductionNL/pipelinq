<?php

/**
 * Pipelinq ProspectLens.
 *
 * The lenses above the prospects list, applied on the server.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;

/**
 * Keeps the prospects one lens shows: `good-fit` (a fit score above 70) or
 * `new` (registered in the seven days up to now). Any other lens keeps them all,
 * the same rules the list view applied in the browser (src/services/prospectLenses.js).
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
 */
class ProspectLens {

	public const GOOD_FIT_SCORE = 70;

	private const WEEK_SECONDS = 7 * 24 * 60 * 60;

	/**
	 * The prospects the lens shows, in their order.
	 *
	 * @param array<int, array<string, mixed>> $prospects The prospects.
	 * @param string                           $lens      `good-fit`, `new`, or anything else for every one.
	 * @param DateTimeImmutable                $now       The current moment.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
	 */
	public static function apply(array $prospects, string $lens, DateTimeImmutable $now): array {
		return array_values(
			array: array_filter(
				array: $prospects,
				callback: static fn (array $prospect): bool => self::matches(prospect: $prospect, lens: $lens, now: $now)
			)
		);
	}//end apply()

	/**
	 * Whether one prospect is in the lens.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 * @param string               $lens     The lens.
	 * @param DateTimeImmutable    $now      The current moment.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
	 */
	public static function matches(array $prospect, string $lens, DateTimeImmutable $now): bool {
		if ($lens === 'good-fit') {
			return (float)($prospect['fitScore'] ?? 0) > self::GOOD_FIT_SCORE;
		}

		if ($lens === 'new') {
			return self::registeredWithinWeek(prospect: $prospect, now: $now);
		}

		return true;
	}//end matches()

	/**
	 * Whether the company was registered in the seven days up to now.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 * @param DateTimeImmutable    $now      The current moment.
	 *
	 * @return bool
	 */
	private static function registeredWithinWeek(array $prospect, DateTimeImmutable $now): bool {
		$date = (string)($prospect['registrationDate'] ?? '');
		if ($date === '') {
			return false;
		}

		try {
			$registered = new DateTimeImmutable(datetime: $date);
		} catch (\Exception $e) {
			return false;
		}

		$age = $now->getTimestamp() - $registered->getTimestamp();

		return $age >= 0 && $age <= self::WEEK_SECONDS;
	}//end registeredWithinWeek()
}//end class
