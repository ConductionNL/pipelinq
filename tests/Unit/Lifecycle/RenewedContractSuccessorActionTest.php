<?php

/**
 * Tests for RenewedContractSuccessorAction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Pipelinq\Service\ContractSuccessorDrafter;
use OCA\Pipelinq\Lifecycle\RenewedContractSuccessorAction;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The renew transition's action drafts the successor and leaves the contract as it is.
 */
class RenewedContractSuccessorActionTest extends TestCase {
	/**
	 * The successor is drafted from the incoming contract with its stored id.
	 *
	 * @return void
	 */
	public function testDraftsFromTheIncomingContractWithTheStoredId(): void {
		$service = $this->createMock(originalClassName: ContractSuccessorDrafter::class);
		$service->expects($this->once())
			->method('draftOnce')
			->with(
				$this->callback(
					callback: static fn (array $c): bool => $c['id'] === 'k-1'
						&& $c['status'] === 'renewed'
						&& $c['endDate'] === '2027-06-30'
				)
			)
			->willReturn(true);

		$incoming = ['status' => 'renewed', 'renewalLeadOutcome' => 'won'];
		$stored = ['id' => 'k-1', 'status' => 'expiring', 'endDate' => '2027-06-30'];
		$result = (new RenewedContractSuccessorAction(drafter: $service))->execute(
			new LifecycleActionContext(objectData: $incoming, previousData: $stored, parameters: [], actionName: RenewedContractSuccessorAction::class)
		);

		$this->assertSame(expected: $incoming, actual: $result);
	}//end testDraftsFromTheIncomingContractWithTheStoredId()

	/**
	 * The id is read from @self when the payload carries no top-level id.
	 *
	 * @return void
	 */
	public function testReadsTheIdFromSelf(): void {
		$service = $this->createMock(originalClassName: ContractSuccessorDrafter::class);
		$service->expects($this->once())
			->method('draftOnce')
			->with($this->callback(callback: static fn (array $c): bool => $c['id'] === 'k-2'))
			->willReturn(false);

		(new RenewedContractSuccessorAction(drafter: $service))->execute(
			new LifecycleActionContext(objectData: ['status' => 'renewed'], previousData: ['@self' => ['id' => 'k-2']], parameters: [], actionName: 'x')
		);
	}//end testReadsTheIdFromSelf()

	/**
	 * A draft that cannot be saved fails the action, so the transition rolls back.
	 *
	 * @return void
	 */
	public function testAFailedDraftFailsTheAction(): void {
		$service = $this->createMock(originalClassName: ContractSuccessorDrafter::class);
		$service->method('draftOnce')->willThrowException(exception: new RuntimeException(message: 'no save'));

		$this->expectException(exception: RuntimeException::class);
		(new RenewedContractSuccessorAction(drafter: $service))->execute(
			new LifecycleActionContext(objectData: ['status' => 'renewed'], previousData: ['id' => 'k-3'], parameters: [], actionName: 'x')
		);
	}//end testAFailedDraftFailsTheAction()
}//end class
