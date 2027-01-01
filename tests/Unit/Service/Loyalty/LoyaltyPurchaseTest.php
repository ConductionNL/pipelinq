<?php

/**
 * LoyaltyPurchase carries the customer and the transaction it was built with.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Loyalty
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Loyalty;

use OCA\Pipelinq\Service\Loyalty\LoyaltyPurchase;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The purchase value object.
 */
#[CoversClass(\OCA\Pipelinq\Service\Loyalty\LoyaltyPurchase::class)]
class LoyaltyPurchaseTest extends TestCase {

	/**
	 * The constructor keeps both values as given.
	 *
	 * @return void
	 */
	public function testThePurchaseKeepsItsValues(): void {
		$purchase = new LoyaltyPurchase(customerId: 'c-1', transaction: ['amount' => 12.5]);

		$this->assertSame('c-1', $purchase->customerId);
		$this->assertSame(['amount' => 12.5], $purchase->transaction);
	}//end testThePurchaseKeepsItsValues()
}//end class
