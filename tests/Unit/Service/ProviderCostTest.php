<?php

/**
 * The tenant, provider and amount a realised cost carries to the budget.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\ProviderCost;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A realised cost keeps the values it was built with and cannot be changed afterwards.
 */
#[CoversClass(ProviderCost::class)]
class ProviderCostTest extends TestCase {

	/**
	 * The tenant, provider and EUR amount come back as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheTenantProviderAndAmount(): void {
		$cost = new ProviderCost(tenantId: 'tenant-1', providerId: 'provider-uuid', costEur: 0.0725);

		$this->assertSame(expected: 'tenant-1', actual: $cost->tenantId);
		$this->assertSame(expected: 'provider-uuid', actual: $cost->providerId);
		$this->assertSame(expected: 0.0725, actual: $cost->costEur);
	}//end testItKeepsTheTenantProviderAndAmount()

	/**
	 * A realised cost is read-only, so the budget never counts a changed amount.
	 *
	 * @return void
	 */
	public function testTheAmountCannotBeChangedAfterwards(): void {
		$cost = new ProviderCost(tenantId: 'tenant-1', providerId: 'provider-uuid', costEur: 1.5);

		$this->expectException(exception: Error::class);
		$cost->costEur = 9.0;
	}//end testTheAmountCannotBeChangedAfterwards()
}//end class
