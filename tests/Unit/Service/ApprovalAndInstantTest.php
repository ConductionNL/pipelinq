<?php

/**
 * The approval and SLA instant carriers hold their values and refuse a rewrite.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec: none, no behaviour change (tests only).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\Service\ShillinqApproval;
use OCA\Pipelinq\Service\Sla\SlaInstant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\ShillinqApproval::class)]
#[CoversClass(\OCA\Pipelinq\Service\Sla\SlaInstant::class)]
class ApprovalAndInstantTest extends TestCase {

	/**
	 * Approval keeps who approved and when.
	 *
	 * @return void
	 */
	public function testApprovalKeepsApproverAndTime(): void {
		$approval = new ShillinqApproval(approvedBy: 'alice', approvedAt: '2026-12-27T10:00:00Z');

		$this->assertSame(expected: 'alice', actual: $approval->approvedBy);
		$this->assertSame(expected: '2026-12-27T10:00:00Z', actual: $approval->approvedAt);
	}

	/**
	 * Approval cannot be rewritten.
	 *
	 * @return void
	 */
	public function testApprovalCannotBeRewritten(): void {
		$approval = new ShillinqApproval(approvedBy: 'alice', approvedAt: 'x');

		$this->expectException(exception: Error::class);
		$approval->approvedBy = 'bob';
	}

	/**
	 * The SLA instant keeps its holiday calendar and clock reading.
	 *
	 * @return void
	 */
	public function testInstantKeepsCalendarAndNow(): void {
		$now     = new DateTimeImmutable(datetime: '2026-12-27T10:00:00+00:00');
		$instant = new SlaInstant(holidayCalendar: 'nl', now: $now);

		$this->assertSame(expected: 'nl', actual: $instant->holidayCalendar);
		$this->assertSame(expected: $now, actual: $instant->now);
	}

	/**
	 * The SLA instant cannot be rewritten.
	 *
	 * @return void
	 */
	public function testInstantCannotBeRewritten(): void {
		$instant = new SlaInstant(holidayCalendar: 'nl', now: new DateTimeImmutable(datetime: '2026-12-27'));

		$this->expectException(exception: Error::class);
		$instant->holidayCalendar = 'de';
	}
}
