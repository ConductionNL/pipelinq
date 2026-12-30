<?php

/**
 * Parity test for the customer 360 analytics on OpenRegister's report engine.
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

use OCA\Pipelinq\Service\AnalyticsService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Evaluates the shipped customer-360 template's sections over a fixture, the way
 * the engine does (objects whose dateField falls in the period and that the section's
 * filters keep; a metric's expression over their counts, rounded to its decimals), and compares each figure
 * with the one the old AnalyticsService computes for the same fixture and window.
 */
class Customer360TemplateGoldenTest extends TestCase {
	/**
	 * The window both sides read: 1 to 31 December 2026.
	 *
	 * @var array{from: int, to: int}
	 */
	private const WINDOW = ['from' => 1796083200, 'to' => 1798761600];

	/**
	 * Leads in and around the window; every one carries createdAt.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const LEADS = [
		['status' => 'won', 'createdAt' => '2026-12-02T10:00:00+00:00'],
		['status' => 'won', 'createdAt' => '2026-12-10T10:00:00+00:00'],
		['status' => 'lost', 'createdAt' => '2026-12-11T10:00:00+00:00'],
		['status' => 'open', 'createdAt' => '2026-12-20T10:00:00+00:00'],
		['status' => 'open', 'createdAt' => '2026-12-21T10:00:00+00:00'],
		['status' => 'open', 'createdAt' => '2026-12-30T23:59:59+00:00'],
		['status' => 'won', 'createdAt' => '2026-11-30T23:59:59+00:00'],
		['status' => 'won', 'createdAt' => '2027-01-01T00:00:00+00:00'],
	];

	/**
	 * Tickets of every type in and around the window; the contact moments are type interaction.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const TICKETS = [
		['ticketType' => 'interaction', 'occurredAt' => '2026-12-01T00:00:00+00:00'],
		['ticketType' => 'interaction', 'occurredAt' => '2026-12-14T09:30:00+00:00'],
		['ticketType' => 'interaction', 'occurredAt' => '2026-12-31T23:59:59+00:00'],
		['ticketType' => 'interaction', 'occurredAt' => '2027-01-01T00:00:00+00:00'],
		['ticketType' => 'interaction', 'occurredAt' => '2026-11-30T12:00:00+00:00'],
		['ticketType' => 'request', 'occurredAt' => '2026-12-05T00:00:00+00:00'],
		['ticketType' => 'complaint', 'occurredAt' => '2026-12-06T00:00:00+00:00'],
	];

	/**
	 * Requests resolved in and around the window, one still open and one without occurredAt.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const REQUESTS = [
		['ticketType' => 'request', 'occurredAt' => '2026-12-01T08:00:00+00:00', 'resolvedAt' => '2026-12-01T10:00:00+00:00'],
		['ticketType' => 'request', 'occurredAt' => '2026-11-30T20:00:00+00:00', 'resolvedAt' => '2026-12-01T00:30:00+00:00'],
		['ticketType' => 'request', 'occurredAt' => '2026-12-10T09:00:00+00:00', 'resolvedAt' => '2026-12-11T09:20:00+00:00'],
		['ticketType' => 'request', 'occurredAt' => '2026-12-20T09:00:00+00:00'],
		['ticketType' => 'request', 'resolvedAt' => '2026-12-21T09:00:00+00:00'],
		['ticketType' => 'request', 'occurredAt' => '2026-12-31T09:00:00+00:00', 'resolvedAt' => '2027-01-02T09:00:00+00:00'],
		['ticketType' => 'complaint', 'occurredAt' => '2026-12-05T09:00:00+00:00', 'resolvedAt' => '2026-12-05T19:00:00+00:00'],
	];

	/**
	 * The lead conversion rate from the template equals the old figure.
	 *
	 * @return void
	 */
	public function testLeadConversionRateEqualsTheOldFigure(): void {
		$section = self::section(key: 'leadConversionRate');

		$this->assertSame(33.3, self::render(section: $section, rows: self::LEADS));
		$this->assertSame(self::oldLeadConversionRate(leads: self::LEADS), self::render(section: $section, rows: self::LEADS));
	}//end testLeadConversionRateEqualsTheOldFigure()

	/**
	 * Every lead won gives 100, as the old code did.
	 *
	 * @return void
	 */
	public function testAllWonGivesAHundred(): void {
		$leads = [['status' => 'won', 'createdAt' => '2026-12-05T00:00:00+00:00']];

		$this->assertSame(100.0, self::render(section: self::section(key: 'leadConversionRate'), rows: $leads));
		$this->assertSame(self::oldLeadConversionRate(leads: $leads), self::render(section: self::section(key: 'leadConversionRate'), rows: $leads));
	}//end testAllWonGivesAHundred()

	/**
	 * The deliberate difference the proposal names: a lead without createdAt is
	 * dated by `created` in the old code and left out by the engine, which reads one date field.
	 *
	 * @return void
	 */
	public function testALeadWithoutCreatedAtIsTheNamedDifference(): void {
		$leads = array_merge(self::LEADS, [['status' => 'won', 'created' => '2026-12-15T00:00:00+00:00']]);

		$this->assertSame(42.9, self::oldLeadConversionRate(leads: $leads));
		$this->assertSame(33.3, self::render(section: self::section(key: 'leadConversionRate'), rows: $leads));
	}//end testALeadWithoutCreatedAtIsTheNamedDifference()

	/**
	 * The contact-moment count from the template equals the old figure: the
	 * interaction tickets that occurred in the window, other types left out.
	 *
	 * @return void
	 */
	public function testContactMomentVolumeEqualsTheOldFigure(): void {
		$section = self::section(key: 'contactMomentVolume');
		$contactMoments = array_values(array_filter(self::TICKETS, static fn(array $ticket): bool => $ticket['ticketType'] === 'interaction'));

		$this->assertSame(3, self::renderTotal(section: $section, rows: self::TICKETS));
		$this->assertSame(self::oldContactMomentVolume(contactMoments: $contactMoments), self::renderTotal(section: $section, rows: self::TICKETS));
	}//end testContactMomentVolumeEqualsTheOldFigure()

	/**
	 * No contact moment in the window counts 0, as before, not null.
	 *
	 * @return void
	 */
	public function testNoContactMomentCountsZero(): void {
		$this->assertSame(0, self::renderTotal(section: self::section(key: 'contactMomentVolume'), rows: []));
		$this->assertSame(0, self::oldContactMomentVolume(contactMoments: []));
	}//end testNoContactMomentCountsZero()

	/**
	 * The contact-moment section reads pipelinq's ticket schema, by occurredAt.
	 *
	 * @return void
	 */
	public function testContactMomentSectionReadsTheTickets(): void {
		$section = self::section(key: 'contactMomentVolume');

		$this->assertSame(['pipelinq', 'ticket', 'occurredAt', 'total'], [$section['register'], $section['schema'], $section['dateField'], $section['type']]);
		$this->assertSame(['ticketType' => 'interaction'], $section['filters']);
	}//end testContactMomentSectionReadsTheTickets()

	/**
	 * The mean resolution time from the template equals the old figure: the
	 * requests resolved in the window, from occurredAt to resolvedAt, in hours.
	 *
	 * @return void
	 */
	public function testResolutionTimeEqualsTheOldFigure(): void {
		$section = self::section(key: 'avgRequestResolutionTime');
		$requests = array_values(array_filter(self::REQUESTS, static fn(array $ticket): bool => $ticket['ticketType'] === 'request'));

		$this->assertSame(10.28, self::render(section: $section, rows: self::REQUESTS));
		$this->assertSame(self::oldResolutionHours(requests: $requests), self::render(section: $section, rows: self::REQUESTS));
	}//end testResolutionTimeEqualsTheOldFigure()

	/**
	 * No request resolved in the window gives null, as before.
	 *
	 * @return void
	 */
	public function testNoResolvedRequestGivesNull(): void {
		$open = [['ticketType' => 'request', 'occurredAt' => '2026-12-20T09:00:00+00:00']];

		$this->assertNull(self::render(section: self::section(key: 'avgRequestResolutionTime'), rows: $open));
		$this->assertNull(self::oldResolutionHours(requests: $open));
	}//end testNoResolvedRequestGivesNull()

	/**
	 * The daily leads and pipeline-value series equal the old day buckets: the old
	 * buckets of one day counted from the window's start at midnight are calendar days.
	 *
	 * @return void
	 */
	public function testDailyTrendsEqualTheOldBuckets(): void {
		$leads = [
			['createdAt' => '2026-12-02T08:00:00+00:00', 'value' => 100.0],
			['createdAt' => '2026-12-02T17:30:00+00:00', 'value' => 50.255],
			['createdAt' => '2026-12-09T09:00:00+00:00'],
			['createdAt' => '2026-12-31T23:00:00+00:00', 'value' => 10.0],
			['createdAt' => '2026-11-30T23:00:00+00:00', 'value' => 999.0],
		];

		$this->assertSame(['2026-12-02' => 2, '2026-12-09' => 1, '2026-12-31' => 1], self::renderSeries(section: self::section(key: 'leadsPerDay'), rows: $leads));
		$this->assertSame(self::oldDayBuckets(leads: $leads, metric: 'leads'), self::renderSeries(section: self::section(key: 'leadsPerDay'), rows: $leads));
		$this->assertSame(['2026-12-02' => 150.26, '2026-12-09' => 0.0, '2026-12-31' => 10.0], self::renderSeries(section: self::section(key: 'pipelineValuePerDay'), rows: $leads));
		$this->assertSame(self::oldDayBuckets(leads: $leads, metric: 'pipeline-value'), self::renderSeries(section: self::section(key: 'pipelineValuePerDay'), rows: $leads));
	}//end testDailyTrendsEqualTheOldBuckets()

	/**
	 * Each trend has a series per day, week and month, the buckets the old periods used.
	 *
	 * @return void
	 */
	public function testTrendsHaveADayWeekAndMonthSeries(): void {
		foreach (['Day' => 'day', 'Week' => 'week', 'Month' => 'month'] as $suffix => $interval) {
			$leads = self::section(key: 'leadsPer' . $suffix);
			$value = self::section(key: 'pipelineValuePer' . $suffix);

			$this->assertSame(['series', $interval, 'count'], [$leads['type'], $leads['interval'], $leads['metric']]);
			$this->assertSame(['series', $interval, 'sum', 'value'], [$value['type'], $value['interval'], $value['metric'], $value['field']]);
		}
	}//end testTrendsHaveADayWeekAndMonthSeries()

	/**
	 * Requests per category count the request tickets that occurred in the window,
	 * per category, as the old series did.
	 *
	 * @return void
	 */
	public function testRequestsByCategoryEqualTheOldCounts(): void {
		$section = self::section(key: 'requestsByCategory');
		$tickets = [
			['ticketType' => 'request', 'category' => 'waste', 'occurredAt' => '2026-12-03T10:00:00+00:00'],
			['ticketType' => 'request', 'category' => 'waste', 'occurredAt' => '2026-12-04T10:00:00+00:00'],
			['ticketType' => 'request', 'category' => 'parking', 'occurredAt' => '2026-12-05T10:00:00+00:00'],
			['ticketType' => 'request', 'category' => 'parking', 'occurredAt' => '2026-11-05T10:00:00+00:00'],
			['ticketType' => 'complaint', 'category' => 'parking', 'occurredAt' => '2026-12-06T10:00:00+00:00'],
		];
		$requests = array_values(array_filter($tickets, static fn(array $ticket): bool => $ticket['ticketType'] === 'request'));

		$this->assertSame(['grouped', 'category', 'count', 'ticket', 'occurredAt'], [$section['type'], $section['groupBy'], $section['metric'], $section['schema'], $section['dateField']]);
		$this->assertSame(['ticketType' => 'request'], $section['filters']);
		$this->assertSame(['waste' => 2, 'parking' => 1], self::renderGrouped(section: $section, rows: $tickets));
		$this->assertSame(self::oldCategoryCounts(requests: $requests), self::renderGrouped(section: $section, rows: $tickets));
	}//end testRequestsByCategoryEqualTheOldCounts()

	/**
	 * The funnel sections show every status the old funnels counted, 0 included,
	 * over the leads and over the request tickets.
	 *
	 * @return void
	 */
	public function testFunnelSectionsShowTheOldStatuses(): void {
		$leads = self::section(key: 'leadFunnel');
		$requests = self::section(key: 'requestFunnel');

		$this->assertSame(['grouped', 'status', 'count', ['open', 'won', 'lost']], [$leads['type'], $leads['groupBy'], $leads['metric'], $leads['rows']]);
		$this->assertArrayNotHasKey('schema', $leads);
		$this->assertSame(['grouped', 'status', 'ticket', ['new', 'in_progress', 'completed', 'rejected']], [$requests['type'], $requests['groupBy'], $requests['schema'], $requests['rows']]);
		$this->assertSame(['ticketType' => 'request'], $requests['filters']);
	}//end testFunnelSectionsShowTheOldStatuses()

	/**
	 * The stage sections sum the value and take the lowest stage order of the open leads, per stage.
	 *
	 * @return void
	 */
	public function testStageSectionsReadTheOpenLeads(): void {
		$value = self::section(key: 'openValueByStage');
		$order = self::section(key: 'openStageOrder');

		$this->assertSame(['grouped', 'stage', 'sum', 'value', ['status' => 'open']], [$value['type'], $value['groupBy'], $value['metric'], $value['field'], $value['filters']]);
		$this->assertSame(['grouped', 'stage', 'min', 'stageOrder', ['status' => 'open']], [$order['type'], $order['groupBy'], $order['metric'], $order['field'], $order['filters']]);
	}//end testStageSectionsReadTheOpenLeads()

	/**
	 * Each revenue part reads its own status and date: settled sales by settledAt,
	 * confirmed sales by confirmedAt, won leads by stageEnteredAt, per day, week and month.
	 *
	 * @return void
	 */
	public function testRevenuePartsReadTheirOwnDates(): void {
		$parts = ['settledSales' => ['posTransaction', 'settled', 'settledAt', 'total'], 'confirmedSales' => ['posTransaction', 'confirmed', 'confirmedAt', 'total'], 'wonLeadValue' => ['lead', 'won', 'stageEnteredAt', 'value']];
		foreach ($parts as $part => [$schema, $status, $dateField, $field]) {
			foreach (['Day' => 'day', 'Week' => 'week', 'Month' => 'month'] as $suffix => $interval) {
				$section = self::section(key: $part . 'Per' . $suffix);
				$this->assertSame(['series', $interval, 'sum', $field, $schema, $dateField, ['status' => $status]], [$section['type'], $section['interval'], $section['metric'], $section['field'], $section['schema'], $section['dateField'], $section['filters']]);
			}
		}
	}//end testRevenuePartsReadTheirOwnDates()

	/**
	 * The realised commercial sections give the old won and lost counts, won value and POS revenue,
	 * each part dated by its own field.
	 *
	 * @return void
	 */
	public function testRealisedCommercialSectionsEqualTheOldFigures(): void {
		$leads = [
			['status' => 'won', 'value' => 1000, 'stageEnteredAt' => '2026-12-03T10:00:00+00:00'],
			['status' => 'won', 'value' => 500.25, 'stageEnteredAt' => '2026-12-10T10:00:00+00:00'],
			['status' => 'lost', 'value' => 700, 'stageEnteredAt' => '2026-12-11T10:00:00+00:00'],
			['status' => 'won', 'value' => 900, 'stageEnteredAt' => '2026-11-11T10:00:00+00:00'],
			['status' => 'open', 'value' => 300, 'stageEnteredAt' => '2026-12-12T10:00:00+00:00'],
		];
		$pos = [
			['status' => 'settled', 'total' => 250.5, 'settledAt' => '2026-12-04T10:00:00+00:00'],
			['status' => 'confirmed', 'total' => 49.5, 'confirmedAt' => '2026-12-05T10:00:00+00:00'],
			['status' => 'voided', 'total' => 9999, 'settledAt' => '2026-12-05T10:00:00+00:00'],
			['status' => 'settled', 'total' => 80, 'settledAt' => '2026-11-04T10:00:00+00:00'],
		];

		$expected = ['closedLeadsByStatus' => ['lead', 'count', null, ['won', 'lost']], 'closedLeadValueByStatus' => ['lead', 'sum', 'value', ['won']]];
		foreach ($expected as $key => [$schema, $metric, $field, $rows]) {
			$section = self::section(key: $key);
			$this->assertSame(['grouped', 'status', $metric, $field, $schema, 'stageEnteredAt', $rows], [$section['type'], $section['groupBy'], $section['metric'], ($section['field'] ?? null), $section['schema'], $section['dateField'], $section['rows']]);
		}

		foreach (['settledSalesTotal' => ['settled', 'settledAt'], 'confirmedSalesTotal' => ['confirmed', 'confirmedAt']] as $key => [$status, $dateField]) {
			$section = self::section(key: $key);
			$this->assertSame(['grouped', 'status', 'sum', 'total', 'posTransaction', $dateField, ['status' => $status]], [$section['type'], $section['groupBy'], $section['metric'], $section['field'], $section['schema'], $section['dateField'], $section['filters']]);
		}

		$counts = self::sumGrouped(section: self::section(key: 'closedLeadsByStatus'), rows: $leads);
		$wonValue = self::sumGrouped(section: self::section(key: 'closedLeadValueByStatus'), rows: $leads);
		$sales = array_sum(self::sumGrouped(section: self::section(key: 'settledSalesTotal'), rows: $pos))
			+ array_sum(self::sumGrouped(section: self::section(key: 'confirmedSalesTotal'), rows: $pos));

		$old = self::oldRealised(leads: $leads, pos: $pos);
		$this->assertSame($old['wonCount'], (int)$counts['won']);
		$this->assertSame($old['lostCount'], (int)$counts['lost']);
		$this->assertSame($old['wonValue'], round($wonValue['won'], 2));
		$this->assertSame($old['revenue'], round($sales + round($wonValue['won'], 2), 2));
		$this->assertSame(['wonCount' => 2, 'lostCount' => 1, 'wonValue' => 1500.25, 'revenue' => 1800.25], $old);
	}//end testRealisedCommercialSectionsEqualTheOldFigures()

	/**
	 * The open pipeline sections give the old open value and count, over the open leads only.
	 *
	 * @return void
	 */
	public function testOpenPipelineSectionsEqualTheOldFigures(): void {
		$leads = [
			['status' => 'open', 'value' => 6000, 'createdAt' => '2026-12-03T10:00:00+00:00'],
			['status' => 'open', 'value' => 4000.5, 'createdAt' => '2026-12-04T10:00:00+00:00'],
			['status' => 'won', 'value' => 900, 'createdAt' => '2026-12-05T10:00:00+00:00'],
			['status' => 'lost', 'value' => 700, 'createdAt' => '2026-12-06T10:00:00+00:00'],
		];
		foreach (['openLeadValue' => 'sum', 'openLeadCount' => 'count'] as $key => $metric) {
			$section = self::section(key: $key);
			$this->assertSame(['grouped', 'status', $metric, 'lead', ['status' => 'open']], [$section['type'], $section['groupBy'], $section['metric'], $section['schema'], $section['filters']]);
			$this->assertArrayNotHasKey('dateField', $section);
		}

		$weights = self::section(key: 'openLeadWeights');
		$this->assertSame(['rows', 'lead', ['status' => 'open'], ['value', 'qualificationScore', 'pipeline', 'stage'], 50000], [$weights['type'], $weights['schema'], $weights['filters'], $weights['columns'], $weights['limit']]);

		$open = array_filter($leads, static fn(array $lead): bool => $lead['status'] === 'open');
		$this->assertSame(round(array_sum(array_column($open, 'value')), 2), round(array_sum(self::sumGrouped(section: self::section(key: 'openLeadValue'), rows: $leads)), 2));
		$this->assertSame(count($open), (int)array_sum(self::sumGrouped(section: self::section(key: 'openLeadCount'), rows: $leads)));
	}//end testOpenPipelineSectionsEqualTheOldFigures()

	/**
	 * A grouped section over rows in the window: count, or sum of its field, per value of groupBy, limited to its filters and rows.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The objects.
	 *
	 * @return array<string, float>
	 */
	private static function sumGrouped(array $section, array $rows): array {
		$filters = (array)($section['filters'] ?? []);
		$values = [];
		foreach ($rows as $row) {
			$time = strtotime((string)($row[($section['dateField'] ?? 'createdAt')] ?? ''));
			if ($time === false || $time < self::WINDOW['from'] || $time >= self::WINDOW['to'] || array_intersect_assoc($filters, $row) !== $filters) {
				continue;
			}

			$key = (string)($row[$section['groupBy']] ?? '');
			if (isset($section['rows']) === true && in_array($key, $section['rows'], true) === false) {
				continue;
			}

			$add = 1.0;
			if ($section['metric'] === 'sum') {
				$add = (float)($row[$section['field']] ?? 0);
			}

			$values[$key] = (($values[$key] ?? 0.0) + $add);
		}

		return $values;
	}//end sumGrouped()

	/**
	 * The realised figures the old AnalyticsService gives for the same objects and window.
	 *
	 * @param array<int, array<string, mixed>> $leads The leads.
	 * @param array<int, array<string, mixed>> $pos   The POS transactions.
	 *
	 * @return array{wonCount: int, lostCount: int, wonValue: float, revenue: float}
	 */
	private static function oldRealised(array $leads, array $pos): array {
		$won = 0;
		$lost = 0;
		$wonValue = 0.0;
		foreach ($leads as $lead) {
			$time = strtotime((string)($lead['stageEnteredAt'] ?? ''));
			if (in_array($lead['status'], ['won', 'lost'], true) === false || $time < self::WINDOW['from'] || $time >= self::WINDOW['to']) {
				continue;
			}

			if ($lead['status'] === 'won') {
				$won++;
				$wonValue += (float)$lead['value'];
				continue;
			}

			$lost++;
		}

		$sales = 0.0;
		foreach ($pos as $txn) {
			$time = strtotime((string)($txn['settledAt'] ?? $txn['confirmedAt'] ?? ''));
			if (in_array($txn['status'], ['settled', 'confirmed'], true) === true && $time >= self::WINDOW['from'] && $time < self::WINDOW['to']) {
				$sales += (float)$txn['total'];
			}
		}

		$wonValue = round($wonValue, 2);
		return ['wonCount' => $won, 'lostCount' => $lost, 'wonValue' => $wonValue, 'revenue' => round(($sales + $wonValue), 2)];
	}//end oldRealised()

	/**
	 * The template reads the lead schema of pipelinq's register by createdAt.
	 *
	 * @return void
	 */
	public function testTemplateReadsTheLeads(): void {
		$template = self::shippedTemplate();

		$this->assertSame(['register' => 'pipelinq', 'schema' => 'lead'], $template['dataSource']);
		$this->assertSame('createdAt', $template['dateField']);
		$this->assertSame('metric', self::section(key: 'leadConversionRate')['type']);
	}//end testTemplateReadsTheLeads()

	/**
	 * The template as pipelinq ships it in its register configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/pipelinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($register['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? null) === 'report-templates' && ($object['slug'] ?? null) === 'customer-360') {
				return $object;
			}
		}

		self::fail('pipelinq_register.json ships no customer-360 template');
	}//end shippedTemplate()

	/**
	 * One section of the shipped template.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		foreach (self::shippedTemplate()['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('customer-360 has no section ' . $key);
	}//end section()

	/**
	 * A metric section as the engine renders it: the rows whose date field falls in
	 * the window, the expression over their counts, rounded to the section's decimals.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The objects.
	 *
	 * @return float|null Null when no object falls in the window.
	 */
	private static function render(array $section, array $rows): ?float {
		$dateField = (string)($section['dateField'] ?? self::shippedTemplate()['dateField']);
		$filters = (array)($section['filters'] ?? []);
		$inWindow = array_values(
			array_filter(
				$rows,
				static function (array $row) use ($dateField, $filters): bool {
					$time = isset($row[$dateField]) === true ? strtotime((string)$row[$dateField]) : false;
					$inPeriod = $time !== false && $time >= self::WINDOW['from'] && $time < self::WINDOW['to'];
					return $inPeriod === true && array_intersect_assoc($filters, $row) === $filters;
				}
			)
		);
		if ($inWindow === []) {
			return null;
		}

		if (preg_match("/^DATEDIFF\\((\\w+), (\\w+), 'hours'\\)$/", (string)$section['expression'], $diff) === 1) {
			return self::meanHours(rows: $inWindow, later: $diff[1], earlier: $diff[2], decimals: (int)($section['decimals'] ?? 1));
		}

		$expression = preg_replace_callback(
			"/COUNT\\((\\*|(\\w+)(!?=)'([^']*)')\\)/",
			static function (array $match) use ($inWindow): string {
				if ($match[1] === '*') {
					return (string)count($inWindow);
				}

				$hits = array_filter(
					$inWindow,
					static fn(array $row): bool => (((string)($row[$match[2]] ?? '')) === $match[4]) === ($match[3] === '=')
				);
				return (string)count($hits);
			},
			(string)$section['expression']
		);

		return round(self::arithmetic(expression: (string)$expression), (int)($section['decimals'] ?? 1));
	}//end render()

	/**
	 * A total count section as the engine renders it: the objects its filters keep
	 * whose date field falls in the window.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The objects.
	 *
	 * @return integer
	 */
	private static function renderTotal(array $section, array $rows): int {
		$kept = 0;
		foreach ($rows as $row) {
			$time = isset($row[$section['dateField']]) === true ? strtotime((string)$row[$section['dateField']]) : false;
			if ($time === false || $time < self::WINDOW['from'] || $time >= self::WINDOW['to']) {
				continue;
			}

			if (array_intersect_assoc($section['filters'], $row) === $section['filters']) {
				$kept++;
			}
		}

		return $kept;
	}//end renderTotal()

	/**
	 * DATEDIFF in hours as the engine averages it: objects missing either date left out.
	 *
	 * @param array<int, array<string, mixed>> $rows     The objects in the period.
	 * @param string                           $later    The later date property.
	 * @param string                           $earlier  The earlier date property.
	 * @param integer                          $decimals The decimals to round to.
	 *
	 * @return float|null Null when no object has both dates.
	 */
	private static function meanHours(array $rows, string $later, string $earlier, int $decimals): ?float {
		$hours = [];
		foreach ($rows as $row) {
			if (isset($row[$later], $row[$earlier]) === false) {
				continue;
			}

			$hours[] = (strtotime((string)$row[$later]) - strtotime((string)$row[$earlier])) / 3600;
		}

		if ($hours === []) {
			return null;
		}

		return round(array_sum($hours) / count($hours), $decimals);
	}//end meanHours()

	/**
	 * A day series as the engine renders it: per calendar day of the date field in
	 * the window, the count or the sum of the field, sums rounded to cents.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The objects.
	 *
	 * @return array<string, int|float>
	 */
	private static function renderSeries(array $section, array $rows): array {
		$dateField = (string)($section['dateField'] ?? self::shippedTemplate()['dateField']);
		$buckets = [];
		foreach ($rows as $row) {
			$time = strtotime((string)($row[$dateField] ?? ''));
			if ($time === false || $time < self::WINDOW['from'] || $time >= self::WINDOW['to']) {
				continue;
			}

			$day = gmdate('Y-m-d', $time);
			if ($section['metric'] === 'count') {
				$buckets[$day] = (($buckets[$day] ?? 0) + 1);
				continue;
			}

			$buckets[$day] = (($buckets[$day] ?? 0.0) + (float)($row[$section['field']] ?? 0));
		}

		ksort($buckets);
		if ($section['metric'] === 'count') {
			return $buckets;
		}

		return array_map(static fn(float $sum): float => round($sum, 2), $buckets);
	}//end renderSeries()

	/**
	 * A grouped count section as the engine renders it: per value of groupBy, the
	 * objects its filters keep whose date field falls in the window, largest first.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The objects.
	 *
	 * @return array<string, int>
	 */
	private static function renderGrouped(array $section, array $rows): array {
		$counts = [];
		foreach ($rows as $row) {
			$time = strtotime((string)($row[$section['dateField']] ?? ''));
			if ($time === false || $time < self::WINDOW['from'] || $time >= self::WINDOW['to'] || array_intersect_assoc($section['filters'], $row) !== $section['filters']) {
				continue;
			}

			$key = (string)($row[$section['groupBy']] ?? '');
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		arsort($counts);
		return $counts;
	}//end renderGrouped()

	/**
	 * Left-to-right * and / over numbers, which is all the lead section's expression holds after the counts are filled in.
	 *
	 * @param string $expression Numbers joined by * and /.
	 *
	 * @return float
	 */
	private static function arithmetic(string $expression): float {
		$tokens = preg_split('/\s+/', trim($expression));
		$value = (float)array_shift($tokens);
		while ($tokens !== []) {
			$operator = array_shift($tokens);
			$operand = (float)array_shift($tokens);
			$value = ($operator === '*') ? ($value * $operand) : ($value / $operand);
		}

		return $value;
	}//end arithmetic()

	/**
	 * The figure the old AnalyticsService gives for the same leads and window.
	 *
	 * @param array<int, array<string, mixed>> $leads The leads.
	 *
	 * @return float|null
	 */
	private static function oldLeadConversionRate(array $leads): ?float {
		$service = (new ReflectionClass(AnalyticsService::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(AnalyticsService::class, 'leadConversionRate');

		return $method->invoke($service, $leads, self::WINDOW);
	}//end oldLeadConversionRate()

	/**
	 * The figure the old AnalyticsService gives for the same contact moments and window.
	 *
	 * @param array<int, array<string, mixed>> $contactMoments The contact-moment tickets.
	 *
	 * @return integer
	 */
	private static function oldContactMomentVolume(array $contactMoments): int {
		$service = (new ReflectionClass(AnalyticsService::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(AnalyticsService::class, 'contactMomentVolume');

		return $method->invoke($service, $contactMoments, self::WINDOW);
	}//end oldContactMomentVolume()

	/**
	 * The per-category counts the old trend code gives for the requests in the window.
	 *
	 * @param array<int, array<string, mixed>> $requests The request tickets.
	 *
	 * @return array<string, int>
	 */
	private static function oldCategoryCounts(array $requests): array {
		$counts = [];
		foreach ($requests as $request) {
			$time = strtotime((string)$request['occurredAt']);
			if ($time >= self::WINDOW['from'] && $time <= (self::WINDOW['to'] - 1) && (string)($request['category'] ?? '') !== '') {
				$counts[$request['category']] = (($counts[$request['category']] ?? 0) + 1);
			}
		}

		$series = (new \ReflectionMethod(AnalyticsService::class, 'countSeries'))->invoke(null, $counts);
		return array_column($series, 'value', 'date');
	}//end oldCategoryCounts()

	/**
	 * The day buckets the old trend code gives for the window, as date => value.
	 *
	 * @param array<int, array<string, mixed>> $leads  The leads.
	 * @param string                           $metric leads or pipeline-value.
	 *
	 * @return array<string, int|float>
	 */
	private static function oldDayBuckets(array $leads, string $metric): array {
		$service = (new ReflectionClass(AnalyticsService::class))->newInstanceWithoutConstructor();
		$buckets = (new \ReflectionMethod(AnalyticsService::class, 'leadBuckets'))->invoke(
			$service,
			$leads,
			['metric' => $metric, 'window' => [self::WINDOW['from'], (self::WINDOW['to'] - 1), 86400]]
		);
		$series = (new \ReflectionMethod(AnalyticsService::class, 'bucketSeries'))->invoke(null, $buckets, $metric);

		return array_column($series, 'value', 'date');
	}//end oldDayBuckets()

	/**
	 * The figure the old AnalyticsService gives for the same requests and window.
	 *
	 * @param array<int, array<string, mixed>> $requests The request tickets.
	 *
	 * @return float|null
	 */
	private static function oldResolutionHours(array $requests): ?float {
		$service = (new ReflectionClass(AnalyticsService::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(AnalyticsService::class, 'avgResolutionHours');

		return $method->invoke($service, $requests, self::WINDOW);
	}//end oldResolutionHours()
}//end class
