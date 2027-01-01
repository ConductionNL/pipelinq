<?php

/**
 * The hottest target of a ticket's SLA and the kind a breach event records.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaHeat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a breach event records as its target kind.
 */
#[CoversClass(\OCA\Pipelinq\Service\Sla\SlaHeat::class)]
class SlaHeatTest extends TestCase {

	/**
	 * The kind of the hottest target is the kind a breach records.
	 *
	 * @return void
	 */
	public function testTheKindIsTheHottestKind(): void {
		$heat = new SlaHeat(consumed: 87.5, hottestKind: 'response');

		$this->assertSame(expected: 'response', actual: $heat->kind());
		$this->assertSame(expected: 87.5, actual: $heat->consumed);
	}//end testTheKindIsTheHottestKind()

	/**
	 * With no target kind, a breach is recorded against the resolution target.
	 *
	 * @return void
	 */
	public function testWithoutAKindTheBreachIsAResolutionBreach(): void {
		$heat = new SlaHeat(consumed: 0.0, hottestKind: '');

		$this->assertSame(expected: 'resolution', actual: $heat->kind());
	}//end testWithoutAKindTheBreachIsAResolutionBreach()
}//end class
