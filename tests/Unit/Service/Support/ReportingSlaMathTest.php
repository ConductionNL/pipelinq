<?php

/**
 * Behavioural tests for the ReportingSlaMath trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ReportingSlaMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The compliance percentage, its colour and the response thresholds per channel.
 *
 * @covers \OCA\Pipelinq\Service\Support\ReportingSlaMath
 */
class ReportingSlaMathTest extends TestCase {

	/**
	 * A host that exposes the trait's helpers.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use ReportingSlaMath;

			/**
			 * Share as a percentage.
			 *
			 * @param int $part The part.
			 * @param int $total The total.
			 *
			 * @return float
			 */
			public function percent(int $part, int $total): float {
				return self::percentOf(part: $part, total: $total);
			}

			/**
			 * Colour of the compliance.
			 *
			 * @param float $compliance The compliance.
			 * @param float $target The target.
			 *
			 * @return string
			 */
			public function status(float $compliance, float $target): string {
				return self::slaStatus(compliance: $compliance, target: $target);
			}

			/**
			 * Whether the metric is a default target.
			 *
			 * @param string $channel The channel.
			 * @param string $metric The metric.
			 *
			 * @return bool
			 */
			public function known(string $channel, string $metric): bool {
				return self::isKnownTarget(channel: $channel, metric: $metric);
			}

			/**
			 * Threshold in seconds.
			 *
			 * @param string $channel The channel.
			 *
			 * @return int
			 */
			public function threshold(string $channel): int {
				return $this->slaThreshold(channel: $channel);
			}
		};
	}//end host()

	/**
	 * A share is a percentage with one decimal, and nothing over nothing is zero.
	 *
	 * @return void
	 */
	public function testPercentOfRoundsToOneDecimalAndSurvivesAnEmptyTotal(): void {
		$host = $this->host();

		$this->assertSame(expected: 66.7, actual: $host->percent(part: 2, total: 3));
		$this->assertSame(expected: 100.0, actual: $host->percent(part: 4, total: 4));
		$this->assertSame(expected: 0.0, actual: $host->percent(part: 5, total: 0));
	}//end testPercentOfRoundsToOneDecimalAndSurvivesAnEmptyTotal()

	/**
	 * Compliance is green at the target, orange within five points under it, red below.
	 *
	 * @param float  $compliance The compliance.
	 * @param string $expected   The colour.
	 *
	 * @return void
	 */
	#[DataProvider('statuses')]
	public function testSlaStatusColoursComplianceAgainstTheTarget(float $compliance, string $expected): void {
		$this->assertSame(expected: $expected, actual: $this->host()->status(compliance: $compliance, target: 90.0));
	}//end testSlaStatusColoursComplianceAgainstTheTarget()

	/**
	 * Compliance figures around the 90 percent target.
	 *
	 * @return array<string, array<int, float|string>>
	 */
	public static function statuses(): array {
		return [
			'above'          => [95.0, 'green'],
			'at the target'  => [90.0, 'green'],
			'just under'     => [89.9, 'orange'],
			'five under'     => [85.0, 'orange'],
			'below the band' => [84.9, 'red'],
		];
	}//end statuses()

	/**
	 * A metric is known only for a channel that has a default target for it.
	 *
	 * @return void
	 */
	public function testIsKnownTargetNeedsTheChannelAndTheMetric(): void {
		$host = $this->host();

		$this->assertTrue(condition: $host->known(channel: 'telefoon', metric: 'wait_seconds'));
		$this->assertFalse(condition: $host->known(channel: 'telefoon', metric: 'response_hours'));
		$this->assertFalse(condition: $host->known(channel: 'fax', metric: 'wait_seconds'));
	}//end testIsKnownTargetNeedsTheChannelAndTheMetric()

	/**
	 * The threshold is in seconds for every channel, and zero for an unknown one.
	 *
	 * @return void
	 */
	public function testSlaThresholdIsInSeconds(): void {
		$host = $this->host();

		$this->assertSame(expected: 30, actual: $host->threshold(channel: 'telefoon'));
		$this->assertSame(expected: 300, actual: $host->threshold(channel: 'balie'));
		$this->assertSame(expected: 30, actual: $host->threshold(channel: 'chat'));
		$this->assertSame(expected: 28800, actual: $host->threshold(channel: 'email'));
		$this->assertSame(expected: 0, actual: $host->threshold(channel: 'fax'));
	}//end testSlaThresholdIsInSeconds()
}//end class
