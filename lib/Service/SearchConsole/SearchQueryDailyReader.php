<?php

/**
 * Pipelinq SearchQueryDailyReader.
 *
 * The one read over the imported `searchQueryDaily` rows of a window. The
 * search query report and the keyword intelligence derivations both read
 * through it, so two pages never disagree about the same window, and the
 * read stays when the report's arithmetic moves to OpenRegister's report
 * engine.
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
 * @spec openspec/changes/search-queries-report-template/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\SearchConsole;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\ObjectPageReader;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * SearchQueryDailyReader: the imported Search Console rows of a window.
 *
 * @spec openspec/changes/search-queries-report-template/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */
class SearchQueryDailyReader {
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
	 * Most rows ever read for one window.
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
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The raw rows of a window.
	 *
	 * The search query report and phase 5 (marketing-search-intelligence:
	 * position buckets, striking distance, cannibalisation and content gaps)
	 * both read here, so there is one reader over `searchQueryDaily`: two
	 * readers drift, and the drift shows up as two pages disagreeing about
	 * the same window.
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
			$this->logger->warning('SearchQueryDailyReader: OpenRegister unavailable', ['exception' => $e->getMessage()]);
			return [];
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', 'pipelinq');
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
			$this->logger->warning('SearchQueryDailyReader: findAll failed', ['exception' => $reader->failure->getMessage()]);
		}

		return array_map(fn (mixed $row): array => $this->toArray(value: $row), $rows);
	}//end pages()
}//end class
