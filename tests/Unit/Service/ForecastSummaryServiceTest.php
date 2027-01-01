<?php

/**
 * Unit tests for ForecastSummaryService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\Contracts\ForecastExportServiceInterface;
use OCA\Pipelinq\Service\FiscalPeriodService;
use OCA\Pipelinq\Service\ForecastSnapshotQuery;
use OCA\Pipelinq\Service\ForecastSummaryService;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ForecastSummaryService.
 *
 * @spec exclude forecast has no owning requirement, see ForecastController
 */
class ForecastSummaryServiceTest extends TestCase {
	/**
	 * The snapshot export double.
	 *
	 * @var ForecastExportServiceInterface&Stub
	 */
	private ForecastExportServiceInterface $export;

	/**
	 * The service under test.
	 *
	 * @var ForecastSummaryService
	 */
	private ForecastSummaryService $service;

	/**
	 * Build the service over an export double and the real fiscal periods.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->export = $this->createStub(ForecastExportServiceInterface::class);
		$this->service = new ForecastSummaryService(export: $this->export, periods: new FiscalPeriodService());
	}//end setUp()

	/**
	 * The request values of a query for a level, with an optional period.
	 *
	 * @param string $periodId The period id, or '' for none.
	 *
	 * @return array{periodId: string, level: string, ownerId: ?string, format: string, limit: int, offset: int}
	 */
	private static function values(string $periodId): array {
		return ['periodId' => $periodId, 'level' => 'rep', 'ownerId' => null, 'format' => 'json', 'limit' => 50, 'offset' => 0];
	}//end values()

	/**
	 * One presented snapshot row.
	 *
	 * @param string $owner  The owner id.
	 * @param string $asOf   The snapshot day.
	 * @param float  $amount The amount used for every figure except quota.
	 * @param float  $quota  The quota.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(string $owner, string $asOf, float $amount, float $quota): array {
		return ['owner_id' => $owner, 'as_of_date' => $asOf, 'commit' => $amount, 'best_case' => $amount, 'closed_won' => $amount, 'quota' => $quota];
	}//end row()

	/**
	 * A period left out becomes the current fiscal period, a given one stays.
	 *
	 * @return void
	 */
	public function testQueryForDefaultsToTheCurrentPeriod(): void {
		$current = (new FiscalPeriodService())->currentPeriodId(new DateTimeImmutable());

		$this->assertSame($current, $this->service->queryFor(values: self::values(periodId: ''))->periodId());
		$this->assertSame('Q1-2026', $this->service->queryFor(values: self::values(periodId: 'Q1-2026'))->periodId());
	}//end testQueryForDefaultsToTheCurrentPeriod()

	/**
	 * Only each owner's newest snapshot is summed, and the projection and gap follow from it.
	 *
	 * @return void
	 */
	public function testSummariseSumsTheNewestSnapshotPerOwner(): void {
		$this->export->method('exportSnapshots')->willReturn(
			[
				'snapshots' => [
					self::row(owner: 'alice', asOf: '2026-04-06', amount: 999.0, quota: 1000.0),
					self::row(owner: 'alice', asOf: '2026-04-13', amount: 100.0, quota: 1000.0),
					self::row(owner: 'bob', asOf: '2026-04-13', amount: 200.0, quota: 2000.0),
				],
				'total' => 3,
				'limit' => 200,
				'offset' => 0,
			]
		);

		$summary = $this->service->summarise(query: new ForecastSnapshotQuery(values: self::values(periodId: 'Q2-2026')));

		$this->assertSame(2, $summary['owners']);
		$this->assertEqualsWithDelta(3000.0, $summary['quota'], 0.001);
		$this->assertEqualsWithDelta(300.0, $summary['closedWon'], 0.001);
		$this->assertEqualsWithDelta(300.0, $summary['commit'], 0.001);
		$this->assertEqualsWithDelta(300.0, $summary['bestCase'], 0.001);
		$this->assertEqualsWithDelta(750.0, $summary['projected'], 0.001);
		$this->assertEqualsWithDelta(2250.0, $summary['gap'], 0.001);
		$this->assertSame('Q2-2026', $summary['periodId']);
	}//end testSummariseSumsTheNewestSnapshotPerOwner()

	/**
	 * A gap never goes below zero when the projection passes the quota.
	 *
	 * @return void
	 */
	public function testSummariseGapIsNeverNegative(): void {
		$this->export->method('exportSnapshots')->willReturn(
			['snapshots' => [self::row(owner: 'alice', asOf: '2026-04-13', amount: 1000.0, quota: 500.0)], 'total' => 1, 'limit' => 200, 'offset' => 0]
		);

		$summary = $this->service->summarise(query: new ForecastSnapshotQuery(values: self::values(periodId: 'Q2-2026')));

		$this->assertSame(0.0, $summary['gap']);
	}//end testSummariseGapIsNeverNegative()

	/**
	 * More owners than one page are all counted.
	 *
	 * @return void
	 */
	public function testSummariseReadsEveryPage(): void {
		$first = [];
		for ($index = 0; $index < 200; $index++) {
			$first[] = self::row(owner: 'owner-'.$index, asOf: '2026-04-13', amount: 1.0, quota: 10.0);
		}

		$export = $this->createMock(ForecastExportServiceInterface::class);
		$export->expects($this->exactly(2))->method('exportSnapshots')->willReturnCallback(
			static fn (string $periodId, string $level, ?string $ownerId, int $limit, int $offset): array => [
				'snapshots' => ($offset === 0 ? $first : [self::row(owner: 'last', asOf: '2026-04-13', amount: 1.0, quota: 10.0)]),
				'total' => 201,
				'limit' => $limit,
				'offset' => $offset,
			]
		);

		$service = new ForecastSummaryService(export: $export, periods: new FiscalPeriodService());
		$summary = $service->summarise(query: new ForecastSnapshotQuery(values: self::values(periodId: 'Q2-2026')));

		$this->assertSame(201, $summary['owners']);
		$this->assertEqualsWithDelta(2010.0, $summary['quota'], 0.001);
	}//end testSummariseReadsEveryPage()

	/**
	 * A period without snapshots sums to zero and has no gap.
	 *
	 * @return void
	 */
	public function testSummariseOfAnEmptyPeriodIsZero(): void {
		$this->export->method('exportSnapshots')->willReturn(['snapshots' => [], 'total' => 0, 'limit' => 200, 'offset' => 0]);

		$summary = $this->service->summarise(query: new ForecastSnapshotQuery(values: self::values(periodId: 'Q2-2026')));

		$this->assertSame(0, $summary['owners']);
		$this->assertSame(0.0, $summary['quota']);
		$this->assertSame(0.0, $summary['gap']);
	}//end testSummariseOfAnEmptyPeriodIsZero()
}//end class
