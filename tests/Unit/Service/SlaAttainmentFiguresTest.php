<?php

/**
 * Unit tests for SlaAttainmentFigures.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Service\SlaAttainmentFigures;
use PHPUnit\Framework\TestCase;

/**
 * Attainment ratios, per-target and per-group payloads.
 */
class SlaAttainmentFiguresTest extends TestCase {

	/**
	 * The figures under test.
	 *
	 * @var SlaAttainmentFigures
	 */
	private SlaAttainmentFigures $figures;

	/**
	 * Build the figures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->figures = new SlaAttainmentFigures();
	}//end setUp()

	/**
	 * A ratio rounds to four decimals and is zero without a denominator.
	 *
	 * @return void
	 */
	public function testRatioRoundsAndGuardsTheDenominator(): void {
		$this->assertSame(expected: 0.6667, actual: $this->figures->ratio(numerator: 2, denominator: 3));
		$this->assertSame(expected: 0.0, actual: $this->figures->ratio(numerator: 5, denominator: 0));
		$this->assertSame(expected: 0.0, actual: $this->figures->ratio(numerator: 5, denominator: -1));
	}//end testRatioRoundsAndGuardsTheDenominator()

	/**
	 * The counts carry the attainment, its percent and the breach split.
	 *
	 * @return void
	 */
	public function testCountsCarryAttainmentPercentAndBreachSplit(): void {
		$counts = $this->figures->counts(
			merged: ['met' => 3, 'total' => 4],
			accumulated: ['breached' => 2, 'inFlight' => 1, 'closed' => 1]
		);

		$this->assertSame(expected: 0.75, actual: $counts['attainment']);
		$this->assertSame(expected: 75.0, actual: $counts['attainmentPercent']);
		$this->assertSame(expected: 4, actual: $counts['total']);
		$this->assertSame(expected: 3, actual: $counts['met']);
		$this->assertSame(expected: 2, actual: $counts['breached']);
		$this->assertSame(expected: 1, actual: $counts['inFlightBreached']);
		$this->assertSame(expected: 1, actual: $counts['closedBreached']);
	}//end testCountsCarryAttainmentPercentAndBreachSplit()

	/**
	 * The range is written as ATOM timestamps.
	 *
	 * @return void
	 */
	public function testRangeIsWrittenAsAtomTimestamps(): void {
		$range = $this->figures->range(
			start: new DateTimeImmutable('2026-12-01T00:00:00+00:00'),
			end: new DateTimeImmutable('2027-01-01T00:00:00+00:00')
		);

		$this->assertSame(expected: ['start' => '2026-12-01T00:00:00+00:00', 'end' => '2027-01-01T00:00:00+00:00'], actual: $range);
	}//end testRangeIsWrittenAsAtomTimestamps()

	/**
	 * Attainment per target counts met against met plus breached.
	 *
	 * @return void
	 */
	public function testByTargetCountsMetAgainstMetPlusBreached(): void {
		$out = $this->figures->byTarget(byTarget: ['response' => ['met' => 3, 'breached' => 1], 'resolution' => ['met' => 0, 'breached' => 0]]);

		$this->assertSame(expected: ['attainment' => 0.75, 'breached' => 1, 'met' => 3], actual: $out['response']);
		$this->assertSame(expected: 0.0, actual: $out['resolution']['attainment']);
	}//end testByTargetCountsMetAgainstMetPlusBreached()

	/**
	 * Groups list in order, the name falls back to the key, and a missing met is zero.
	 *
	 * @return void
	 */
	public function testByGroupFallsBackToTheKeyAndZeroMet(): void {
		$out = $this->figures->byGroup(
			groupAccum: [
				'g1' => ['name' => 'Support', 'total' => 4, 'met' => 1, 'breached' => 3],
				'g2' => ['total' => 2, 'breached' => 2],
			]
		);

		$this->assertSame(
			expected: ['groupKey' => 'g1', 'groupName' => 'Support', 'attainment' => 0.25, 'total' => 4, 'met' => 1, 'breached' => 3],
			actual: $out[0]
		);
		$this->assertSame(
			expected: ['groupKey' => 'g2', 'groupName' => 'g2', 'attainment' => 0.0, 'total' => 2, 'met' => 0, 'breached' => 2],
			actual: $out[1]
		);
	}//end testByGroupFallsBackToTheKeyAndZeroMet()

	/**
	 * The details bundle both payloads.
	 *
	 * @return void
	 */
	public function testDetailsBundleTargetAndGroup(): void {
		$details = $this->figures->details(
			merged: [
				'byTarget' => ['response' => ['met' => 1, 'breached' => 1]],
				'groupAccum' => ['g1' => ['total' => 1, 'met' => 1, 'breached' => 0]],
			]
		);

		$this->assertSame(expected: 0.5, actual: $details['byTarget']['response']['attainment']);
		$this->assertSame(expected: 1.0, actual: $details['byGroup'][0]['attainment']);
	}//end testDetailsBundleTargetAndGroup()
}//end class
