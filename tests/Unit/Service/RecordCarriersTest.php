<?php

/**
 * The commercial, landing page, approval and day span carriers hold what they are given and refuse a later write.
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
use OCA\Pipelinq\Service\CommercialRecords;
use OCA\Pipelinq\Service\DaySpan;
use OCA\Pipelinq\Service\LandingPageOrder;
use OCA\Pipelinq\Service\LandingPlacement;
use OCA\Pipelinq\Service\ShillinqApproval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\CommercialRecords::class)]
#[CoversClass(\OCA\Pipelinq\Service\DaySpan::class)]
#[CoversClass(\OCA\Pipelinq\Service\LandingPageOrder::class)]
#[CoversClass(\OCA\Pipelinq\Service\LandingPlacement::class)]
#[CoversClass(\OCA\Pipelinq\Service\ShillinqApproval::class)]
class RecordCarriersTest extends TestCase {

	/**
	 * Commercial records keep the lead and POS rows apart.
	 *
	 * @return void
	 */
	public function testCommercialRecordsKeepLeadAndPosRows(): void {
		$records = new CommercialRecords(leads: [['id' => 'l1']], pos: [['id' => 'p1'], ['id' => 'p2']]);

		$this->assertSame(expected: [['id' => 'l1']], actual: $records->leads);
		$this->assertCount(expectedCount: 2, haystack: $records->pos);
		$this->assertSame(expected: 'p2', actual: $records->pos[1]['id']);

		$this->expectException(exception: Error::class);
		$records->leads = [];
	}

	/**
	 * A landing page order keeps the campaign id and row.
	 *
	 * @return void
	 */
	public function testLandingPageOrderKeepsCampaign(): void {
		$order = new LandingPageOrder(campaignId: 'c-1', campaign: ['name' => 'Spring']);

		$this->assertSame(expected: 'c-1', actual: $order->campaignId);
		$this->assertSame(expected: 'Spring', actual: $order->campaign['name']);

		$this->expectException(exception: Error::class);
		$order->campaignId = 'c-2';
	}

	/**
	 * A landing placement keeps portal and route.
	 *
	 * @return void
	 */
	public function testLandingPlacementKeepsPortalAndRoute(): void {
		$placement = new LandingPlacement(portal: 'mijn', route: '/spring');

		$this->assertSame(expected: 'mijn', actual: $placement->portal);
		$this->assertSame(expected: '/spring', actual: $placement->route);

		$this->expectException(exception: Error::class);
		$placement->route = '/other';
	}

	/**
	 * A Shillinq approval keeps approver and timestamp, and allows an unknown time.
	 *
	 * @return void
	 */
	public function testShillinqApprovalKeepsApproverAndTime(): void {
		$approval = new ShillinqApproval(approvedBy: 'alice', approvedAt: '2026-12-01T10:00:00+00:00');
		$unknown  = new ShillinqApproval(approvedBy: 'bob', approvedAt: '');

		$this->assertSame(expected: 'alice', actual: $approval->approvedBy);
		$this->assertSame(expected: '2026-12-01T10:00:00+00:00', actual: $approval->approvedAt);
		$this->assertSame(expected: '', actual: $unknown->approvedAt);

		$this->expectException(exception: Error::class);
		$approval->approvedBy = 'eve';
	}

	/**
	 * A day span keeps its start instant and end stamp.
	 *
	 * @return void
	 */
	public function testDaySpanKeepsFromAndUntil(): void {
		$from = new DateTimeImmutable('2026-12-01 09:00:00');
		$span = new DaySpan(from: $from, untilStamp: 1796130000);

		$this->assertSame(expected: $from, actual: $span->from);
		$this->assertSame(expected: 1796130000, actual: $span->untilStamp);

		$this->expectException(exception: Error::class);
		$span->untilStamp = 0;
	}
}
