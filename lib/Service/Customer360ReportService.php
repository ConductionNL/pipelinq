<?php

/**
 * Pipelinq Customer360ReportService.
 *
 * The customer 360 overview of the analytics dashboard, read from OpenRegister's
 * report engine: the template `customer-360` that pipelinq ships in its register
 * configuration computes the figures, and this service renders it for the period
 * and for the period before it and answers in the overview's shape.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Kernel\Contracts\Customer360ReportServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use RuntimeException;
use Throwable;

/**
 * Renders the template `customer-360` as json for two windows of whole days.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
class Customer360ReportService implements Customer360ReportServiceInterface {
	use CastingPayloadToArray;

	/**
	 * The slug of the template pipelinq ships.
	 */
	public const TEMPLATE_SLUG = 'customer-360';

	/**
	 * The register and schema of OpenRegister's report templates.
	 */
	private const TEMPLATES = 'report-templates';

	/**
	 * The register the clients live in.
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * The days each period selector spans.
	 *
	 * @var array<string, int>
	 */
	public const PERIOD_DAYS = ['week' => 7, 'month' => 30, 'quarter' => 90, 'year' => 365];

	/**
	 * The template's sections, in the overview's answer order.
	 *
	 * @var array<int, string>
	 */
	public const SECTION_KEYS = ['leadConversionRate', 'avgRequestResolutionTime', 'contactMomentVolume'];

	/**
	 * The period the funnels count over: every object, as the old funnels did.
	 */
	private const ALL_TIME_FROM = '1970-01-01';

	/**
	 * The trends this template answers, by the series section each period reads.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const TREND_SECTIONS = [
		'leads' => ['week' => 'leadsPerDay', 'month' => 'leadsPerDay', 'quarter' => 'leadsPerWeek', 'year' => 'leadsPerMonth'],
		'pipeline-value' => [
			'week' => 'pipelineValuePerDay',
			'month' => 'pipelineValuePerDay',
			'quarter' => 'pipelineValuePerWeek',
			'year' => 'pipelineValuePerMonth',
		],
		'pipeline-by-stage' => [
			'week' => 'openValueByStage',
			'month' => 'openValueByStage',
			'quarter' => 'openValueByStage',
			'year' => 'openValueByStage',
		],
		'revenue' => [
			'week' => 'Day',
			'month' => 'Day',
			'quarter' => 'Week',
			'year' => 'Month',
		],
		'top-customers' => [
			'week' => 'ByClient',
			'month' => 'ByClient',
			'quarter' => 'ByClient',
			'year' => 'ByClient',
		],
		'revenue-by-product-category' => [
			'week' => 'RevenueByCategory',
			'month' => 'RevenueByCategory',
			'quarter' => 'RevenueByCategory',
			'year' => 'RevenueByCategory',
		],
		'requests-by-category' => [
			'week' => 'requestsByCategory',
			'month' => 'requestsByCategory',
			'quarter' => 'requestsByCategory',
			'year' => 'requestsByCategory',
		],
	];

	/**
	 * The series the revenue trend adds up per bucket, each with its own status and date.
	 *
	 * @var array<int, string>
	 */
	private const REVENUE_PARTS = ['settledSales', 'confirmedSales', 'wonLeadValue'];

	/**
	 * The series the revenue-by-product-category trend adds up, each with its own transaction status and date.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_REVENUE_PARTS = ['settledRevenueByCategory', 'confirmedRevenueByCategory'];

	/**
	 * The name a line's revenue is reported under when its product has no category.
	 */
	private const NO_CATEGORY = 'Other';

	/**
	 * How many customers the top-customers trend returns.
	 */
	private const TOP_CUSTOMERS_LIMIT = 8;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param ITimeFactory            $clock         Gives today.
	 * @param Customer360CommercialFigures $commercialFigures The commercial overview's figures.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly ITimeFactory $clock,
		private readonly Customer360CommercialFigures $commercialFigures,
	) {
	}//end __construct()

	/**
	 * The overview for a period and the period before it.
	 *
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array<string, mixed> The figures, the period and previousPeriod.
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function overview(string $period): array {
		$days = self::PERIOD_DAYS[$period] ?? throw new InvalidArgumentException('Invalid period');
		$template = $this->template();

		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		$previousTo = $from->modify('-1 day');
		$previousFrom = $previousTo->modify(sprintf('-%d days', ($days - 1)));

		$current = $this->figures(template: $template, period: new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d')));
		$previous = $this->figures(template: $template, period: new ReportPeriod(from: $previousFrom->format('Y-m-d'), to: $previousTo->format('Y-m-d')));

		return $current + ['period' => $period, 'previousPeriod' => $previous];
	}//end overview()

	/**
	 * The customer-360 template rendered by the engine's own writer for a period.
	 *
	 * @param string $period week, month, quarter or year.
	 * @param string $format csv or pdf.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws InvalidArgumentException When the period or the format is not recognised.
	 * @throws RuntimeException When the template is not installed.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function export(string $period, string $format): array {
		$days = self::PERIOD_DAYS[$period] ?? throw new InvalidArgumentException('Invalid period');
		if (in_array($format, ['csv', 'pdf'], true) === false) {
			throw new InvalidArgumentException('Invalid format');
		}

		$template = $this->template();
		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		$window = new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d'));

		return $this->generator->generate(template: $template, period: $window, format: $format);
	}//end export()

	/**
	 * A trend for a period: the section the period reads, bucket by bucket.
	 *
	 * @param string $metric leads, pipeline-value or requests-by-category.
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array{metric: string, period: string, series: array<int, array{date: string, value: int|float}>}
	 *
	 * @throws InvalidArgumentException When the metric or the period is not recognised.
	 * @throws RuntimeException When the template is not installed or lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function trend(string $metric, string $period): array {
		$sections = self::TREND_SECTIONS[$metric] ?? throw new InvalidArgumentException('Unsupported metric');
		$days = self::PERIOD_DAYS[$period] ?? throw new InvalidArgumentException('Invalid period');
		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		if ($metric === 'pipeline-by-stage') {
			$from = new DateTimeImmutable(self::ALL_TIME_FROM);
		}

		$window = new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d'));
		$report = $this->render(template: $this->template(), period: $window);

		$trend = ['metric' => $metric, 'section' => $sections[$period]];

		return ['metric' => $metric, 'period' => $period, 'series' => $this->series(report: $report, trend: $trend)];
	}//end trend()

	/**
	 * The series of one metric, read from the section its period names.
	 *
	 * @param RenderedReport $report The render.
	 * @param array{metric: string, section: string} $trend The trend metric and the section key, or the suffix its sections share.
	 *
	 * @return array<int, array{date: string, value: int|float}>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function series(RenderedReport $report, array $trend): array {
		['metric' => $metric, 'section' => $section] = $trend;

		return match ($metric) {
			'top-customers' => $this->topCustomers(report: $report, suffix: $section),
			'revenue' => self::revenueSeries(report: $report, interval: $section),
			'revenue-by-product-category' => $this->productCategoryRevenue(report: $report),
			'requests-by-category' => self::categorySeries(groups: $report->groups(key: $section)),
			'pipeline-by-stage' => self::stageSeries(groups: $report->groups(key: $section), order: $report->groups(key: 'openStageOrder')),
			default => self::bucketSeries(groups: $report->groups(key: $section), counts: $metric === 'leads'),
		};
	}//end series()

	/**
	 * One point per bucket: whole counts for leads, rounded sums for a value.
	 *
	 * @param array<int, array<string, mixed>> $groups The section's groups.
	 * @param bool                             $counts Whether the values are counts.
	 *
	 * @return array<int, array{date: string, value: int|float}>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function bucketSeries(array $groups, bool $counts): array {
		$series = [];
		foreach ($groups as $group) {
			$value = round((float)($group['value'] ?? 0), 2);
			if ($counts === true) {
				$value = (int)$value;
			}

			$series[] = ['date' => (string)($group['key'] ?? ''), 'value' => $value];
		}

		return $series;
	}//end bucketSeries()

	/**
	 * The realised commercial figures for a period and the period before it.
	 *
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array<string, mixed> The six figures and previousPeriod with the same six.
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function realisedCommercial(string $period): array {
		return $this->commercialFigures->realisedCommercial(template: $this->template(), period: $period);
	}//end realisedCommercial()

	/**
	 * The open pipeline's figures over all time, narrowed by the list's filter.
	 *
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array{weightedForecast: float, openPipelineValue: float, openCount: int, scoredOpenCount: int}
	 *
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function openPipeline(array $leadFilter): array {
		return $this->commercialFigures->openPipeline(template: $this->template(), leadFilter: $leadFilter);
	}//end openPipeline()

	/**
	 * The commercial overview's engine figures for a period, the open pipeline narrowed by the list's filter.
	 *
	 * @param string               $period     week, month, quarter or year.
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function commercial(string $period, array $leadFilter): array {
		return $this->commercialFigures->commercial(template: $this->template(), scope: ['period' => $period, 'leadFilter' => $leadFilter]);
	}//end commercial()

	/**
	 * The lead and request funnels: counts per status over all time, with the won and completed shares.
	 *
	 * @return array{leadFunnel: array<string, int|float|null>, requestFunnel: array<string, int|float|null>}
	 *
	 * @throws RuntimeException When the template is not installed or lacks a funnel section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function funnels(): array {
		$today = $this->clock->getDateTime('today')->format('Y-m-d');
		$window = new ReportPeriod(from: self::ALL_TIME_FROM, to: $today);
		$report = $this->render(template: $this->template(), period: $window);
		$leads = self::statusCounts(groups: $report->groups(key: 'leadFunnel'), statuses: ['open', 'won', 'lost']);
		$requests = self::statusCounts(groups: $report->groups(key: 'requestFunnel'), statuses: ['new', 'in_progress', 'completed', 'rejected']);

		return [
			'leadFunnel' => $leads + ['conversionRate' => self::percentOf(part: $leads['won'], total: array_sum($leads))],
			'requestFunnel' => $requests + ['resolutionRate' => self::percentOf(part: $requests['completed'], total: array_sum($requests))],
		];
	}//end funnels()

	/**
	 * The count of each status, 0 for a status the engine did not answer.
	 *
	 * @param array<int, array<string, mixed>> $groups   The rendered groups.
	 * @param array<int, string>               $statuses The statuses, in answer order.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function statusCounts(array $groups, array $statuses): array {
		$values = array_column($groups, 'value', 'key');
		$counts = [];
		foreach ($statuses as $status) {
			$counts[$status] = (int)($values[$status] ?? 0);
		}

		return $counts;
	}//end statusCounts()

	/**
	 * A share in percent to one decimal, null over nothing.
	 *
	 * @param integer $part  The part.
	 * @param integer $total The whole.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function percentOf(int $part, int $total): ?float {
		if ($total > 0) {
			return round(((float)$part * 100.0) / (float)$total, 1);
		}

		return null;
	}//end percentOf()

	/**
	 * The open value per stage in stage order, an empty stage named Unassigned and
	 * a stage without an order last, as the old trend answered it.
	 *
	 * @param array<int, array<string, mixed>> $groups The value per stage.
	 * @param array<int, array<string, mixed>> $order  The lowest stageOrder per stage.
	 *
	 * @return array<int, array{date: string, value: float}>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function stageSeries(array $groups, array $order): array {
		$orders = array_column($order, 'value', 'key');
		$rows = array_map(static fn(array $group): array => self::stageRow(group: $group, orders: $orders), $groups);
		usort($rows, static fn(array $left, array $right): int => ($left['order'] <=> $right['order']));

		return array_map(static fn(array $row): array => ['date' => self::stageName(stage: $row['date']), 'value' => $row['value']], $rows);
	}//end stageSeries()

	/**
	 * One stage's point with the rank it sorts by: a stage without an order goes last.
	 *
	 * @param array<string, mixed> $group  The stage's group.
	 * @param array<string, mixed> $orders The lowest stageOrder per stage.
	 *
	 * @return array{date: string, value: float, order: int}
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function stageRow(array $group, array $orders): array {
		$stage = (string)($group['key'] ?? '');
		$order = 999;
		if (is_numeric($orders[$stage] ?? null) === true) {
			$order = (int)$orders[$stage];
		}

		return ['date' => $stage, 'value' => round((float)($group['value'] ?? 0), 2), 'order' => $order];
	}//end stageRow()

	/**
	 * The name a stage is shown under: an empty stage is Unassigned.
	 *
	 * @param string $stage The stage key.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function stageName(string $stage): string {
		if ($stage === '') {
			return 'Unassigned';
		}

		return $stage;
	}//end stageName()

	/**
	 * The revenue per bucket: the settled and confirmed POS sales and the won lead value added up, oldest bucket first.
	 *
	 * @param RenderedReport $report   The render.
	 * @param string         $interval Day, Week or Month.
	 *
	 * @return array<int, array{date: string, value: float}>
	 *
	 * @throws RuntimeException When the template lacks one of the series.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function revenueSeries(RenderedReport $report, string $interval): array {
		$buckets = self::addGroups(report: $report, suffix: 'Per' . $interval);
		ksort($buckets);
		$series = [];
		foreach ($buckets as $bucket => $value) {
			$series[] = ['date' => (string)$bucket, 'value' => round($value, 2)];
		}

		return $series;
	}//end revenueSeries()

	/**
	 * The three revenue parts added up per group key.
	 *
	 * @param RenderedReport $report The render.
	 * @param string         $suffix What follows a part's name in its section key.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function addGroups(RenderedReport $report, string $suffix): array {
		$totals = [];
		foreach (self::REVENUE_PARTS as $part) {
			foreach ($report->values(key: $part . $suffix) as $key => $value) {
				$totals[$key] = (($totals[$key] ?? 0.0) + $value);
			}
		}

		return $totals;
	}//end addGroups()

	/**
	 * The revenue per client, the largest first and named: settled and confirmed POS sales and won lead value added up.
	 *
	 * @param RenderedReport $report The render.
	 * @param string         $suffix The end of the section keys, ByClient.
	 *
	 * @return array<int, array{date: string, value: float}> At most TOP_CUSTOMERS_LIMIT entries, rows without a client left out.
	 *
	 * @throws RuntimeException When the template lacks one of the series.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function topCustomers(RenderedReport $report, string $suffix): array {
		$byClient = self::addGroups(report: $report, suffix: $suffix);
		unset($byClient['']);
		arsort($byClient);
		$series = [];
		foreach (array_slice($byClient, 0, self::TOP_CUSTOMERS_LIMIT, true) as $client => $value) {
			$series[] = ['date' => $this->clientName(clientId: (string)$client), 'value' => round($value, 2)];
		}

		return $series;
	}//end topCustomers()

	/**
	 * The POS line revenue per product category, the largest first and named.
	 *
	 * A category without a name row keeps its reference as written, and a line whose product has no category is reported as Other.
	 *
	 * @param RenderedReport $report The render.
	 *
	 * @return array<int, array{date: string, value: float}> One entry per category, values rounded to cents.
	 *
	 * @throws RuntimeException When the template lacks one of the series.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function productCategoryRevenue(RenderedReport $report): array {
		$totals = [];
		foreach (self::CATEGORY_REVENUE_PARTS as $part) {
			foreach ($report->values(key: $part) as $reference => $value) {
				$name = $this->categoryName(reference: (string)$reference);
				$totals[$name] = (($totals[$name] ?? 0.0) + $value);
			}
		}

		arsort($totals);
		$series = [];
		foreach ($totals as $name => $value) {
			$series[] = ['date' => (string)$name, 'value' => round($value, 2)];
		}

		return $series;
	}//end productCategoryRevenue()

	/**
	 * A product category's display name; the reference when it cannot be read, Other when there is none.
	 *
	 * @param string $reference The category reference a line's product carries.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function categoryName(string $reference): string {
		if ($reference === '') {
			return self::NO_CATEGORY;
		}

		try {
			$category = $this->objectService->find(id: $reference, options: new ObjectFindOptions(register: self::REGISTER, schema: 'productCategory'));
		} catch (Throwable) {
			return $reference;
		}

		if ($category === null) {
			return $reference;
		}

		return (string)(($this->toArray(object: $category))['name'] ?? $reference);
	}//end categoryName()

	/**
	 * A client's display name; the id when it cannot be read.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function clientName(string $clientId): string {
		try {
			$client = $this->objectService->find(id: $clientId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'client'));
		} catch (Throwable) {
			return $clientId;
		}

		if ($client === null) {
			return $clientId;
		}

		$row = $this->toArray(object: $client);

		return (string)($row['name'] ?? $clientId);
	}//end clientName()

	/**
	 * The per-category counts as the old trend answered them: no empty category,
	 * no zero count, the largest first (equal counts keep the engine's order).
	 *
	 * @param array<int, array<string, mixed>> $groups The rendered groups.
	 *
	 * @return array<int, array{date: string, value: int}>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function categorySeries(array $groups): array {
		$counts = [];
		foreach ($groups as $group) {
			$counts[(string)($group['key'] ?? '')] = (int)($group['value'] ?? 0);
		}

		unset($counts['']);
		arsort($counts);

		return array_map(
			static fn(string $category, int $count): array => ['date' => $category, 'value' => $count],
			array_keys(array_filter($counts, static fn(int $count): bool => $count > 0)),
			array_values(array_filter($counts, static fn(int $count): bool => $count > 0))
		);
	}//end categorySeries()

	/**
	 * The template as OpenRegister holds it.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When it is not installed.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function template(): array {
		$found = $this->objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::TEMPLATES, schema: self::TEMPLATES),
			filters: ['slug' => self::TEMPLATE_SLUG]
		);

		foreach ((array)$found as $object) {
			$template = $this->toArray(object: $object);
			if (($template['slug'] ?? null) === self::TEMPLATE_SLUG) {
				return $template;
			}
		}

		throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' is not installed');
	}//end template()

	/**
	 * The four figures of one window, from the engine's json render.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return array<string, float|int|null>
	 *
	 * @throws RuntimeException When the template lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function figures(array $template, ReportPeriod $period): array {
		$report = $this->render(template: $template, period: $period);
		$sections = $report->sections(keys: self::SECTION_KEYS);

		return [
			'leadConversionRate' => self::metricValue(section: $sections['leadConversionRate']),
			'avgRequestResolutionTime' => self::metricValue(section: $sections['avgRequestResolutionTime']),
			'contactMomentVolume' => (int)($sections['contactMomentVolume']['groups'][0]['value'] ?? 0),
			'customerSatisfactionScore' => null,
		];
	}//end figures()

	/**
	 * A metric section's value, null when the engine had nothing to compute it over.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function metricValue(array $section): ?float {
		$value = ($section['metric']['value'] ?? null);
		if (is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end metricValue()

	/**
	 * The template rendered to json for a window.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return RenderedReport
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function render(array $template, ReportPeriod $period): RenderedReport {
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');

		return new RenderedReport(template: $template, document: json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
	}//end render()
}//end class
