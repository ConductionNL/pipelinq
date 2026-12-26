<?php

/**
 * Pipelinq SearchQueryReportService.
 *
 * Aggregates the `searchQueryDaily` rows of a window, read through
 * SearchQueryDailyReader, per query:
 * clicks and impressions summed, CTR recomputed from the sums, position as
 * the impressions-weighted mean (a page-one position seen once must not
 * outweigh a page-three position seen a thousand times).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\SearchConsole
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\SearchConsole;

use OCA\Pipelinq\Kernel\Contracts\SearchQueryReportServiceInterface;

/**
 * SearchQueryReportService: top queries by clicks over a window.
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */
class SearchQueryReportService implements SearchQueryReportServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param SearchQueryDailyReader $reader The read over `searchQueryDaily`.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function __construct(
		private readonly SearchQueryDailyReader $reader,
	) {
	}//end __construct()

	/**
	 * The top queries by clicks over a window.
	 *
	 * @param string|null $from Window start `YYYY-MM-DD`; defaults to 28 days ago.
	 * @param string|null $to Window end `YYYY-MM-DD`, inclusive; defaults to today.
	 * @param int $limit Rows to return (1..500).
	 * @param string|null $property Restrict to one property; null for all.
	 *
	 * @return array{from: string, to: string, rows: array<int, array<string, mixed>>, totalQueries: int}
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function topQueries(?string $from = null, ?string $to = null, int $limit = 50, ?string $property = null): array {
		$read = $this->reader->rows(from: $from, to: $to, property: $property);
		$aggregated = $this->aggregate(rows: $read['rows']);

		return [
			'from' => $read['from'],
			'to' => $read['to'],
			'rows' => array_slice($aggregated, 0, max(1, min(500, $limit))),
			'totalQueries' => count($aggregated),
		];
	}//end topQueries()

	/**
	 * Aggregate flat rows per query. Public so the arithmetic is testable
	 * without OpenRegister.
	 *
	 * @param array<int, array<string, mixed>> $rows `searchQueryDaily` rows.
	 *
	 * @return array<int, array<string, mixed>> One row per query, ordered by clicks then impressions, descending.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function aggregate(array $rows): array {
		$byQuery = [];
		foreach ($rows as $row) {
			$query = trim((string)($row['query'] ?? ''));
			if ($query !== '') {
				$byQuery[$query] = self::addRow(
					entry: ($byQuery[$query] ?? ['query' => $query, 'clicks' => 0, 'impressions' => 0, 'weightedPosition' => 0.0, 'pages' => []]),
					row: $row
				);
			}
		}

		$out = array_map(static fn (array $entry): array => self::reportRow(entry: $entry), array_values($byQuery));
		usort(
			$out,
			static function (array $a, array $b): int {
				return [$b['clicks'], $b['impressions'], $a['query']] <=> [$a['clicks'], $a['impressions'], $b['query']];
			}
		);

		return $out;
	}//end aggregate()

	/**
	 * Add one row to a query's running totals and the pages it landed on.
	 *
	 * @param array<string, mixed> $entry The running totals.
	 * @param array<string, mixed> $row   The row.
	 *
	 * @return array<string, mixed>
	 */
	private static function addRow(array $entry, array $row): array {
		$impressions = max(0, (int)($row['impressions'] ?? 0));
		$entry['clicks'] += max(0, (int)($row['clicks'] ?? 0));
		$entry['impressions'] += $impressions;
		$entry['weightedPosition'] += ((float)($row['position'] ?? 0.0) * $impressions);
		$page = (string)($row['page'] ?? '');
		if ($page !== '') {
			$entry['pages'][$page] = true;
		}

		return $entry;
	}//end addRow()

	/**
	 * One query's report row: rate and impression-weighted position, rounded.
	 *
	 * @param array<string, mixed> $entry The query's totals.
	 *
	 * @return array{query: string, clicks: int, impressions: int, ctr: float, position: float, pages: int}
	 */
	private static function reportRow(array $entry): array {
		$impressions = (int)$entry['impressions'];
		$ctr = 0.0;
		$position = 0.0;
		if ($impressions > 0) {
			$ctr = round(($entry['clicks'] / $impressions), 4);
			$position = round(($entry['weightedPosition'] / $impressions), 1);
		}

		return [
			'query' => $entry['query'],
			'clicks' => (int)$entry['clicks'],
			'impressions' => $impressions,
			'ctr' => $ctr,
			'position' => $position,
			'pages' => count($entry['pages']),
		];
	}//end reportRow()

}//end class
