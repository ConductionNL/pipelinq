<?php

/**
 * Unit tests for the ReportingSlaMath trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec exclude shared plumbing of ReportingService, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ReportingSlaMath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A host class exposing the trait's helpers.
 */
final class ReportingSlaMathProbe {
	use ReportingSlaMath;

	/**
	 * Call one of the trait's static helpers.
	 *
	 * @param string            $name The helper.
	 * @param array<int, mixed> $args Its arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $name, mixed ...$args): mixed {
		return self::$name(...$args);
	}//end call()

	/**
	 * The channel's SLA threshold in seconds.
	 *
	 * @param string $channel The channel.
	 *
	 * @return int
	 */
	public function threshold(string $channel): int {
		return $this->slaThreshold($channel);
	}//end threshold()
}//end class

/**
 *
 * @spec exclude shared plumbing of ReportingService, no spec surface of its own.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\ReportingSlaMath::class)]
final class ReportingSlaMathTest extends TestCase {

	/**
	 * A percentage is rounded to one decimal, and a zero or negative total gives 0.0.
	 *
	 * @return void
	 */
	public function testPercentOfRoundsToOneDecimal(): void {
		$this->assertSame(66.7, ReportingSlaMathProbe::call('percentOf', 2, 3));
		$this->assertSame(100.0, ReportingSlaMathProbe::call('percentOf', 5, 5));
		$this->assertSame(0.0, ReportingSlaMathProbe::call('percentOf', 4, 0));
		$this->assertSame(0.0, ReportingSlaMathProbe::call('percentOf', 4, -2));
	}//end testPercentOfRoundsToOneDecimal()

	/**
	 * Green at or above target, orange below it, red more than five points below.
	 *
	 * @return void
	 */
	public function testSlaStatusBoundaries(): void {
		$this->assertSame('green', ReportingSlaMathProbe::call('slaStatus', 90.0, 90.0));
		$this->assertSame('green', ReportingSlaMathProbe::call('slaStatus', 99.0, 90.0));
		$this->assertSame('orange', ReportingSlaMathProbe::call('slaStatus', 89.9, 90.0));
		$this->assertSame('orange', ReportingSlaMathProbe::call('slaStatus', 85.0, 90.0));
		$this->assertSame('red', ReportingSlaMathProbe::call('slaStatus', 84.9, 90.0));
	}//end testSlaStatusBoundaries()

	/**
	 * Only a channel's own metrics are known targets.
	 *
	 * @return void
	 */
	public function testIsKnownTargetNeedsTheChannelAndItsMetric(): void {
		$this->assertTrue(ReportingSlaMathProbe::call('isKnownTarget', 'telefoon', 'wait_seconds'));
		$this->assertTrue(ReportingSlaMathProbe::call('isKnownTarget', 'email', 'resolution_hours'));
		$this->assertFalse(ReportingSlaMathProbe::call('isKnownTarget', 'telefoon', 'response_hours'));
		$this->assertFalse(ReportingSlaMathProbe::call('isKnownTarget', 'fax', 'wait_seconds'));
	}//end testIsKnownTargetNeedsTheChannelAndItsMetric()

	/**
	 * Thresholds are in seconds per channel, 0 for a channel without a target.
	 *
	 * @return void
	 */
	public function testSlaThresholdIsInSeconds(): void {
		$probe = new ReportingSlaMathProbe();
		$this->assertSame(30, $probe->threshold('telefoon'));
		$this->assertSame(300, $probe->threshold('balie'));
		$this->assertSame(30, $probe->threshold('chat'));
		$this->assertSame(28800, $probe->threshold('email'));
		$this->assertSame(0, $probe->threshold('fax'));
	}//end testSlaThresholdIsInSeconds()
}//end class
