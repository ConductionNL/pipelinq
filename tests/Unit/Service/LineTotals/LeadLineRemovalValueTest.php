<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-management/spec.md#scenario-remove-product-line-item
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LineTotals;

use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use PHPUnit\Framework\TestCase;

/**
 * Removing a line from a lead moves the lead's value with it, unless the value was typed over.
 */
class LeadLineRemovalValueTest extends TestCase {
	/**
	 * A lead with three lines totalling 10,000 loses the 3,000 line: the two left total 7,000 and the value follows.
	 *
	 * @return void
	 */
	public function testRemovingALineMovesAFollowingValueToTheRemainingTotal(): void {
		$math  = new LineTotalMath();
		$three = [['total' => 3000], ['total' => 4000], ['total' => 3000]];
		$two   = [['total' => 4000], ['total' => 3000]];
		$lead  = ['value' => 10000, 'calculatedValue' => $math->leadValue(lines: $three)];

		$this->assertSame(expected: 10000.0, actual: $lead['calculatedValue']);
		$this->assertSame(expected: 7000.0, actual: $math->leadValue(lines: $two));
		$this->assertSame(expected: ['calculatedValue' => 7000.0, 'value' => 7000.0], actual: $math->leadPatch(lines: $two, lead: $lead));
	}

	/**
	 * A value typed over the calculated one is not pulled down by the removal; only the calculated value moves.
	 *
	 * @return void
	 */
	public function testRemovingALineLeavesATypedOverValueAlone(): void {
		$patch = (new LineTotalMath())->leadPatch(lines: [['total' => 4000], ['total' => 3000]], lead: ['value' => 12000, 'calculatedValue' => 10000]);

		$this->assertSame(expected: ['calculatedValue' => 7000.0], actual: $patch);
	}
}
