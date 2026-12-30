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
use RuntimeException;
use Throwable;

/**
 * Renders the commercial sections of customer-360 and answers in the commercial overview's shape.
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */
class Customer360CommercialFigures {
	use CastingPayloadToArray;
	use TemplateSectionGroups;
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
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the pipelines.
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
	 * The commercial overview's engine figures: the realised figures for a period and the one before,
	 * the open pipeline narrowed by the list's filter, the won share of the open value and the cover
	 * of the remaining pipeline target.
	 *
	 * @param array<string, mixed> $template   The template.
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
	public function commercial(array $template, string $period, array $leadFilter): array {
		$realised = $this->realisedCommercial(template: $template, period: $period);
		$open = $this->openPipeline(template: $template, leadFilter: $leadFilter);

		$wonShare = null;
		if ($open['openPipelineValue'] > 0.0) {
			$wonShare = (int)round(($realised['wonValue'] * 100.0) / $open['openPipelineValue']);
		}

		$cover = $this->pipelineCover(openValue: $open['openPipelineValue'], wonValue: $realised['wonValue']);

		$previous = $realised['previousPeriod'];
		unset($realised['previousPeriod']);

		return $realised + $open + ['wonShareOfOpen' => $wonShare] + $cover + ['previousPeriod' => $previous];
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
	 * @param array<string, mixed> $template The template.
	 * @param string               $period   week, month, quarter or year.
	 *
	 * @return array<string, mixed> The six figures and previousPeriod with the same six.
	 *
	 * @throws InvalidArgumentException When the period is not recognised.
	 * @throws RuntimeException When the template is not installed or lacks a section.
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
	 * @param array<string, mixed> $template   The template.
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array{weightedForecast: float, openPipelineValue: float, openCount: int, scoredOpenCount: int}
	 *
	 * @throws RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function openPipeline(array $template, array $leadFilter): array {
		$sections = ['openLeadValue', 'openLeadCount', 'openLeadWeights'];
		$template = $this->withLeadFilter(template: $template, sections: $sections, filter: $leadFilter);

		$today = $this->clock->getDateTime('today')->format('Y-m-d');
		$rendered = $this->generator->generate(template: $template, period: new ReportPeriod(from: self::ALL_TIME_FROM, to: $today), format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$value = array_sum(self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'openLeadValue')));
		$count = array_sum(self::groupValues(groups: $this->sectionGroups(template: $template, document: $document, key: 'openLeadCount')));

		$leads = $this->weightRows(template: $template, document: $document);
		$chances = $this->stageChances(pipelines: $this->pipelinesOf(leads: $leads));
		$weighted = 0.0;
		$scored = 0;
		foreach ($leads as $lead) {
			if (is_numeric($lead['qualificationScore']) === true) {
				$scored++;
			}

			$weighted += $this->winChanceWeightedValue(lead: $lead, stageChance: $this->stageChanceOf(lead: $lead, chances: $chances));
		}

		return [
			'weightedForecast' => round($weighted, 2),
			'openPipelineValue' => round($value, 2),
			'openCount' => (int)$count,
			'scoredOpenCount' => $scored,
		];
	}//end openPipeline()

	/**
	 * The open leads the rows section listed, as value, qualificationScore, pipeline and stage.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $document The json render.
	 *
	 * @return array<int, array{value: mixed, qualificationScore: mixed, pipeline: string, stage: string}>
	 *
	 * @throws RuntimeException When the template lacks the section.
	 */
	private function weightRows(array $template, array $document): array {
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			if (($section['key'] ?? null) !== 'openLeadWeights') {
				continue;
			}

			$leads = [];
			foreach ((array)($document['sections'][$position]['table']['rows'] ?? []) as $cells) {
				// A row of one cell is the engine's note that the list was cut at its limit.
				if (is_array($cells) === false || count($cells) !== 4) {
					continue;
				}

				[$value, $score, $pipeline, $stage] = array_values($cells);
				$leads[] = ['value' => $value, 'qualificationScore' => $score, 'pipeline' => (string)$pipeline, 'stage' => (string)$stage];
			}

			return $leads;
		}

		throw new RuntimeException('The report template ' . Customer360ReportService::TEMPLATE_SLUG . ' lacks the sections openLeadWeights');
	}//end weightRows()

	/**
	 * The pipelines the leads sit in, as the reader may see them; one read per pipeline.
	 *
	 * @param array<int, array<string, mixed>> $leads The listed leads.
	 *
	 * @return array<int, array<string, mixed>>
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
}//end class
