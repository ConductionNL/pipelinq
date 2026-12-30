<?php

/**
 * Pipelinq SearchReportWindow.
 *
 * The date window of the search query report.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\SearchConsole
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
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\SearchConsole;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Valid explicit days win, otherwise the window ends today (UTC) and spans a default number of days.
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */
class SearchReportWindow {

	/**
	 * Resolve the window: valid explicit dates win, else the last 28 days.
	 *
	 * @param array{from: string|null, to: string|null} $requested The requested start and end.
	 * @param array{now: int, defaultDays: int}          $clock     The current Unix time and the days a window spans
	 *                                                               when no start is given.
	 *
	 * @return array{0: string, 1: string} from, to.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function between(array $requested, array $clock): array {
		$today = (new DateTimeImmutable('@' . $clock['now']))->setTimezone(new DateTimeZone('UTC'));
		$end = ($this->parseDay(value: $requested['to']) ?? $today);
		$start = ($this->parseDay(value: $requested['from']) ?? $end->modify('-' . $clock['defaultDays'] . ' days'));
		if ($start > $end) {
			$start = $end;
		}

		return [$start->format('Y-m-d'), $end->format('Y-m-d')];
	}//end between()

	/**
	 * The day after a Y-m-d day, as Y-m-d.
	 *
	 * @param string $day The day.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function dayAfter(string $day): string {
		return (new DateTimeImmutable($day, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
	}//end dayAfter()

	/**
	 * Parse a `YYYY-MM-DD` string, or null.
	 *
	 * @param string|null $value The string.
	 *
	 * @return DateTimeImmutable|null UTC midnight or null.
	 */
	private function parseDay(?string $value): ?DateTimeImmutable {
		if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $matches) !== 1) {
			return null;
		}

		if (checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) === false) {
			return null;
		}

		return new DateTimeImmutable((trim($value) . 'T00:00:00'), new DateTimeZone('UTC'));
	}//end parseDay()
}//end class
