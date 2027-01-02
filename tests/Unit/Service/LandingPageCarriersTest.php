<?php

/**
 * Unit tests for LandingPageOrder and LandingPlacement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\LandingPageOrder;
use OCA\Pipelinq\Service\LandingPlacement;
use PHPUnit\Framework\TestCase;

/**
 * A landing page order names the campaign; a placement names the portal and the route.
 */
class LandingPageCarriersTest extends TestCase {

	/**
	 * The order keeps the campaign id and the campaign it was given.
	 *
	 * @return void
	 */
	public function testTheOrderKeepsTheCampaign(): void {
		$campaign = ['title' => 'Spring offer', 'status' => 'active'];
		$order    = new LandingPageOrder(campaignId: 'c-3', campaign: $campaign);

		$this->assertSame(expected: 'c-3', actual: $order->campaignId);
		$this->assertSame(expected: $campaign, actual: $order->campaign);
	}//end testTheOrderKeepsTheCampaign()

	/**
	 * The placement keeps the portal and the route, in that order.
	 *
	 * @return void
	 */
	public function testThePlacementKeepsThePortalAndTheRoute(): void {
		$placement = new LandingPlacement(portal: 'public', route: '/spring-offer');

		$this->assertSame(expected: 'public', actual: $placement->portal);
		$this->assertSame(expected: '/spring-offer', actual: $placement->route);
	}//end testThePlacementKeepsThePortalAndTheRoute()

	/**
	 * Neither the order's campaign nor the placement's route can be changed.
	 *
	 * @return void
	 */
	public function testTheCarriersCannotBeChanged(): void {
		$order = new LandingPageOrder(campaignId: 'c-3', campaign: []);
		try {
			$order->campaignId = 'c-4';
			$this->fail(message: 'The campaign of an order was changed.');
		} catch (Error) {
			// Expected: the campaign id is readonly.
		}

		$placement = new LandingPlacement(portal: 'public', route: '/spring-offer');
		$this->expectException(exception: Error::class);
		$placement->route = '/elsewhere';
	}//end testTheCarriersCannotBeChanged()
}//end class
