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
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\Customer360ReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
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
	 * How many customers the top-customers trend returns.
	 */
	private const TOP_CUSTOMERS_LIMIT = 8;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param ITimeFactory            $clock         Gives today.
	 * @param IAppConfig              $appConfig     Holds the pipeline target.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly ITimeFactory $clock,
		private readonly IAppConfig $appConfig,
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
		$template = $this->template();

		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		if ($metric === 'pipeline-by-stage') {
			$from = new DateTimeImmutable(self::ALL_TIME_FROM);
		}
		$window = new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d'));
		$rendered = $this->generator->generate(template: $template, period: $window, format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		if ($metric === 'top-customers') {
			$customers = $this->topCustomers(template: $template, document: $document, suffix: $sections[$period]);
			return ['metric' => $metric, 'period' => $period, 'series' => $customers];
		}

		if ($metric === 'revenue') {
			$revenue = $this->revenueSeries(template: $template, document: $document, interval: $sections[$period]);
			return ['metric' => $metric, 'period' => $period, 'series' => $revenue];
		}

		$groups = $this->sectionGroups(template: $template, document: $document, key: $sections[$period]);
		if ($metric === 'requests-by-category') {
			return ['metric' => $metric, 'period' => $period, 'series' => self::categorySeries(groups: $groups)];
		}

		if ($metric === 'pipeline-by-stage') {
			$order = $this->sectionGroups(template: $template, document: $document, key: 'openStageOrder');
			return ['metric' => $metric, 'period' => $period, 'series' => self::stageSeries(groups: $groups, order: $order)];
		}

		$series = [];
		foreach ($groups as $group) {
			$value = round((float)($group['value'] ?? 0), 2);
			if ($metric === 'leads') {
				$value = (int)($group['value'] ?? 0);
			}

			$series[] = ['date' => (string)($group['key'] ?? ''), 'value' => $value];
		}

		return ['metric' => $metric, 'period' => $period, 'series' => $series];
	}//end trend()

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
		$template = $this->template();
		$today = $this->clock->getDateTime('today')->format('Y-m-d');
		$rendered = $this->generator->generate(template: $template, period: new ReportPeriod(from: self::ALL_TIME_FROM, to: $today), format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$leads = self::statusCounts(
			groups: $this->sectionGroups(template: $template, document: $document, key: 'leadFunnel'),
			statuses: ['open', 'won', 'lost']
		);
		$requests = self::statusCounts(
			groups: $this->sectionGroups(template: $template, document: $document, key: 'requestFunnel'),
			statuses: ['new', 'in_progress', 'completed', 'rejected']
		);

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
	 */
	private static function stageSeries(array $groups, array $order): array {
		$orders = array_column($order, 'value', 'key');
		$rows = [];
		foreach ($groups as $group) {
			$stage = (string)($group['key'] ?? '');
			$rank = 999;
			if (is_numeric($orders[$stage] ?? null) === true) {
				$rank = (int)$orders[$stage];
			}

			$name = $stage;
			if ($stage === '') {
				$name = 'Unassigned';
			}

			$rows[] = ['date' => $name, 'value' => round((float)($group['value'] ?? 0), 2), 'order' => $rank];
		}

		usort($rows, static fn(array $left, array $right): int => ($left['order'] <=> $right['order']));
		return array_map(static fn(array $row): array => ['date' => $row['date'], 'value' => $row['value']], $rows);
	}//end stageSeries()

	/**
	 * The revenue per bucket: the settled and confirmed POS sales and the won lead value added up, oldest bucket first.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 * @param string               $interval Day, Week or Month.
	 *
	 * @return array<int, array{date: string, value: float}>
	 *
	 * @throws RuntimeException When the template lacks one of the series.
	 */
	private function revenueSeries(array $template, array $document, string $interval): array {
		$buckets = [];
		foreach (self::REVENUE_PARTS as $part) {
			foreach ($this->sectionGroups(template: $template, document: $document, key: $part . 'Per' . $interval) as $group) {
				$bucket = (string)($group['key'] ?? '');
				$buckets[$bucket] = (($buckets[$bucket] ?? 0.0) + (float)($group['value'] ?? 0));
			}
		}

		ksort($buckets);
		$series = [];
		foreach ($buckets as $bucket => $value) {
			$series[] = ['date' => (string)$bucket, 'value' => round($value, 2)];
		}

		return $series;
	}//end revenueSeries()

	/**
	 * The revenue per client, the largest first and named: settled and confirmed POS sales and won lead value added up.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 * @param string               $suffix   The end of the section keys, ByClient.
	 *
	 * @return array<int, array{date: string, value: float}> At most TOP_CUSTOMERS_LIMIT entries, rows without a client left out.
	 *
	 * @throws RuntimeException When the template lacks one of the series.
	 */
	private function topCustomers(array $template, array $document, string $suffix): array {
		$byClient = [];
		foreach (self::REVENUE_PARTS as $part) {
			foreach ($this->sectionGroups(template: $template, document: $document, key: $part . $suffix) as $group) {
				$client = (string)($group['key'] ?? '');
				if ($client !== '') {
					$byClient[$client] = (($byClient[$client] ?? 0.0) + (float)($group['value'] ?? 0));
				}
			}
		}

		arsort($byClient);
		$series = [];
		foreach (array_slice($byClient, 0, self::TOP_CUSTOMERS_LIMIT, true) as $client => $value) {
			$series[] = ['date' => $this->clientName(clientId: (string)$client), 'value' => round($value, 2)];
		}

		return $series;
	}//end topCustomers()

	/**
	 * A client's display name; the id when it cannot be read.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return string The name.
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
	 */
	private static function categorySeries(array $groups): array {
		$counts = [];
		foreach ($groups as $group) {
			$category = (string)($group['key'] ?? '');
			$count = (int)($group['value'] ?? 0);
			if ($category !== '' && $count > 0) {
				$counts[$category] = $count;
			}
		}

		arsort($counts);
		$series = [];
		foreach ($counts as $category => $count) {
			$series[] = ['date' => (string)$category, 'value' => $count];
		}

		return $series;
	}//end categorySeries()

	/**
	 * The commercial overview's engine figures: the realised figures for a period and the one before,
	 * the open pipeline narrowed by the list's filter, the won share of the open value and the cover
	 * of the remaining pipeline target.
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
		$realised = $this->realisedCommercial(period: $period);
		$open = $this->openPipeline(leadFilter: $leadFilter);

		$wonShare = null;
		if ($open['openPipelineValue'] > 0.0) {
			$wonShare = (int)round(($realised['wonValue'] * 100.0) / $open['openPipelineValue']);
		}

		$cover = $this->pipelineCover(openValue: $open['openPipelineValue'], wonValue: $realised['wonValue']);

		return $realised + $open + ['wonShareOfOpen' => $wonShare] + $cover;
	}//end commercial()

	/**
	 * How much of the pipeline target is left after the won value, and how often the open value covers it.
	 *
	 * @param float $openValue The open pipeline value.
	 * @param float $wonValue  The won value of the period.
	 *
	 * @return array{targetRemaining: float|null, pipelineCover: float|null} Both null without a target.
	 */
	private function pipelineCover(float $openValue, float $wonValue): array {
		$target = $this->appConfig->getValueInt(AppIdentity::APP_ID, ForecastServiceInterface::PIPELINE_TARGET_KEY, 0);
		if ($target <= 0) {
			return ['targetRemaining' => null, 'pipelineCover' => null];
		}

		$remaining = max(0.0, ((float)$target - $wonValue));
		if ($remaining <= 0.0) {
			return ['targetRemaining' => 0.0, 'pipelineCover' => null];
		}

		return ['targetRemaining' => round($remaining, 2), 'pipelineCover' => round(($openValue / $remaining), 1)];
	}//end pipelineCover()

	/**
	 * The realised commercial figures for a period and the period before it.
	 *
	 * Revenue adds the settled and confirmed POS sales to the won lead value as it is
	 * shown (rounded to cents), as the old overview did.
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
		$days = self::PERIOD_DAYS[$period] ?? throw new InvalidArgumentException('Invalid period');
		$template = $this->template();

		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		$previousTo = $from->modify('-1 day');
		$previousFrom = $previousTo->modify(sprintf('-%d days', ($days - 1)));

		$current = $this->realised(template: $template, period: new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d')));
		$previous = $this->realised(template: $template, period: new ReportPeriod(from: $previousFrom->format('Y-m-d'), to: $previousTo->format('Y-m-d')));

		return $current + ['previousPeriod' => $previous];
	}//end realisedCommercial()

	/**
	 * The six realised figures of one window, from the engine's json render.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return array{revenue: float, wonValue: float, winRate: float|null, avgDealSize: float|null, wonCount: int, lostCount: int}
	 *
	 * @throws RuntimeException When the template lacks a section.
	 */
	private function realised(array $template, ReportPeriod $period): array {
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$counts = self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'closedLeadsByStatus'));
		$values = self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'closedLeadValueByStatus'));
		$sales = 0.0;
		foreach (['settledSalesTotal', 'confirmedSalesTotal'] as $key) {
			$sales += array_sum(self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: $key)));
		}

		$wonCount = (int)($counts['won'] ?? 0);
		$lostCount = (int)($counts['lost'] ?? 0);
		$wonValue = round((float)($values['won'] ?? 0), 2);

		$winRate = null;
		if (($wonCount + $lostCount) > 0) {
			$winRate = round(((float)$wonCount * 100.0) / (float)($wonCount + $lostCount), 1);
		}

		$avgDealSize = null;
		if ($wonCount > 0) {
			$avgDealSize = round($wonValue / (float)$wonCount, 2);
		}

		return [
			'revenue' => round(($sales + $wonValue), 2),
			'wonValue' => $wonValue,
			'winRate' => $winRate,
			'avgDealSize' => $avgDealSize,
			'wonCount' => $wonCount,
			'lostCount' => $lostCount,
		];
	}//end realised()

	/**
	 * The open pipeline's value and lead count over all time, narrowed by the list's filter.
	 *
	 * A filter key that is not a plain field name is ignored, and the filter cannot widen the
	 * sections beyond the open leads, as in the old overview.
	 *
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array{openPipelineValue: float, openCount: int}
	 *
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[Override]
	public function openPipeline(array $leadFilter): array {
		$template = $this->withLeadFilter(template: $this->template(), sections: ['openLeadValue', 'openLeadCount'], filter: $leadFilter);

		$today = $this->clock->getDateTime('today')->format('Y-m-d');
		$rendered = $this->generator->generate(template: $template, period: new ReportPeriod(from: self::ALL_TIME_FROM, to: $today), format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$value = array_sum(self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'openLeadValue')));
		$count = array_sum(self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'openLeadCount')));

		return ['openPipelineValue' => round($value, 2), 'openCount' => (int)$count];
	}//end openPipeline()

	/**
	 * The template with the list's filter added to the named sections, their own status kept.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<int, string>   $sections The section keys to narrow.
	 * @param array<string, mixed> $filter   Field => value or values.
	 *
	 * @return array<string, mixed>
	 */
	private function withLeadFilter(array $template, array $sections, array $filter): array {
		$fields = [];
		foreach ($filter as $key => $expected) {
			if (is_string($key) === true && preg_match('/^[A-Za-z0-9_]+$/', $key) === 1) {
				$values = array_values(array_map('strval', (array)$expected));
				$fields[$key] = $values;
				if (count($values) === 1) {
					$fields[$key] = $values[0];
				}
			}
		}

		foreach ((array)($template['sections'] ?? []) as $position => $section) {
			if (in_array(($section['key'] ?? null), $sections, true) === true) {
				$own = (array)($section['filters'] ?? []);
				$template['sections'][$position]['filters'] = array_merge($fields, $own);
			}
		}

		return $template;
	}//end withLeadFilter()

	/**
	 * A section's groups as key => value.
	 *
	 * @param array<int, array<string, mixed>> $groups The rendered groups.
	 *
	 * @return array<string, float>
	 */
	private static function groupValues(array $groups): array {
		$values = [];
		foreach ($groups as $group) {
			$values[(string)($group['key'] ?? '')] = (float)($group['value'] ?? 0);
		}

		return $values;
	}//end groupValues()

	/**
	 * The groups of one rendered section, found by its key in the template.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 * @param string               $key      The section key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 */
	private function sectionGroups(array $template, array $document, string $key): array {
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			if (($section['key'] ?? null) === $key) {
				return array_values((array)($document['sections'][$position]['groups'] ?? []));
			}
		}

		throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' lacks the sections ' . $key);
	}//end sectionGroups()

	/**
	 * The template as OpenRegister holds it.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When it is not installed.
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
	 */
	private function figures(array $template, ReportPeriod $period): array {
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$byKey = [];
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			$byKey[(string)($section['key'] ?? '')] = (array)($document['sections'][$position] ?? []);
		}

		$missing = array_diff(self::SECTION_KEYS, array_keys($byKey));
		if ($missing !== []) {
			throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' lacks the sections ' . implode(', ', $missing));
		}

		return [
			'leadConversionRate' => self::metricValue(section: $byKey['leadConversionRate']),
			'avgRequestResolutionTime' => self::metricValue(section: $byKey['avgRequestResolutionTime']),
			'contactMomentVolume' => (int)($byKey['contactMomentVolume']['groups'][0]['value'] ?? 0),
			'customerSatisfactionScore' => null,
		];
	}//end figures()

	/**
	 * A metric section's value, null when the engine had nothing to compute it over.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 *
	 * @return float|null
	 */
	private static function metricValue(array $section): ?float {
		$value = ($section['metric']['value'] ?? null);
		if (is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end metricValue()
}//end class
