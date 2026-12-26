<?php

/**
 * Lifecycle of a POS refund as the register declares it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-refund-return/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A refund is confirmed or rejected from pending only, and neither end can be left.
 *
 * @spec openspec/specs/pos-refund-return/spec.md
 */
class PosRefundLifecycleTest extends TestCase {

	/**
	 * The posRefund lifecycle as shipped in the register.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		$register = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/pipelinq_register.json'), true);

		return $register['components']['schemas']['posRefund']['configuration']['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * A pending refund is rejected by a manager only.
	 *
	 * Scenario 18: Reject pending refund.
	 *
	 * @return void
	 */
	public function testRejectingTakesAPendingRefundToRejectedForManagersOnly(): void {
		$lifecycle = $this->lifecycle();
		$reject    = $lifecycle['transitions']['reject'];

		$this->assertSame(expected: 'pending', actual: $lifecycle['initial']);
		$this->assertSame(expected: ['pending'], actual: $reject['from']);
		$this->assertSame(expected: 'rejected', actual: $reject['to']);
		$this->assertSame(expected: ['pos_managers'], actual: $reject['authorization']);
		$this->assertSame(expected: 'OCA\\Pipelinq\\Lifecycle\\PosRefundManagerGuard', actual: $reject['requires']);
	}//end testRejectingTakesAPendingRefundToRejectedForManagersOnly()

	/**
	 * No transition leaves a rejected or completed refund, and both are final, so neither can be edited again.
	 *
	 * Scenario 19: Rejected refund is immutable.
	 *
	 * @return void
	 */
	public function testNoTransitionLeavesARejectedOrCompletedRefund(): void {
		$lifecycle = $this->lifecycle();

		$this->assertSame(expected: ['completed', 'rejected'], actual: $lifecycle['final']);
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$this->assertSame(expected: ['pending'], actual: $transition['from'], message: 'transition '.$name.' starts from pending only');
			$this->assertContains(needle: $transition['to'], haystack: $lifecycle['final'], message: 'transition '.$name.' ends in a final status');
		}

		$this->assertSame(expected: ['complete', 'reject'], actual: array_keys($lifecycle['transitions']));
	}//end testNoTransitionLeavesARejectedOrCompletedRefund()
}//end class
