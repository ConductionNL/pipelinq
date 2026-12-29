<?php

/**
 * BreachTally tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BreachTally;
use OCA\Pipelinq\Service\SlaGrouping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The running count of breach events: totals, open versus closed, per target and per group.
 */
#[CoversClass(\OCA\Pipelinq\Service\BreachTally::class)]
#[UsesClass(\OCA\Pipelinq\Service\SlaGrouping::class)]
class BreachTallyTest extends TestCase {

	/**
	 * A tally over one context, grouped as that context says.
	 *
	 * @param array $context The attainment context (groupBy, policies, clients, tracked).
	 *
	 * @return BreachTally
	 */
	private function tally(array $context): BreachTally {
		return new BreachTally(context: $context, grouping: new SlaGrouping(context: $context));
	}//end tally()

	/**
	 * A fresh tally reports nothing counted.
	 *
	 * @return void
	 */
	public function testAFreshTallyIsEmpty(): void {
		$this->assertSame(
			expected: ['total' => 0, 'breached' => 0, 'inFlight' => 0, 'closed' => 0, 'byTarget' => [], 'groupAccum' => []],
			actual: $this->tally(context: ['groupBy' => 'all'])->summary()
		);
	}//end testAFreshTallyIsEmpty()

	/**
	 * Every event is a breach; a resolved one counts as closed, the rest as in flight, per target kind.
	 *
	 * @return void
	 */
	public function testEventsSplitIntoClosedAndInFlightPerTarget(): void {
		$tally = $this->tally(context: ['groupBy' => 'target']);
		$tally->add(event: ['targetKind' => 'response', 'resolvedAt' => '2026-12-01T10:00:00Z']);
		$tally->add(event: ['targetKind' => 'response', 'resolvedAt' => '']);
		$tally->add(event: []);

		$summary = $tally->summary();
		$this->assertSame(expected: 3, actual: $summary['total']);
		$this->assertSame(expected: 3, actual: $summary['breached']);
		$this->assertSame(expected: 1, actual: $summary['closed']);
		$this->assertSame(expected: 2, actual: $summary['inFlight']);
		$this->assertSame(
			expected: [
				'response'   => ['breached' => 2, 'met' => 0],
				'resolution' => ['breached' => 1, 'met' => 0],
			],
			actual: $summary['byTarget']
		);
		$this->assertSame(
			expected: [
				'response'   => ['name' => 'response', 'total' => 2, 'breached' => 2],
				'resolution' => ['name' => 'resolution', 'total' => 1, 'breached' => 1],
			],
			actual: $summary['groupAccum']
		);
	}//end testEventsSplitIntoClosedAndInFlightPerTarget()

	/**
	 * Grouped by customer, the tracked object of the breach supplies the client and the context its name.
	 *
	 * @return void
	 */
	public function testTheTrackedObjectSuppliesTheCustomerGroup(): void {
		$tally = $this->tally(
			context: [
				'groupBy' => 'customer',
				'clients' => ['client-1' => 'Bakkerij De Korf'],
				'tracked' => [
					'ticket-1' => ['client' => 'client-1'],
					'ticket-2' => ['client' => 'client-2'],
				],
			]
		);
		$tally->add(event: ['targetObjectId' => 'ticket-1']);
		$tally->add(event: ['targetObjectId' => 'ticket-1', 'resolvedAt' => '2026-12-02']);
		$tally->add(event: ['targetObjectId' => 'ticket-2']);
		$tally->add(event: ['targetObjectId' => 'unknown']);

		$this->assertSame(
			expected: [
				'client-1'    => ['name' => 'Bakkerij De Korf', 'total' => 2, 'breached' => 2],
				'client-2'    => ['name' => 'client-2', 'total' => 1, 'breached' => 1],
				'unspecified' => ['name' => 'unspecified', 'total' => 1, 'breached' => 1],
			],
			actual: $tally->summary()['groupAccum']
		);
	}//end testTheTrackedObjectSuppliesTheCustomerGroup()

	/**
	 * Grouped by policy, the event's policy id is the group key and the policy name its label.
	 *
	 * @return void
	 */
	public function testThePolicyGroupIsNamedAfterThePolicy(): void {
		$tally = $this->tally(
			context: [
				'groupBy'  => 'policy',
				'policies' => ['gold' => ['name' => 'Gold support']],
			]
		);
		$tally->add(event: ['policyId' => 'gold']);
		$tally->add(event: ['policyId' => 'gold']);

		$this->assertSame(
			expected: ['gold' => ['name' => 'Gold support', 'total' => 2, 'breached' => 2]],
			actual: $tally->summary()['groupAccum']
		);
		$this->assertSame(expected: 2, actual: $tally->total);
	}//end testThePolicyGroupIsNamedAfterThePolicy()
}//end class
