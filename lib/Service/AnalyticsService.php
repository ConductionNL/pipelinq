<?php

/**
 * Pipelinq AnalyticsService.
 *
 * Server-side aggregation of cross-module KPIs (open pipeline value,
 * open requests, contactmomenten count, active leads) for the
 * Klantbeeld 360 analytics dashboard. Avoids fetching full collections
 * client-side on large installations.
 *
 * Requests and contactmomenten are no longer separate schemas: both are
 * subtypes of the unified `ticket` schema and are read through
 * {@see TicketService} with a `ticketType` discriminator
 * (unify-ticket-supertype).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-klantbeeld-360/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AnalyticsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Service\Support\WinChanceWeightedValue;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Cross-module analytics summary service.
 *
 * Stateless. Reads leads via the OpenRegister ObjectService and requests /
 * contactmomenten via the unified ticket schema ({@see TicketService}),
 * aggregates counts/sums in PHP and returns the four headline KPIs for the
 * Analytics dashboard.
 *
 * @spec openspec/changes/archive/2026-06-14-klantbeeld-360/tasks.md#task-1.1
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Cohesive analytics aggregator; splitting would fragment related KPI logic.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregation over many KPI dimensions; complexity is inherent, not accidental.
 * @SuppressWarnings(PHPMD.TooManyMethods)           One private helper per KPI figure keeps each figure testable on its own.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Reads the stores and the forecast target of every KPI it aggregates.
 */
class AnalyticsService implements AnalyticsServiceInterface {
	use PayloadToArray;
	use InjectedObjectService;
	use WinChanceWeightedValue;

	/**
	 * Allowed period selectors (ADR-018, REQ-KB360-021).
	 *
	 * @var array<int, string>
	 */
	public const ALLOWED_PERIODS = ['week', 'month', 'quarter'];

	/**
	 * Allowed trend metric identifiers.
	 *
	 * @var array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-22-create-analyticsservice
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	public const ALLOWED_TREND_METRICS = ['revenue-by-product-category'];

	/**
	 * POS transaction statuses that count as realised revenue.
	 *
	 * @var array<int, string>
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	private const REVENUE_POS_STATUSES = ['settled', 'confirmed'];

	/**
	 * Trailing-window days per period (used by both summary and overview).
	 *
	 * @var array<string, int>
	 */
	private const PERIOD_DAYS = [
		'week' => 7,
		'month' => 30,
		'quarter' => 90,
		'year' => 365,
	];

	/**
	 * Allowed overview period selectors. Adds `year` on top of `ALLOWED_PERIODS`.
	 *
	 * @var array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-22-create-analyticsservice
	 */
	public const ALLOWED_OVERVIEW_PERIODS = ['week', 'month', 'quarter', 'year'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App configuration (register/schema IDs).
	 * @param LoggerInterface $logger The logger.
	 * @param TicketService $ticketService Resolver for the unified ticket schema.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly TicketService $ticketService,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Query tickets of one subtype via the shared TicketService.
	 *
	 * The legacy `request` / `complaint` / `contactmoment` schemas were merged
	 * into the unified `ticket` schema; a subtype is now selected with the
	 * `ticketType` discriminator rather than with a separate schema id.
	 * TicketService is fail-soft: an unprovisioned schema or an unreachable
	 * OpenRegister yields an empty row set (logged there).
	 *
	 * @param string $ticketType One of the TicketService::TYPE_* constants.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	private function findTickets(string $ticketType): array {
		$objects = [];
		foreach ($this->ticketService->findByType(ticketType: $ticketType) as $result) {
			$objects[] = $this->toArray(value: $result);
		}

		return $objects;
	}//end findTickets()

	/**
	 * Query objects of a configured schema via OpenRegister ObjectService.
	 *
	 * Returns a list of plain arrays. Empty register/schema config or
	 * unavailable OpenRegister is treated as "no data" (logged); other
	 * failures are surfaced via RuntimeException to the controller.
	 *
	 * @param string $schemaKey The app-config key holding the schema ID.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When OpenRegister is unreachable mid-query.
	 */
	private function findObjects(string $schemaKey): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			$this->logger->info(
				message: '[AnalyticsService] register or schema not configured',
				context: ['schemaKey' => $schemaKey]
			);
			return [];
		}

		$results = $this->readAll(filters: ['register' => $register, 'schema' => $schema], schemaKey: $schemaKey);

		$objects = [];
		foreach (($results ?? []) as $result) {
			$objects[] = $this->toArray(value: $result);
		}

		return $objects;
	}//end findObjects()

	/**
	 * Every object of a register and schema, as OpenRegister returns them.
	 *
	 * @param array{register: string, schema: string} $filters   The register and schema ids.
	 * @param string                                  $schemaKey The config key the schema came from (for the log).
	 *
	 * @return iterable<mixed>|null The results.
	 *
	 * @throws RuntimeException When the read fails.
	 */
	private function readAll(array $filters, string $schemaKey): ?iterable {
		try {
			return $this->getObjectService()->findAll(config: ['filters' => $filters]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[AnalyticsService] findAll failed',
				context: ['schemaKey' => $schemaKey, 'error' => $e->getMessage()]
			);
			throw new RuntimeException(message: 'Analytics query failed', code: 0, previous: $e);
		}
	}//end readAll()







	/**
	 * Time-series trend data for the unified analytics charts.
	 *
	 * Supported metrics:
	 *   - `leads`                — count of leads bucketed by createdAt
	 *   - `pipeline-value`       — sum of value over leads bucketed by createdAt
	 *   - `requests-by-category` — count of requests grouped by category
	 *                              (returns one series entry per category)
	 *
	 * @param string $metric One of ALLOWED_TREND_METRICS.
	 * @param string $period One of ALLOWED_OVERVIEW_PERIODS.
	 *
	 * @return array{metric: string, period: string, series: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When metric or period unsupported.
	 * @throws RuntimeException When OpenRegister is unreachable.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-22-create-analyticsservice
	 */
	#[Override]
	public function getTrends(string $metric, string $period = self::DEFAULT_PERIOD): array {
		if (in_array($metric, self::ALLOWED_TREND_METRICS, true) === false) {
			throw new InvalidArgumentException(message: 'Unsupported metric');
		}

		if (in_array($period, self::ALLOWED_OVERVIEW_PERIODS, true) === false) {
			throw new InvalidArgumentException(message: 'Invalid period');
		}

		return $this->buildRevenueByCategorySeries(period: $period);
	}//end getTrends()








	/**
	 * Lead-to-close and request-to-resolved funnel data.
	 *
	 * Returns:
	 *   - leadFunnel:    { open, won, lost, conversionRate }
	 *   - requestFunnel: { new, in_progress, completed, rejected, resolutionRate }
	 *
	 * @return array{
	 *   leadFunnel: array<string, int|float|null>,
	 *   requestFunnel: array<string, int|float|null>
	 * }
	 *
	 * @throws RuntimeException When OpenRegister is unreachable.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-22-create-analyticsservice
	 */
	#[Override]
	public function getFunnels(): array {
		$leads = $this->findObjects(schemaKey: 'lead_schema');
		$requests = $this->findTickets(ticketType: TicketService::TYPE_REQUEST);

		$leadCounts = self::statusCounts(rows: $leads, counts: ['open' => 0, 'won' => 0, 'lost' => 0]);
		$leadTotal = $leadCounts['open'] + $leadCounts['won'] + $leadCounts['lost'];
		$leadConversionRate = self::percentOf(part: $leadCounts['won'], total: $leadTotal);

		$requestCounts = self::statusCounts(rows: $requests, counts: ['new' => 0, 'in_progress' => 0, 'completed' => 0, 'rejected' => 0]);
		$requestTotal = array_sum($requestCounts);
		$resolutionRate = self::percentOf(part: $requestCounts['completed'], total: $requestTotal);

		return [
			'leadFunnel' => array_merge($leadCounts, ['conversionRate' => $leadConversionRate]),
			'requestFunnel' => array_merge($requestCounts, ['resolutionRate' => $resolutionRate]),
		];
	}//end getFunnels()

	/**
	 * How many rows carry each of the given statuses; other statuses are not counted.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows.
	 * @param array<string, int>               $counts The statuses to count, at zero, in answer order.
	 *
	 * @return array<string, int>
	 */
	private static function statusCounts(array $rows, array $counts): array {
		foreach ($rows as $row) {
			$status = (string)($row['status'] ?? '');
			if (isset($counts[$status]) === true) {
				$counts[$status]++;
			}
		}

		return $counts;
	}//end statusCounts()

	/**
	 * A part of a total as a percentage with one decimal, or null for an empty total.
	 *
	 * @param int $part  The part.
	 * @param int $total The total.
	 *
	 * @return float|null
	 */
	private static function percentOf(int $part, int $total): ?float {
		if ($total > 0) {
			return round(((float)$part * 100.0) / (float)$total, 1);
		}

		return null;
	}//end percentOf()

	/**
	 * The POS transactions that realised revenue inside a window.
	 *
	 * @param array<int, array<string, mixed>> $pos    POS transaction rows.
	 * @param ReportingWindow                  $window The window.
	 *
	 * @return array<int, array<string, mixed>> The revenue transactions inside the window.
	 */
	private function revenueTransactionsWithin(array $pos, ReportingWindow $window): array {
		$within = [];
		foreach ($pos as $txn) {
			if ($this->isRevenueTransaction(txn: $txn) === true && $window->contains(timestamp: $this->posRevenueTimestamp(txn: $txn)) === true) {
				$within[] = $txn;
			}
		}

		return $within;
	}//end revenueTransactionsWithin()

















	/**
	 * POS line revenue grouped by the linked product's category.
	 *
	 * Only lines whose parent transaction is a realised-revenue
	 * transaction settled within the window contribute. Lines with no
	 * resolvable category are summed under an "Other" entry.
	 *
	 * @param string $period One of ALLOWED_OVERVIEW_PERIODS.
	 *
	 * @return array{metric: string, period: string, series: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	private function buildRevenueByCategorySeries(string $period): array {
		$window = $this->trailingWindow(period: $period);

		$pos = $this->findObjects(schemaKey: 'posTransaction_schema');
		$lines = $this->findObjects(schemaKey: 'posTransactionLine_schema');
		$products = $this->findObjects(schemaKey: 'product_schema');
		$categories = $this->findObjects(schemaKey: 'productCategory_schema');

		$eligibleTxn = $this->transactionIdSet(pos: $this->revenueTransactionsWithin(pos: $pos, window: $window));
		$categoryNames = new ProductCategoryNames(
			categoryByProduct: $this->productCategoryIndex(products: $products),
			categoryNames: $this->categoryNameIndex(categories: $categories),
		);
		$byCategory = $this->lineRevenueByCategory(
			lines: $this->linesOfTransactions(lines: $lines, transactionIds: $eligibleTxn),
			categories: $categoryNames,
		);

		return ['metric' => 'revenue-by-product-category', 'period' => $period, 'series' => $this->descendingSeries(totals: $byCategory)];
	}//end buildRevenueByCategorySeries()

	/**
	 * The trailing window of a period, ending now, both bounds inclusive.
	 *
	 * @param string $period One of ALLOWED_OVERVIEW_PERIODS.
	 *
	 * @return ReportingWindow The window.
	 */
	private function trailingWindow(string $period): ReportingWindow {
		$days = self::PERIOD_DAYS[$period];
		$now = new DateTimeImmutable();

		$startTs = $now->modify(sprintf('-%d days', $days))->getTimestamp();

		return new ReportingWindow(startTs: $startTs, lastTs: $now->getTimestamp());
	}//end trailingWindow()

	/**
	 * The ids of POS transactions, as a set.
	 *
	 * @param array<int, array<string, mixed>> $pos POS transaction rows.
	 *
	 * @return array<string, true> Transaction id => true; rows without an id are left out.
	 */
	private function transactionIdSet(array $pos): array {
		$ids = [];
		foreach ($pos as $txn) {
			$id = $this->objectId(row: $txn);
			if ($id !== '') {
				$ids[$id] = true;
			}
		}

		return $ids;
	}//end transactionIdSet()

	/**
	 * The POS lines that belong to one of the given transactions.
	 *
	 * @param array<int, array<string, mixed>> $lines          POS line rows.
	 * @param array<string, true>              $transactionIds Transaction id set.
	 *
	 * @return array<int, array<string, mixed>> The matching lines.
	 */
	private function linesOfTransactions(array $lines, array $transactionIds): array {
		$matching = [];
		foreach ($lines as $line) {
			$txnId = (string)($line['transaction'] ?? '');
			if ($txnId !== '' && isset($transactionIds[$txnId]) === true) {
				$matching[] = $line;
			}
		}

		return $matching;
	}//end linesOfTransactions()

	/**
	 * POS line totals summed per product category.
	 *
	 * @param array<int, array<string, mixed>> $lines      POS line rows.
	 * @param ProductCategoryNames             $categories The category of each product.
	 *
	 * @return array<string, float> Category name => summed line total.
	 */
	private function lineRevenueByCategory(array $lines, ProductCategoryNames $categories): array {
		$byCategory = [];
		foreach ($lines as $line) {
			$category = $categories->nameOf(productId: (string)($line['product'] ?? ''));
			$byCategory[$category] = (($byCategory[$category] ?? 0.0) + (float)($line['lineTotal'] ?? 0));
		}

		return $byCategory;
	}//end lineRevenueByCategory()

	/**
	 * A label => value series, highest value first, values rounded to cents.
	 *
	 * @param array<string, float> $totals Label => value.
	 *
	 * @return array<int, array{date: string, value: float}> The series.
	 */
	private function descendingSeries(array $totals): array {
		arsort($totals);
		$series = [];
		foreach ($totals as $label => $value) {
			$series[] = ['date' => (string)$label, 'value' => round((float)$value, 2)];
		}

		return $series;
	}//end descendingSeries()





	/**
	 * Whether a POS transaction counts as realised revenue.
	 *
	 * @param array<string, mixed> $txn POS transaction row.
	 *
	 * @return bool
	 */
	private function isRevenueTransaction(array $txn): bool {
		return in_array((string)($txn['status'] ?? ''), self::REVENUE_POS_STATUSES, true);
	}//end isRevenueTransaction()

	/**
	 * Timestamp at which a POS transaction realised revenue.
	 *
	 * @param array<string, mixed> $txn POS transaction row.
	 *
	 * @return int|null
	 */
	private function posRevenueTimestamp(array $txn): ?int {
		return $this->extractTimestamp(row: $txn, fields: ['settledAt', 'confirmedAt', 'created', 'createdAt']);
	}//end posRevenueTimestamp()




	/**
	 * Extract the canonical object id from a row (`@self.id` or `id`).
	 *
	 * @param array<string, mixed> $row Object row.
	 *
	 * @return string
	 */
	private function objectId(array $row): string {
		if (isset($row['@self']) === true && is_array($row['@self']) === true && isset($row['@self']['id']) === true) {
			return (string)$row['@self']['id'];
		}

		if (isset($row['id']) === true) {
			return (string)$row['id'];
		}

		return '';
	}//end objectId()

	/**
	 * Map product object id -> category name.
	 *
	 * @param array<int, array<string, mixed>> $products Product rows.
	 *
	 * @return array<string, string>
	 */
	private function productCategoryIndex(array $products): array {
		$index = [];
		foreach ($products as $product) {
			$id = $this->objectId(row: $product);
			if ($id !== '') {
				$index[$id] = (string)($product['category'] ?? '');
			}
		}

		return $index;
	}//end productCategoryIndex()


	/**
	 * Map productCategory object id -> display name.
	 *
	 * @param array<int, array<string, mixed>> $categories Product-category rows.
	 *
	 * @return array<string, string>
	 */
	private function categoryNameIndex(array $categories): array {
		$index = [];
		foreach ($categories as $category) {
			$id = $this->objectId(row: $category);
			if ($id !== '') {
				$index[$id] = (string)($category['name'] ?? $id);
			}
		}

		return $index;
	}//end categoryNameIndex()

	/**
	 * Extract a unix timestamp from one of several candidate fields.
	 *
	 * @param array<string, mixed> $row Object row.
	 * @param array<int, string> $fields Candidate field names, first non-empty wins.
	 *
	 * @return int|null Unix timestamp or null when no field parses.
	 */
	private function extractTimestamp(array $row, array $fields): ?int {
		foreach ($fields as $field) {
			if (isset($row[$field]) === false) {
				continue;
			}

			$value = (string)$row[$field];
			if ($value === '') {
				continue;
			}

			$timestamp = strtotime($value);
			if ($timestamp !== false) {
				return $timestamp;
			}
		}

		return null;
	}//end extractTimestamp()
}//end class
