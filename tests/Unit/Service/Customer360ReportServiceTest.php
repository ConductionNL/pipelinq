<?php

/**
 * Unit tests for Customer360ReportService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\Customer360CommercialFigures;
use OCA\Pipelinq\Service\Customer360ReportService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The overview is the engine's json render of customer-360 for the period and the period before it.
 */
class Customer360ReportServiceTest extends TestCase {
	/**
	 * The periods the fake engine was asked for, in order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $periods = [];

	/**
	 * The formats the fake engine was asked to write, in order.
	 *
	 * @var array<int, string>
	 */
	private array $formats = [];

	/**
	 * The templates the fake engine was asked to render, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $templates = [];

	/**
	 * The app configuration the service reads the pipeline target from, when a test sets one.
	 */
	private ?IAppConfig $appConfig = null;

	/**
	 * The objects find() answers, by id.
	 *
	 * @var array<string, ObjectEntityInterface>
	 */
	private array $found = [];

	/**
	 * A month reads the 30 days up to today and the 30 days before them, and maps the sections.
	 *
	 * @return void
	 */
	public function testMonthReadsTwoWindowsAndMapsTheSections(): void {
		$service = $this->service(template: self::template(), documents: [
			self::document(conversion: 33.3, hours: 10.28, contactMoments: 3),
			self::document(conversion: null, hours: null, contactMoments: 0),
		]);

		$overview = $service->overview(period: 'month');

		$this->assertSame([['2026-12-01', '2026-12-30'], ['2026-11-01', '2026-11-30']], $this->periods);
		$this->assertSame(['json', 'json'], $this->formats);
		$this->assertSame(
			[
				'leadConversionRate' => 33.3,
				'avgRequestResolutionTime' => 10.28,
				'contactMomentVolume' => 3,
				'customerSatisfactionScore' => null,
				'period' => 'month',
				'previousPeriod' => [
					'leadConversionRate' => null,
					'avgRequestResolutionTime' => null,
					'contactMomentVolume' => 0,
					'customerSatisfactionScore' => null,
				],
			],
			$overview
		);
	}//end testMonthReadsTwoWindowsAndMapsTheSections()

	/**
	 * A week is today and the six days before it.
	 *
	 * @return void
	 */
	public function testWeekIsSevenDaysIncludingToday(): void {
		$document = self::document(conversion: 50.0, hours: 1.0, contactMoments: 1);
		$this->service(template: self::template(), documents: [$document, $document])->overview(period: 'week');

		$this->assertSame([['2026-12-24', '2026-12-30'], ['2026-12-17', '2026-12-23']], $this->periods);
	}//end testWeekIsSevenDaysIncludingToday()

	/**
	 * A quarter's leads trend reads the weekly series over 90 days, counts as integers.
	 *
	 * @return void
	 */
	public function testQuarterLeadsTrendReadsTheWeeklySeries(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'leadsPerDay', 'type' => 'series'];
		$template['sections'][] = ['key' => 'leadsPerWeek', 'type' => 'series'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'leadsPerDay', 'groups' => [['key' => '2026-12-29', 'value' => 9]]];
		$document['sections'][] = ['key' => 'leadsPerWeek', 'groups' => [['key' => '2026-W52', 'value' => 4.0], ['key' => '2026-W53', 'value' => 2]]];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'leads', period: 'quarter');

		$this->assertSame([['2026-10-02', '2026-12-30']], $this->periods);
		$this->assertSame(['metric' => 'leads', 'period' => 'quarter', 'series' => [['date' => '2026-W52', 'value' => 4], ['date' => '2026-W53', 'value' => 2]]], $trend);
	}//end testQuarterLeadsTrendReadsTheWeeklySeries()

	/**
	 * A month's pipeline-value trend reads the daily sums, rounded to cents.
	 *
	 * @return void
	 */
	public function testMonthPipelineValueTrendReadsTheDailySums(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'pipelineValuePerDay', 'type' => 'series'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'pipelineValuePerDay', 'groups' => [['key' => '2026-12-02', 'value' => 150.255]]];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'pipeline-value', period: 'month');

		$this->assertSame([['date' => '2026-12-02', 'value' => 150.26]], $trend['series']);
	}//end testMonthPipelineValueTrendReadsTheDailySums()

	/**
	 * A trend the template does not carry is refused, and a missing series section too.
	 *
	 * @return void
	 */
	public function testUnknownTrendAndMissingSeriesAreRefused(): void {
		try {
			$this->service(template: self::template(), documents: [])->trend(metric: 'churn', period: 'month');
			$this->fail('an unknown trend was answered');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Unsupported metric', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('lacks the sections leadsPerMonth');
		$this->service(template: self::template(), documents: [self::document(conversion: null, hours: null, contactMoments: 0)])->trend(metric: 'leads', period: 'year');
	}//end testUnknownTrendAndMissingSeriesAreRefused()

	/**
	 * Requests per category leave out an empty category and a zero count, the largest first.
	 *
	 * @return void
	 */
	public function testRequestsByCategoryAsTheOldSeries(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'requestsByCategory', 'type' => 'grouped'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'requestsByCategory', 'groups' => [
			['key' => 'parking', 'value' => 2],
			['key' => '', 'value' => 5],
			['key' => 'waste', 'value' => 7],
			['key' => 'permits', 'value' => 0],
		]];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'requests-by-category', period: 'year');

		$this->assertSame([['date' => 'waste', 'value' => 7], ['date' => 'parking', 'value' => 2]], $trend['series']);
		$this->assertSame([['2025-12-31', '2026-12-30']], $this->periods);
	}//end testRequestsByCategoryAsTheOldSeries()

	/**
	 * The funnels count each status over all time, 0 for one the engine left out, with their shares.
	 *
	 * @return void
	 */
	public function testFunnelsCountEveryStatusOverAllTime(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'leadFunnel', 'type' => 'grouped'];
		$template['sections'][] = ['key' => 'requestFunnel', 'type' => 'grouped'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'leadFunnel', 'groups' => [['key' => 'open', 'value' => 5], ['key' => 'won', 'value' => 2], ['key' => 'lost', 'value' => 1]]];
		$document['sections'][] = ['key' => 'requestFunnel', 'groups' => [['key' => 'new', 'value' => 0], ['key' => 'completed', 'value' => 3]]];

		$funnels = $this->service(template: $template, documents: [$document])->funnels();

		$this->assertSame([['1970-01-01', '2026-12-30']], $this->periods);
		$this->assertSame(
			[
				'leadFunnel' => ['open' => 5, 'won' => 2, 'lost' => 1, 'conversionRate' => 25.0],
				'requestFunnel' => ['new' => 0, 'in_progress' => 0, 'completed' => 3, 'rejected' => 0, 'resolutionRate' => 100.0],
			],
			$funnels
		);
	}//end testFunnelsCountEveryStatusOverAllTime()

	/**
	 * Empty funnels give null shares, as before.
	 *
	 * @return void
	 */
	public function testEmptyFunnelsGiveNullShares(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'leadFunnel', 'type' => 'grouped'];
		$template['sections'][] = ['key' => 'requestFunnel', 'type' => 'grouped'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'leadFunnel', 'groups' => []];
		$document['sections'][] = ['key' => 'requestFunnel', 'groups' => []];

		$funnels = $this->service(template: $template, documents: [$document])->funnels();

		$this->assertNull($funnels['leadFunnel']['conversionRate']);
		$this->assertNull($funnels['requestFunnel']['resolutionRate']);
	}//end testEmptyFunnelsGiveNullShares()

	/**
	 * The pipeline by stage reads all time, sorts by stage order, names the empty stage
	 * Unassigned and puts a stage without an order last.
	 *
	 * @return void
	 */
	public function testPipelineByStageInStageOrder(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'openValueByStage', 'type' => 'grouped'];
		$template['sections'][] = ['key' => 'openStageOrder', 'type' => 'grouped'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'openValueByStage', 'groups' => [
			['key' => 'Proposal', 'value' => 300.005],
			['key' => '', 'value' => 40],
			['key' => 'Intake', 'value' => 100],
		]];
		$document['sections'][] = ['key' => 'openStageOrder', 'groups' => [['key' => 'Proposal', 'value' => 3], ['key' => 'Intake', 'value' => 1]]];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'pipeline-by-stage', period: 'week');

		$this->assertSame([['1970-01-01', '2026-12-30']], $this->periods);
		$this->assertSame(
			[['date' => 'Intake', 'value' => 100.0], ['date' => 'Proposal', 'value' => 300.01], ['date' => 'Unassigned', 'value' => 40.0]],
			$trend['series']
		);
	}//end testPipelineByStageInStageOrder()

	/**
	 * A stage whose order is not a number sorts after the numbered stages, like a stage without an order.
	 *
	 * @return void
	 */
	public function testAStageWithANonNumericOrderSortsLast(): void {
		$template = self::template();
		$template['sections'][] = ['key' => 'openValueByStage', 'type' => 'grouped'];
		$template['sections'][] = ['key' => 'openStageOrder', 'type' => 'grouped'];
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$document['sections'][] = ['key' => 'openValueByStage', 'groups' => [
			['key' => 'Odd', 'value' => 5],
			['key' => 'Second', 'value' => 20],
			['key' => 'First', 'value' => 10],
		]];
		$document['sections'][] = ['key' => 'openStageOrder', 'groups' => [['key' => 'Odd', 'value' => 'n/a'], ['key' => 'Second', 'value' => 2], ['key' => 'First', 'value' => 1]]];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'pipeline-by-stage', period: 'week');

		$this->assertSame(['First', 'Second', 'Odd'], array_column($trend['series'], 'date'));
	}//end testAStageWithANonNumericOrderSortsLast()

	/**
	 * A quarter's revenue adds the settled and confirmed sales and the won lead value per week.
	 *
	 * @return void
	 */
	public function testRevenueAddsTheThreeWeeklySeries(): void {
		$template = self::template();
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$values = ['settledSales' => [['key' => '2026-W51', 'value' => 100.004]], 'confirmedSales' => [['key' => '2026-W51', 'value' => 20], ['key' => '2026-W49', 'value' => 5]], 'wonLeadValue' => [['key' => '2026-W52', 'value' => 1000]]];
		foreach ($values as $part => $groups) {
			$template['sections'][] = ['key' => $part . 'PerWeek', 'type' => 'series'];
			$document['sections'][] = ['key' => $part . 'PerWeek', 'groups' => $groups];
		}

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'revenue', period: 'quarter');

		$this->assertSame([['date' => '2026-W49', 'value' => 5.0], ['date' => '2026-W51', 'value' => 120.0], ['date' => '2026-W52', 'value' => 1000.0]], $trend['series']);
	}//end testRevenueAddsTheThreeWeeklySeries()

	/**
	 * The realised commercial figures add POS sales to the won value, derive the win rate and deal size, for both windows.
	 *
	 * @return void
	 */
	public function testRealisedCommercialFiguresForBothWindows(): void {
		$template = self::template();
		$current = self::document(conversion: null, hours: null, contactMoments: 0);
		$previous = self::document(conversion: null, hours: null, contactMoments: 0);
		$parts = [
			'closedLeadsByStatus' => [[['key' => 'won', 'value' => 3], ['key' => 'lost', 'value' => 1]], [['key' => 'won', 'value' => 0], ['key' => 'lost', 'value' => 0]]],
			'closedLeadValueByStatus' => [[['key' => 'won', 'value' => 1000.005]], []],
			'settledSalesTotal' => [[['key' => 'settled', 'value' => 200.5]], []],
			'confirmedSalesTotal' => [[['key' => 'confirmed', 'value' => 49.5]], [['key' => 'confirmed', 'value' => 10]]],
		];
		foreach ($parts as $key => [$now, $before]) {
			$template['sections'][] = ['key' => $key, 'type' => 'grouped'];
			$current['sections'][] = ['key' => $key, 'groups' => $now];
			$previous['sections'][] = ['key' => $key, 'groups' => $before];
		}

		$figures = $this->service(template: $template, documents: [$current, $previous])->realisedCommercial(period: 'month');

		$this->assertSame([['2026-12-01', '2026-12-30'], ['2026-11-01', '2026-11-30']], $this->periods);
		$this->assertSame(
			[
				'revenue' => 1250.01,
				'wonValue' => 1000.01,
				'winRate' => 75.0,
				'avgDealSize' => 333.34,
				'wonCount' => 3,
				'lostCount' => 1,
				'previousPeriod' => [
					'revenue' => 10.0,
					'wonValue' => 0.0,
					'winRate' => null,
					'avgDealSize' => null,
					'wonCount' => 0,
					'lostCount' => 0,
				],
			],
			$figures
		);
	}//end testRealisedCommercialFiguresForBothWindows()

	/**
	 * The realised figures refuse an unknown period and a template without their sections.
	 *
	 * @return void
	 */
	public function testRealisedCommercialRefusesAnUnknownPeriodAndMissingSections(): void {
		try {
			$this->service(template: self::template(), documents: [])->realisedCommercial(period: 'decade');
			$this->fail('An unknown period is refused');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Invalid period', $e->getMessage());
		}

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('closedLeadsByStatus');
		$this->service(template: self::template(), documents: [self::document(conversion: null, hours: null, contactMoments: 0)])->realisedCommercial(period: 'week');
	}//end testRealisedCommercialRefusesAnUnknownPeriodAndMissingSections()

	/**
	 * The open pipeline reads every open lead, narrowed by the list's filter, which cannot change the status.
	 *
	 * @return void
	 */
	public function testOpenPipelineAddsTheListFilterAndKeepsTheStatus(): void {
		$template = self::template();
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		foreach (['openLeadValue' => 'sum', 'openLeadCount' => 'count', 'openLeadWeights' => 'rows'] as $key => $metric) {
			$template['sections'][] = ['key' => $key, 'type' => 'grouped', 'metric' => $metric, 'filters' => ['status' => 'open']];
		}

		$document['sections'][] = ['key' => 'openLeadValue', 'groups' => [['key' => 'open', 'value' => 10000.004]]];
		$document['sections'][] = ['key' => 'openLeadCount', 'groups' => [['key' => 'open', 'value' => 4]]];
		$document['sections'][] = ['key' => 'openLeadWeights', 'table' => ['columns' => ['value', 'qualificationScore', 'pipeline', 'stage'], 'rows' => [
			[4000, 50, 'p1', 'offer'],
			[1000, 150, 'p1', 'offer'],
			[3000, null, 'p1', 'offer'],
			[2000, null, 'p2', 'intake'],
			['Showing the first 4 of 5 leads (limit 4).'],
		]]];
		$pipeline = $this->createMock(ObjectEntityInterface::class);
		$pipeline->method('getObject')->willReturn(['stages' => [['name' => 'offer', 'probability' => 25], ['name' => 'deal', 'probability' => 80]]]);
		$this->found = ['p1' => $pipeline];

		$figures = $this->service(template: $template, documents: [$document])->openPipeline(
			leadFilter: ['source' => 'web', 'stage' => ['offer', 'deal'], 'status' => 'won', 'bad key' => 'x']
		);

		// 4000 at its score of 50, 1000 at its score clamped to 100, 3000 at the offer stage's 25, 2000 in an unreadable pipeline at 0.
		$this->assertSame(['weightedForecast' => 3750.0, 'openPipelineValue' => 10000.0, 'openCount' => 4, 'scoredOpenCount' => 2], $figures);
		$this->assertSame([['1970-01-01', '2026-12-30']], $this->periods);
		$expected = ['source' => 'web', 'stage' => ['offer', 'deal'], 'status' => 'open'];
		$this->assertSame($expected, $this->templates[0]['sections'][3]['filters']);
		$this->assertSame($expected, $this->templates[0]['sections'][4]['filters']);
		$this->assertSame($expected, $this->templates[0]['sections'][5]['filters']);
		$this->assertArrayNotHasKey('filters', $this->templates[0]['sections'][0]);
	}//end testOpenPipelineAddsTheListFilterAndKeepsTheStatus()

	/**
	 * The commercial figures add the won share of the open value and the cover of the remaining target.
	 *
	 * @return void
	 */
	public function testCommercialAddsTheShareAndTheCover(): void {
		$template = self::template();
		$documents = [];
		$sections = [
			'closedLeadsByStatus' => [['key' => 'won', 'value' => 2]],
			'closedLeadValueByStatus' => [['key' => 'won', 'value' => 4000]],
			'settledSalesTotal' => [],
			'confirmedSalesTotal' => [],
			'openLeadValue' => [['key' => 'open', 'value' => 10000]],
			'openLeadCount' => [['key' => 'open', 'value' => 4]],
			'openLeadWeights' => [],
		];
		foreach (array_keys($sections) as $key) {
			$template['sections'][] = ['key' => $key, 'type' => 'grouped'];
		}

		for ($render = 0; $render < 3; $render++) {
			$document = self::document(conversion: null, hours: null, contactMoments: 0);
			foreach ($sections as $key => $groups) {
				$document['sections'][] = ['key' => $key, 'groups' => $groups, 'table' => ['rows' => []]];
			}

			$documents[] = $document;
		}

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueInt')->willReturn(9000);

		$figures = $this->service(template: $template, documents: $documents)->commercial(period: 'month', leadFilter: []);

		$this->assertSame([4000.0, 10000.0, 4, 40, 5000.0, 2.0], [$figures['wonValue'], $figures['openPipelineValue'], $figures['openCount'], $figures['wonShareOfOpen'], $figures['targetRemaining'], $figures['pipelineCover']]);
		$this->assertSame(4000.0, $figures['previousPeriod']['wonValue']);
	}//end testCommercialAddsTheShareAndTheCover()

	/**
	 * Without a target there is no cover, and a target the won value reaches leaves nothing.
	 *
	 * @return void
	 */
	public function testCommercialWithoutTargetOrWithTheTargetReached(): void {
		$template = self::template();
		foreach (['closedLeadsByStatus', 'closedLeadValueByStatus', 'settledSalesTotal', 'confirmedSalesTotal', 'openLeadValue', 'openLeadCount', 'openLeadWeights'] as $key) {
			$template['sections'][] = ['key' => $key, 'type' => 'grouped'];
		}

		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		foreach (['closedLeadsByStatus' => [], 'closedLeadValueByStatus' => [['key' => 'won', 'value' => 500]], 'settledSalesTotal' => [], 'confirmedSalesTotal' => [], 'openLeadValue' => [], 'openLeadCount' => [], 'openLeadWeights' => []] as $key => $groups) {
			$document['sections'][] = ['key' => $key, 'groups' => $groups];
		}

		$none = $this->service(template: $template, documents: [$document, $document, $document])->commercial(period: 'week', leadFilter: []);
		$this->assertSame([null, null, null], [$none['wonShareOfOpen'], $none['targetRemaining'], $none['pipelineCover']]);

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueInt')->willReturn(400);
		$reached = $this->service(template: $template, documents: [$document, $document, $document])->commercial(period: 'week', leadFilter: []);
		$this->assertSame([0.0, null], [$reached['targetRemaining'], $reached['pipelineCover']]);
	}//end testCommercialWithoutTargetOrWithTheTargetReached()

	/**
	 * The top customers add the three client series, drop rows without a client and come largest first, named.
	 *
	 * @return void
	 */
	public function testTopCustomersAddTheClientSeriesAndNameThem(): void {
		$template = self::template();
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$values = ['settledSales' => [['key' => 'c1', 'value' => 100.004], ['key' => '', 'value' => 999]], 'confirmedSales' => [['key' => 'c1', 'value' => 20], ['key' => 'c2', 'value' => 5]], 'wonLeadValue' => [['key' => 'c3', 'value' => 1000]]];
		foreach ($values as $part => $groups) {
			$template['sections'][] = ['key' => $part . 'ByClient', 'type' => 'grouped'];
			$document['sections'][] = ['key' => $part . 'ByClient', 'groups' => $groups];
		}

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'top-customers', period: 'month');

		$this->assertSame(
			[['date' => 'c3', 'value' => 1000.0], ['date' => 'c1', 'value' => 120.0], ['date' => 'c2', 'value' => 5.0]],
			$trend['series']
		);
	}//end testTopCustomersAddTheClientSeriesAndNameThem()

	/**
	 * Revenue per product category adds the settled and confirmed lines, names each category,
	 * counts lines without one as "Other" and keeps the id of a category it cannot read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function testRevenueByProductCategoryAddsTheStatusesAndNamesTheCategories(): void {
		$template = self::template();
		$document = self::document(conversion: null, hours: null, contactMoments: 0);
		$values = [
			'settled' => [['key' => 'cat-food', 'value' => 100.004], ['key' => '', 'value' => 7]],
			'confirmed' => [['key' => 'cat-food', 'value' => 20], ['key' => 'cat-tools', 'value' => 300], ['key' => 'cat-gone', 'value' => 1]],
		];
		foreach ($values as $part => $groups) {
			$template['sections'][] = ['key' => $part . 'RevenueByCategory', 'type' => 'grouped'];
			$document['sections'][] = ['key' => $part . 'RevenueByCategory', 'groups' => $groups];
		}

		$food = $this->createMock(ObjectEntityInterface::class);
		$food->method('getObject')->willReturn(['name' => 'Food']);
		$tools = $this->createMock(ObjectEntityInterface::class);
		$tools->method('getObject')->willReturn(['name' => 'Tools']);
		$this->found = ['cat-food' => $food, 'cat-tools' => $tools];

		$trend = $this->service(template: $template, documents: [$document])->trend(metric: 'revenue-by-product-category', period: 'quarter');

		$this->assertSame('revenue-by-product-category', $trend['metric']);
		$this->assertSame(
			[['date' => 'Tools', 'value' => 300.0], ['date' => 'Food', 'value' => 120.0], ['date' => 'Other', 'value' => 7.0], ['date' => 'cat-gone', 'value' => 1.0]],
			$trend['series']
		);
	}//end testRevenueByProductCategoryAddsTheStatusesAndNamesTheCategories()

	/**
	 * An unknown period is refused before the engine is asked.
	 *
	 * @return void
	 */
	public function testUnknownPeriodIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		try {
			$this->service(template: self::template(), documents: [])->overview(period: 'decade');
		} finally {
			$this->assertSame([], $this->periods);
		}
	}//end testUnknownPeriodIsRefused()

	/**
	 * The export hands the engine the chosen window and returns the engine's file untouched.
	 *
	 * @return void
	 */
	public function testExportRendersTheTemplateForTheChosenWindow(): void {
		$file = $this->service(template: self::template(), documents: [['sections' => []]])->export(period: 'week', format: 'csv');

		$this->assertSame([['2026-12-24', '2026-12-30']], $this->periods);
		$this->assertSame(['csv'], $this->formats);
		$this->assertSame('application/json', $file['mime']);
		$this->assertSame('r.json', $file['filename']);
		$this->assertSame('{"sections":[]}', $file['bytes']);
	}//end testExportRendersTheTemplateForTheChosenWindow()

	/**
	 * An unknown format or period is refused before the engine is asked.
	 *
	 * @return void
	 */
	public function testExportRefusesAnUnknownFormatOrPeriod(): void {
		$service = $this->service(template: self::template(), documents: []);

		try {
			$service->export(period: 'month', format: 'xlsx');
			$this->fail('An unknown format must be refused.');
		} catch (InvalidArgumentException $error) {
			$this->assertSame('Invalid format', $error->getMessage());
		}

		$this->expectExceptionMessage('Invalid period');
		$service->export(period: 'decade', format: 'csv');
	}//end testExportRefusesAnUnknownFormatOrPeriod()

	/**
	 * Without the template installed the overview is refused, not guessed.
	 *
	 * @return void
	 */
	public function testMissingTemplateIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('customer-360 is not installed');

		$this->service(template: null, documents: [])->overview(period: 'month');
	}//end testMissingTemplateIsRefused()

	/**
	 * A template that lost a section is refused.
	 *
	 * @return void
	 */
	public function testTemplateWithoutASectionIsRefused(): void {
		$template = self::template();
		array_pop($template['sections']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('lacks the sections avgRequestResolutionTime');

		$this->service(template: $template, documents: [self::document(conversion: 1.0, hours: 1.0, contactMoments: 1)])->overview(period: 'month');
	}//end testTemplateWithoutASectionIsRefused()

	/**
	 * The service over a fake engine that answers the given json documents in turn, on 30 December 2026.
	 *
	 * @param array<string, mixed>|null       $template  The installed template, or none.
	 * @param array<int, array<string, mixed>> $documents The json documents the engine answers.
	 *
	 * @return Customer360ReportService
	 */
	private function service(?array $template, array $documents): Customer360ReportService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn($template === null ? [] : [$template]);
		$objects->method('find')->willReturnCallback(fn(int|string $id): ?ObjectEntityInterface => ($this->found[$id] ?? null));

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturnCallback(static fn(): DateTime => new DateTime('2026-12-30 00:00:00'));

		$periods = &$this->periods;
		$templates = &$this->templates;
		$formats = &$this->formats;
		$engine = new class($documents, $periods, $templates, $formats) extends ReportTemplateGenerator {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>>        $documents The answers.
			 * @param array<int, array{0: string, 1: string}> $periods   Collects the periods asked for.
			 * @param array<int, array<string, mixed>>        $templates Collects the templates rendered.
			 * @param array<int, string>                      $formats   Collects the formats asked for.
			 */
			public function __construct(
				private array $documents,
				private array &$periods,
				private array &$templates,
				private array &$formats,
			) {
			}

			/**
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->periods[] = [$period->from, $period->to];
				$this->templates[] = $template;
				$this->formats[] = $format;
				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => (string)json_encode(array_shift($this->documents))];
			}
		};

		$appConfig = ($this->appConfig ?? $this->createMock(IAppConfig::class));
		$figures = new Customer360CommercialFigures(objectService: $objects, generator: $engine, clock: $clock, appConfig: $appConfig);

		return new Customer360ReportService(objectService: $objects, generator: $engine, clock: $clock, commercialFigures: $figures);
	}//end service()

	/**
	 * The template's section keys, in the order the shipped template has them.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'slug' => 'customer-360',
			'sections' => [
				['key' => 'leadConversionRate', 'type' => 'metric'],
				['key' => 'contactMomentVolume', 'type' => 'total'],
				['key' => 'avgRequestResolutionTime', 'type' => 'metric'],
			],
		];
	}//end template()

	/**
	 * A json render of the template, in its section order.
	 *
	 * @param float|null $conversion     The lead conversion rate.
	 * @param float|null $hours          The mean resolution hours.
	 * @param integer    $contactMoments The contact-moment count.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(?float $conversion, ?float $hours, int $contactMoments): array {
		return [
			'sections' => [
				['key' => 'leadConversionRate', 'type' => 'metric', 'groups' => [], 'metric' => ['value' => $conversion, 'decimals' => 1]],
				['key' => 'contactMomentVolume', 'type' => 'total', 'groups' => [['key' => 'Contact moments', 'value' => $contactMoments]]],
				['key' => 'avgRequestResolutionTime', 'type' => 'metric', 'groups' => [], 'metric' => ['value' => $hours, 'decimals' => 2]],
			],
		];
	}//end document()
}//end class
