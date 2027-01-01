<?php

/**
 * The value carriers FieldMatch, DaySpan, LandingPageOrder and CategoryOverride hold what they are given and cannot be changed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude test of infrastructure value objects; the behaviour is specified on their callers
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\Service\CommercialRecords;
use OCA\Pipelinq\Service\DaySpan;
use OCA\Pipelinq\Service\FieldMatch;
use OCA\Pipelinq\Service\Forecast\CategoryOverride;
use OCA\Pipelinq\Service\LandingPageOrder;
use OCA\Pipelinq\Service\LandingPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\FieldMatch::class)]
#[CoversClass(\OCA\Pipelinq\Service\DaySpan::class)]
#[CoversClass(\OCA\Pipelinq\Service\LandingPageOrder::class)]
#[CoversClass(\OCA\Pipelinq\Service\Forecast\CategoryOverride::class)]
#[CoversClass(\OCA\Pipelinq\Service\LandingPlacement::class)]
#[CoversClass(\OCA\Pipelinq\Service\CommercialRecords::class)]
class ValueCarriersJc3Test extends TestCase {

	/**
	 * A field match keeps its field and value as given.
	 */
	public function testAFieldMatchCarriesItsFieldAndValue(): void {
		$match = new FieldMatch(field: 'email', value: 'a@example.nl');

		$this->assertSame('email', $match->field);
		$this->assertSame('a@example.nl', $match->value);
	}//end testAFieldMatchCarriesItsFieldAndValue()

	/**
	 * A field match cannot be changed after it is made.
	 */
	public function testAFieldMatchCannotBeChanged(): void {
		$match = new FieldMatch(field: 'email', value: 'a@example.nl');

		$this->expectException(Error::class);
		$match->value = 'b@example.nl';
	}//end testAFieldMatchCannotBeChanged()

	/**
	 * A day span keeps its start and end stamp as given.
	 */
	public function testADaySpanCarriesItsStartAndEnd(): void {
		$from = new DateTimeImmutable('2026-12-01 00:00:00');
		$span = new DaySpan(from: $from, untilStamp: 1798761599);

		$this->assertSame($from, $span->from);
		$this->assertSame(1798761599, $span->untilStamp);
	}//end testADaySpanCarriesItsStartAndEnd()

	/**
	 * A day span cannot be moved after it is made.
	 */
	public function testADaySpanCannotBeChanged(): void {
		$span = new DaySpan(from: new DateTimeImmutable('2026-12-01'), untilStamp: 10);

		$this->expectException(Error::class);
		$span->untilStamp = 20;
	}//end testADaySpanCannotBeChanged()

	/**
	 * A landing page order keeps the campaign id and the campaign as given.
	 */
	public function testALandingPageOrderCarriesItsCampaign(): void {
		$order = new LandingPageOrder(campaignId: 'c-1', campaign: ['title' => 'Winter']);

		$this->assertSame('c-1', $order->campaignId);
		$this->assertSame(['title' => 'Winter'], $order->campaign);
	}//end testALandingPageOrderCarriesItsCampaign()

	/**
	 * A landing page order cannot be pointed at another campaign.
	 */
	public function testALandingPageOrderCannotBeChanged(): void {
		$order = new LandingPageOrder(campaignId: 'c-1', campaign: []);

		$this->expectException(Error::class);
		$order->campaignId = 'c-2';
	}//end testALandingPageOrderCannotBeChanged()

	/**
	 * A category override keeps its category and its row, which may be absent.
	 */
	public function testACategoryOverrideCarriesItsCategoryAndOptionalRow(): void {
		$withRow = new CategoryOverride(category: 'commit', row: ['id' => 'r1']);
		$without = new CategoryOverride(category: 'pipeline', row: null);

		$this->assertSame('commit', $withRow->category);
		$this->assertSame(['id' => 'r1'], $withRow->row);
		$this->assertNull($without->row);
	}//end testACategoryOverrideCarriesItsCategoryAndOptionalRow()

	/**
	 * A category override cannot be changed after it is made.
	 */
	public function testACategoryOverrideCannotBeChanged(): void {
		$override = new CategoryOverride(category: 'commit', row: null);

		$this->expectException(Error::class);
		$override->category = 'other';
	}//end testACategoryOverrideCannotBeChanged()

	/**
	 * A landing placement keeps its portal and route, and cannot be moved.
	 */
	public function testALandingPlacementCarriesItsPortalAndRouteAndCannotBeChanged(): void {
		$placement = new LandingPlacement(portal: 'mijn', route: '/winter');

		$this->assertSame('mijn', $placement->portal);
		$this->assertSame('/winter', $placement->route);

		$this->expectException(Error::class);
		$placement->route = '/other';
	}//end testALandingPlacementCarriesItsPortalAndRouteAndCannotBeChanged()

	/**
	 * The commercial records keep the lead rows and the POS rows apart, and cannot be changed.
	 */
	public function testCommercialRecordsKeepLeadsAndPosApartAndCannotBeChanged(): void {
		$records = new CommercialRecords(leads: [['id' => 'l1']], pos: [['id' => 't1'], ['id' => 't2']]);

		$this->assertSame([['id' => 'l1']], $records->leads);
		$this->assertCount(2, $records->pos);

		$this->expectException(Error::class);
		$records->leads = [];
	}//end testCommercialRecordsKeepLeadsAndPosApartAndCannotBeChanged()
}//end class
