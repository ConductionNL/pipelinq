<?php

/**
 * Tests for BlastPerformanceOverview.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Kernel\Contracts\AttributionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Pipelinq\Service\Marketing\AbTestStatistics;
use OCA\Pipelinq\Service\Marketing\BlastPerformanceOverview;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The overview, A/B and attribution blocks over a stubbed blast listing.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
class BlastPerformanceOverviewTest extends TestCase {
	/** 2026-06-10T12:00:00Z. */
	private const NOW = 1781092800;

	/**
	 * The blast ids the attribution service was asked about.
	 *
	 * @var list<string>
	 */
	private array $attributionAsked = [];

	/**
	 * Build the service over the given listing pages.
	 *
	 * @param list<list<array<string, mixed>>> $pages       The listing, page by page.
	 * @param array<string, array<string, mixed>> $attribution The attribution summary per blast id.
	 *
	 * @return BlastPerformanceOverview
	 */
	private function overviewOver(array $pages, array $attribution = []): BlastPerformanceOverview {
		$blasts = $this->createStub(BlastServiceInterface::class);
		$blasts->method('listBlasts')->willReturnCallback(
			static fn (?string $status, int $page, int $limit): array => [
				'data' => ($pages[$page - 1] ?? []),
				'pagination' => ['page' => $page, 'limit' => $limit, 'total' => 0, 'pages' => count($pages)],
			]
		);

		$attributionService = $this->createStub(AttributionServiceInterface::class);
		$attributionService->method('getBlastAttributionSummary')->willReturnCallback(
			function (string $blastId) use ($attribution): array {
				$this->attributionAsked[] = $blastId;
				return ($attribution[$blastId] ?? ['blastId' => $blastId, 'dealCount' => 0, 'attributedValue' => 0.0, 'currency' => 'EUR']);
			}
		);

		$segments = $this->createStub(SegmentServiceInterface::class);
		$segments->method('getSegmentById')->willReturnCallback(
			static fn (string $segmentId): ?array => ($segmentId === 'seg-1' ? ['name' => 'Gemeenten'] : null)
		);

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		return new BlastPerformanceOverview($blasts, $attributionService, $segments, new AbTestStatistics(), $time);
	}//end overviewOver()

	/**
	 * A sent blast with totals.
	 *
	 * @param string               $id     The blast id.
	 * @param string               $sentAt When it went out.
	 * @param array<string, mixed> $totals The totals.
	 * @param array<string, mixed> $extra  Other fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function blast(string $id, string $sentAt, array $totals, array $extra = []): array {
		return ['id' => $id, 'name' => 'Blast ' . $id, 'status' => 'sent', 'sentAt' => $sentAt, 'totals' => $totals] + $extra;
	}//end blast()

	/**
	 * Only blasts sent in the period get an overview row, with their rates and segment name.
	 *
	 * @return void
	 */
	public function testTheOverviewHasOneRowPerBlastSentInThePeriod(): void {
		$service = $this->overviewOver(
			[
				[
					self::blast('in', '2026-05-15T09:00:00Z', ['sent' => 210, 'delivered' => 200, 'opened' => 50, 'clicked' => 10, 'unsubscribed' => 3], ['segmentId' => 'seg-1']),
					self::blast('before', '2026-04-30T23:59:59Z', ['delivered' => 100]),
				],
				[
					self::blast('last-day', '2026-05-31T23:00:00Z', ['delivered' => 0], ['segmentId' => 'seg-gone']),
					['id' => 'draft', 'status' => 'draft', 'totals' => []],
				],
			]
		);

		$result = $service->forPeriod('2026-05-01', '2026-05-31');

		$this->assertSame(['in', 'last-day'], array_column($result['overview'], 'id'));
		$this->assertSame(
			[
				'id' => 'in',
				'name' => 'Blast in',
				'segmentName' => 'Gemeenten',
				'status' => 'sent',
				'sent' => 210,
				'delivered' => 200,
				'opens' => 50,
				'clicks' => 10,
				'unsubscribed' => 3,
				'openRate' => 0.25,
				'clickRate' => 0.05,
			],
			$result['overview'][0]
		);
		$this->assertSame('seg-gone', $result['overview'][1]['segmentName']);
		$this->assertSame(0.0, $result['overview'][1]['openRate']);
	}//end testTheOverviewHasOneRowPerBlastSentInThePeriod()

	/**
	 * Without a period every blast with a send moment counts; a malformed day is open.
	 *
	 * @return void
	 */
	public function testAnOpenPeriodCountsEverySentBlast(): void {
		$service = $this->overviewOver(
			[[self::blast('old', '2020-01-01T00:00:00Z', []), self::blast('new', '2026-06-01T00:00:00Z', [])]]
		);

		$this->assertSame(['old', 'new'], array_column($service->forPeriod(null, 'yesterday')['overview'], 'id'));
	}//end testAnOpenPeriodCountsEverySentBlast()

	/**
	 * A pair with 500 deliveries each, out for a day, has a final verdict with the browser's p-value.
	 *
	 * @return void
	 */
	public function testAnAbPairWithEnoughDataHasAFinalVerdict(): void {
		$service = $this->overviewOver(
			[
				[
					self::blast('a', '2026-06-01T10:00:00Z', ['delivered' => 1000, 'clicked' => 50]),
					self::blast('b', '2026-06-01T10:00:00Z', ['delivered' => 1000, 'clicked' => 80], ['abVariantOf' => 'a']),
				],
			]
		);

		$tests = $service->forPeriod(null, null)['abTests'];

		$this->assertCount(1, $tests);
		$this->assertSame('a', $tests[0]['variantA']['id']);
		$this->assertSame('b', $tests[0]['variantB']['id']);
		$this->assertSame(1000, $tests[0]['variantB']['delivered']);
		$this->assertSame(80, $tests[0]['variantB']['clicked']);
		$this->assertEqualsWithDelta(0.006506701683122507, $tests[0]['pValue'], 1e-12);
		$this->assertSame('b', $tests[0]['higherVariant']);
		$this->assertTrue($tests[0]['significant']);
		$this->assertTrue($tests[0]['final']);
	}//end testAnAbPairWithEnoughDataHasAFinalVerdict()

	/**
	 * Too few deliveries, or less than a day out, leaves the verdict open.
	 *
	 * @return void
	 */
	public function testAnAbPairWithoutEnoughDataIsNotFinal(): void {
		$small = $this->overviewOver(
			[
				[
					self::blast('a', '2026-06-01T10:00:00Z', ['delivered' => 499, 'clicked' => 10]),
					self::blast('b', '2026-06-01T10:00:00Z', ['delivered' => 900, 'clicked' => 80], ['abVariantOf' => 'a']),
				],
			]
		);
		$recent = $this->overviewOver(
			[
				[
					self::blast('a', '2026-06-10T01:00:00Z', ['delivered' => 1000, 'clicked' => 10]),
					self::blast('b', '2026-06-01T10:00:00Z', ['delivered' => 1000, 'clicked' => 80], ['abVariantOf' => 'a']),
				],
			]
		);

		$this->assertFalse($small->forPeriod(null, null)['abTests'][0]['final']);
		$this->assertFalse($recent->forPeriod(null, null)['abTests'][0]['final']);
	}//end testAnAbPairWithoutEnoughDataIsNotFinal()

	/**
	 * A variant whose parent is not among the blasts makes no pair.
	 *
	 * @return void
	 */
	public function testAVariantWithoutItsParentMakesNoPair(): void {
		$service = $this->overviewOver(
			[[self::blast('b', '2026-06-01T10:00:00Z', ['delivered' => 1000], ['abVariantOf' => 'unreadable'])]]
		);

		$this->assertSame([], $service->forPeriod(null, null)['abTests']);
	}//end testAVariantWithoutItsParentMakesNoPair()

	/**
	 * Attribution lists the blasts that brought deals and sums them; only listed blasts are asked.
	 *
	 * @return void
	 */
	public function testAttributionSumsTheListedBlastsOnly(): void {
		$service = $this->overviewOver(
			[[self::blast('one', '2026-06-01T10:00:00Z', []), self::blast('two', '2026-06-02T10:00:00Z', []), self::blast('none', '2026-06-03T10:00:00Z', [])]],
			[
				'one' => ['dealCount' => 2, 'attributedValue' => 3000.0, 'currency' => 'EUR'],
				'two' => ['dealCount' => 1, 'attributedValue' => 499.5, 'currency' => 'EUR'],
				'hidden' => ['dealCount' => 9, 'attributedValue' => 99999.0, 'currency' => 'EUR'],
			]
		);

		$attribution = $service->forPeriod(null, null)['attribution'];

		$this->assertSame(['one', 'two', 'none'], $this->attributionAsked);
		$this->assertSame(['one', 'two'], array_column($attribution['blasts'], 'id'));
		$this->assertSame(3, $attribution['dealCount']);
		$this->assertSame(3499.5, $attribution['attributedValue']);
		$this->assertSame('EUR', $attribution['currency']);
	}//end testAttributionSumsTheListedBlastsOnly()
}//end class
