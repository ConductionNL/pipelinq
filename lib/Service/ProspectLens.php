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
	 * Constructor.
	 *
	 * @param string            $lens `good-fit`, `new`, or anything else for every prospect.
	 * @param DateTimeImmutable $now  The current moment.
	 */
	public function __construct(
		private readonly string $lens,
		private readonly DateTimeImmutable $now,
	) {
	}//end __construct()

	/**
	 * The prospects the lens shows, in their order.
	 *
	 * @param array<int, array<string, mixed>> $prospects The prospects.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
	 */
	public function apply(array $prospects): array {
		return array_values(
			array: array_filter(
				array: $prospects,
				callback: fn (array $prospect): bool => $this->matches(prospect: $prospect)
			)
		);
	}//end apply()

	/**
	 * Whether one prospect is in the lens.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-the-prospects-list-offers-lenses-a-filter-menu-and-a-search
	 */
	public function matches(array $prospect): bool {
		if ($this->lens === 'good-fit') {
			return (float)($prospect['fitScore'] ?? 0) > self::GOOD_FIT_SCORE;
		}

		if ($this->lens === 'new') {
			return $this->registeredWithinWeek(prospect: $prospect);
		}

		return true;
	}//end matches()

	/**
	 * Whether the company was registered in the seven days up to now.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 *
	 * @return bool
	 */
	private function registeredWithinWeek(array $prospect): bool {
		$date = (string)($prospect['registrationDate'] ?? '');
		if ($date === '') {
			return false;
		}

		try {
			$registered = new DateTimeImmutable(datetime: $date);
		} catch (\Exception $e) {
			return false;
		}

		$age = $this->now->getTimestamp() - $registered->getTimestamp();

		return $age >= 0 && $age <= self::WEEK_SECONDS;
	}//end registeredWithinWeek()
}//end class
