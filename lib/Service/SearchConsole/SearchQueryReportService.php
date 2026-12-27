<?php

/**
 * Pipelinq SearchQueryReportService.
 *
 * Aggregates the imported `searchQueryDaily` rows per query over a window:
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

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SearchQueryReportServiceInterface;
use OCA\Pipelinq\Service\ObjectPageReader;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * SearchQueryReportService: top queries by clicks over a window.
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */
class SearchQueryReportService implements SearchQueryReportServiceInterface {
	use SerialisedToArray;

	/**
	 * Default window in days when none is given.
	 *
	 * @var int
	 */
	public const DEFAULT_WINDOW_DAYS = 28;

	/**
	 * Rows read per page from OpenRegister.
	 *
	 * @var int
	 */
	private const PAGE = 500;

	/**
	 * Most rows ever read for one report.
	 *
	 * @var int
	 */
	private const MAX_ROWS = 20000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container for the lazy object service.
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param ITimeFactory $time Time factory for the default window.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The configured register, or the default register when none is set.
	 *
	 * @return string
	 */
	private function register(): string {
		$register = $this->registerResolver->resolve();
		if ($register === '') {
			return 'pipelinq';
		}

		return $register;
	}//end register()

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
	#[\Override]
	public function topQueries(?string $from = null, ?string $to = null, int $limit = 50, ?string $property = null): array {
		return $this->topQueriesIn(window: $this->window(from: $from, to: $to), query: ['limit' => $limit, 'property' => $property]);
	}//end topQueries()

	/**
	 * The top queries of a resolved window, at most the limit.
	 *
	 * @param array{0: string, 1: string}               $window The window's start and end.
	 * @param array{limit: int, property: string|null} $query  The row limit and the property, if any.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function topQueriesIn(array $window, array $query): array {
		[$from, $to] = $window;
		$rows = $this->loadRows(window: [$from, $to], property: $query['property']);
		$aggregated = $this->aggregate(rows: $rows);

		return [
			'from' => $from,
			'to' => $to,
			'rows' => array_slice($aggregated, 0, max(1, min(500, $query['limit']))),
			'totalQueries' => count($aggregated),
		];
	}//end topQueriesIn()

	/**
	 * The raw rows of a window.
	 *
	 * Phase 5 (marketing-search-intelligence) derives position buckets,
	 * striking distance, cannibalisation and content gaps from the same rows
	 * this service already reads. Exposing the read it performs anyway is
	 * what keeps that phase from growing a SECOND reader over
	 * `searchQueryDaily`, which is the one thing the phase was told not to
	 * build: two readers drift, and the drift shows up as two pages
	 * disagreeing about the same window.
	 *
	 * @param string|null $from Window start `YYYY-MM-DD`; defaults to 28 days ago.
	 * @param string|null $to Window end `YYYY-MM-DD`, inclusive; defaults to today.
	 * @param string|null $property Restrict to one property; null for all.
	 *
	 * @return array{from: string, to: string, rows: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-a-proposal-becomes-a-keyword-target-only-when-a-person-confirms-it
	 */
	public function rows(?string $from = null, ?string $to = null, ?string $property = null): array {
		[$from, $to] = $this->window(from: $from, to: $to);

		return ['from' => $from, 'to' => $to, 'rows' => $this->loadRows(window: [$from, $to], property: $property)];
	}//end rows()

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

	/**
	 * Resolve the window: valid explicit dates win, else the last 28 days.
	 *
	 * @param string|null $from Requested start.
	 * @param string|null $to Requested end.
	 *
	 * @return array{0: string, 1: string} from, to.
	 */
	private function window(?string $from, ?string $to): array {
		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone(new DateTimeZone('UTC'));
		$end = ($this->parseDay(value: $to) ?? $today);
		$start = ($this->parseDay(value: $from) ?? $end->modify('-' . self::DEFAULT_WINDOW_DAYS . ' days'));
		if ($start > $end) {
			$start = $end;
		}

		return [$start->format('Y-m-d'), $end->format('Y-m-d')];
	}//end window()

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

	/**
	 * Read the rows in the window from OpenRegister, paged.
	 *
	 * @param array{0: string, 1: string} $window   Window start and end, inclusive.
	 * @param string|null                 $property Optional property filter.
	 *
	 * @return array<int, array<string, mixed>> Plain rows.
	 */
	private function loadRows(array $window, ?string $property): array {
		[$from, $to] = $window;
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$this->logger->warning('SearchQueryReportService: OpenRegister unavailable', ['exception' => $e->getMessage()]);
			return [];
		}

		$register = $this->register();
		$schemaKey = (SearchConsoleImportService::SCHEMA . '_schema');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, SearchConsoleImportService::SCHEMA);
		$dayAfter = (new DateTimeImmutable($to, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
		$filters = ['register' => $register, 'schema' => $schema, 'date' => ['gte' => $from, 'lt' => $dayAfter]];
		if ($property !== null && trim($property) !== '') {
			$filters['property'] = trim($property);
		}

		return $this->pages(objectService: $objectService, filters: $filters);
	}//end loadRows()

	/**
	 * Read matching rows page by page until a short page or the cap, as the
	 * system; a failed read is logged and ends the read.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $filters       The filters, register and schema included.
	 *
	 * @return array<int, array<string, mixed>> Plain rows.
	 */
	private function pages(object $objectService, array $filters): array {
		$reader = new ObjectPageReader(objectService: $objectService, withRights: false);
		$reader->pageSize = self::PAGE;
		$reader->maxRows = self::MAX_ROWS;
		$rows = $reader->readAll(filters: $filters);
		if ($reader->failure !== null) {
			$this->logger->warning('SearchQueryReportService: findAll failed', ['exception' => $reader->failure->getMessage()]);
		}

		return array_map(fn (mixed $row): array => $this->toArray(value: $row), $rows);
	}//end pages()
}//end class
