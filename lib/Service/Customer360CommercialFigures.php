<?php

/**
 * Pipelinq Customer360CommercialFigures.
 *
 * The commercial overview's figures from the customer-360 template: the realised
 * figures for a period and the one before, the open pipeline narrowed by the
 * list's filter, its weighted forecast, and the share and cover computed from them.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ForecastServiceInterface;
use OCA\Pipelinq\Service\Support\WinChanceWeightedValue;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Throwable;

/**
 * Renders the commercial sections of customer-360 and answers in the commercial overview's shape.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
class Customer360CommercialFigures {
	use CastingPayloadToArray;
	use WinChanceWeightedValue;

	/**
	 * The register the pipelines live in.
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * The period the open pipeline counts over: every object.
	 */
	private const ALL_TIME_FROM = '1970-01-01';

	/**
	 * The days each period selector spans.
	 *
	 * @var array<string, int>
	 */
	private const PERIOD_DAYS = Customer360ReportService::PERIOD_DAYS;

	/**
	 * The sections whose leads the list's filter narrows.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_SECTIONS = ['openLeadValue', 'openLeadCount', 'openLeadWeights'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the pipelines.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param ITimeFactory            $clock         Gives today.
	 * @param IAppConfig              $appConfig     Holds the pipeline target.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly ITimeFactory $clock,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The commercial overview for a scope: realised, open pipeline, won share and cover.
	 *
	 * @param array<string, mixed> $template The customer-360 template.
	 * @param array{period: string, leadFilter: array<string, mixed>} $scope The period and the lead filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws \RuntimeException When the template lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function commercial(array $template, array $scope): array {
		$realised = $this->realisedCommercial(template: $template, period: $scope['period']);
		$open = $this->openPipeline(template: $template, leadFilter: $scope['leadFilter']);
		$cover = $this->pipelineCover(openValue: $open['openPipelineValue'], wonValue: $realised['wonValue']);
		$previous = $realised['previousPeriod'];
		unset($realised['previousPeriod']);

		$share = ['wonShareOfOpen' => self::wonShare(won: $realised['wonValue'], open: $open['openPipelineValue'])];

		return $realised + $open + $share + $cover + ['previousPeriod' => $previous];
	}//end commercial()

	/**
	 * The won value as a whole percentage of the open value, null with nothing open.
	 *
	 * @param float $won  The won value.
	 * @param float $open The open pipeline value.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function wonShare(float $won, float $open): ?int {
		if ($open > 0.0) {
			return (int)round(($won * 100.0) / $open);
		}

		return null;
	}//end wonShare()

	/**
	 * How much of the pipeline target is left after the won value, and how often the open value covers it.
	 *
	 * @param float $openValue The open pipeline value.
	 * @param float $wonValue  The won value of the period.
	 *
	 * @return array{targetRemaining: float|null, pipelineCover: float|null} Both null without a target.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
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
	 * @param array<string, mixed> $template The template.
	 * @param string               $period   week, month, quarter or year.
	 *
	 * @return array<string, mixed> The six figures and previousPeriod with the same six.
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws \RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function realisedCommercial(array $template, string $period): array {
		$days = self::PERIOD_DAYS[$period] ?? throw new InvalidArgumentException('Invalid period');

		$today = new DateTimeImmutable($this->clock->getDateTime('today')->format('Y-m-d'));
		$from = $today->modify(sprintf('-%d days', ($days - 1)));
		$previousTo = $from->modify('-1 day');
		$previousFrom = $previousTo->modify(sprintf('-%d days', ($days - 1)));

		$current = $this->realised(template: $template, period: new ReportPeriod(from: $from->format('Y-m-d'), to: $today->format('Y-m-d')));
		$previous = $this->realised(template: $template, period: new ReportPeriod(from: $previousFrom->format('Y-m-d'), to: $previousTo->format('Y-m-d')));

		return $current + ['previousPeriod' => $previous];
	}//end realisedCommercial()

	/**
	 * The six realised figures of one window.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function realised(array $template, ReportPeriod $period): array {
		$report = $this->render(template: $template, period: $period);
		$counts = $report->values(key: 'closedLeadsByStatus') + ['won' => 0.0, 'lost' => 0.0];
		$wonValue = round(($report->values(key: 'closedLeadValueByStatus')['won'] ?? 0.0), 2);
		$sales = array_sum($report->values(key: 'settledSalesTotal')) + array_sum($report->values(key: 'confirmedSalesTotal'));
		[$won, $lost] = [(int)$counts['won'], (int)$counts['lost']];

		return [
			'revenue' => round(($sales + $wonValue), 2),
			'wonValue' => $wonValue,
			'winRate' => self::winRate(won: $won, lost: $lost),
			'avgDealSize' => self::averageDeal(value: $wonValue, won: $won),
			'wonCount' => $won,
			'lostCount' => $lost,
		];
	}//end realised()

	/**
	 * The share of the closed deals that were won, in percent, null when none closed.
	 *
	 * @param int $won  Deals won.
	 * @param int $lost Deals lost.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function winRate(int $won, int $lost): ?float {
		if (($won + $lost) > 0) {
			return round(((float)$won * 100.0) / (float)($won + $lost), 1);
		}

		return null;
	}//end winRate()

	/**
	 * The mean won deal, null when none was won.
	 *
	 * @param float $value The won value.
	 * @param int   $won   Deals won.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function averageDeal(float $value, int $won): ?float {
		if ($won > 0) {
			return round($value / (float)$won, 2);
		}

		return null;
	}//end averageDeal()

	/**
	 * The open pipeline's figures over all time, narrowed by the list's filter.
	 *
	 * @param array<string, mixed> $template   The customer-360 template.
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array{weightedForecast: float, openPipelineValue: float, openCount: int, scoredOpenCount: int}
	 *
	 * @throws \RuntimeException When the template lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function openPipeline(array $template, array $leadFilter): array {
		$template = $this->withLeadFilter(template: $template, filter: $leadFilter);
		$today = $this->clock->getDateTime('today')->format('Y-m-d');
		$report = $this->render(template: $template, period: new ReportPeriod(from: self::ALL_TIME_FROM, to: $today));
		$forecast = $this->forecast(leads: $this->weightRows(report: $report));

		return [
			'weightedForecast' => round($forecast['weighted'], 2),
			'openPipelineValue' => round(array_sum($report->values(key: 'openLeadValue')), 2),
			'openCount' => (int)array_sum($report->values(key: 'openLeadCount')),
			'scoredOpenCount' => $forecast['scored'],
		];
	}//end openPipeline()

	/**
	 * The open leads' value weighed by their win chance, and how many carry a score.
	 *
	 * @param array<int, array<string, mixed>> $leads The open leads.
	 *
	 * @return array{weighted: float, scored: int}
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function forecast(array $leads): array {
		$chances = $this->stageChances(pipelines: $this->pipelinesOf(leads: $leads));
		$weighted = 0.0;
		$scored = 0;
		foreach ($leads as $lead) {
			$scored += (int)is_numeric($lead['qualificationScore']);
			$weighted += $this->winChanceWeightedValue(lead: $lead, stageChance: $this->stageChanceOf(lead: $lead, chances: $chances));
		}

		return ['weighted' => $weighted, 'scored' => $scored];
	}//end forecast()

	/**
	 * The open leads the weights section lists, as value, score, pipeline and stage.
	 *
	 * @param RenderedReport $report The render.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \RuntimeException When the template lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function weightRows(RenderedReport $report): array {
		$leads = [];
		foreach ($report->rows(key: 'openLeadWeights') as $cells) {
			// A row of one cell is the engine's note that the list was cut at its limit.
			if (is_array($cells) === true && count($cells) === 4) {
				[$value, $score, $pipeline, $stage] = array_values($cells);
				$leads[] = ['value' => $value, 'qualificationScore' => $score, 'pipeline' => (string)$pipeline, 'stage' => (string)$stage];
			}
		}

		return $leads;
	}//end weightRows()

	/**
	 * The pipelines the leads sit in, as the reader may see them; one read per pipeline.
	 *
	 * @param array<int, array<string, mixed>> $leads The listed leads.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function pipelinesOf(array $leads): array {
		$pipelines = [];
		foreach (array_unique(array_filter(array_column($leads, 'pipeline'))) as $pipelineId) {
			try {
				$pipeline = $this->objectService->find(id: (string)$pipelineId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'pipeline'));
			} catch (Throwable) {
				continue;
			}

			if ($pipeline !== null) {
				$pipelines[] = ['id' => (string)$pipelineId] + $this->toArray(object: $pipeline);
			}
		}

		return $pipelines;
	}//end pipelinesOf()

	/**
	 * The template with the list's filter added to the open-lead sections, each keeping its own filters.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $filter   Field => value or values, from the list.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function withLeadFilter(array $template, array $filter): array {
		$fields = self::filterFields(filter: $filter);
		foreach ((array)($template['sections'] ?? []) as $position => $section) {
			if (in_array(($section['key'] ?? null), self::OPEN_SECTIONS, true) === true) {
				$template['sections'][$position]['filters'] = array_merge($fields, (array)($section['filters'] ?? []));
			}
		}

		return $template;
	}//end withLeadFilter()

	/**
	 * The filter keys that are plain field names, a single value where the list sent one.
	 *
	 * @param array<string, mixed> $filter The list's filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function filterFields(array $filter): array {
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

		return $fields;
	}//end filterFields()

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
