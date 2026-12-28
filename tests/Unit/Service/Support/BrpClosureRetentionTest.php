<?php

/**
 * Tests for BrpClosureRetention.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use InvalidArgumentException;
use OCA\Pipelinq\Service\Support\BrpClosureRetention;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The retention period of a BRP person counts from the closing of its request.
 */
#[CoversClass(BrpClosureRetention::class)]
class BrpClosureRetentionTest extends TestCase {

	/**
	 * Seven configured days put the date seven days after the closing.
	 *
	 * @return void
	 */
	public function testCountsTheConfiguredDaysFromTheClosing(): void {
		$retention = new BrpClosureRetention(days: 7);

		$this->assertSame(expected: '2026-12-10T09:30:00+00:00', actual: $retention->retentionTo(closedAt: '2026-12-03T09:30:00+00:00'));
	}//end testCountsTheConfiguredDaysFromTheClosing()

	/**
	 * A closing with another offset is converted to UTC first.
	 *
	 * @return void
	 */
	public function testAnOffsetIsReadAndTheResultIsUtc(): void {
		$retention = new BrpClosureRetention(days: 30);

		$this->assertSame(expected: '2027-01-02T08:00:00+00:00', actual: $retention->retentionTo(closedAt: '2026-12-03T09:00:00+01:00'));
	}//end testAnOffsetIsReadAndTheResultIsUtc()

	/**
	 * No days, or a nonsensical number, falls back to the default of seven.
	 *
	 * @return void
	 */
	public function testZeroOrNegativeDaysUseTheDefault(): void {
		foreach ([0, -3] as $days) {
			$retention = new BrpClosureRetention(days: $days);
			$this->assertSame(expected: '2026-12-10T00:00:00+00:00', actual: $retention->retentionTo(closedAt: '2026-12-03'));
		}
	}//end testZeroOrNegativeDaysUseTheDefault()

	/**
	 * An empty or unreadable closing moment is refused, not read as now.
	 *
	 * @return void
	 */
	public function testAnUnreadableClosingIsRefused(): void {
		foreach (['', 'not a date'] as $closedAt) {
			try {
				(new BrpClosureRetention())->retentionTo(closedAt: $closedAt);
				$this->fail(message: 'Expected an InvalidArgumentException for "' . $closedAt . '".');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: 'A request closing moment must be a date.', actual: $e->getMessage());
			}
		}
	}//end testAnUnreadableClosingIsRefused()
}//end class
