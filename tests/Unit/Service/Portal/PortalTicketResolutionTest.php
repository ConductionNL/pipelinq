<?php

/**
 * Tests for PortalTicketResolution.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalTicketResolution;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * An organisation resolves only its own open requests, through the lifecycle.
 */
class PortalTicketResolutionTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $tickets;

	/**
	 * The lifecycle engine.
	 *
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tickets = $this->createMock(MainRegisterReader::class);
		$this->engine  = $this->createMock(TransitionEngine::class);
	}//end setUp()

	/**
	 * The service with one stored ticket.
	 *
	 * @param array<string, mixed>|null $ticket The ticket `r-1`, or null.
	 *
	 * @return PortalTicketResolution
	 */
	private function service(?array $ticket): PortalTicketResolution {
		$this->tickets->method('find')->willReturnCallback(
			static fn (string $schemaKey, string $id): ?array => ($schemaKey === 'ticket' && $id === 'r-1') ? $ticket : null
		);
		return new PortalTicketResolution($this->tickets, $this->engine);
	}//end service()

	/**
	 * A request being handled resolves.
	 *
	 * @return void
	 */
	public function testARequestInProgressResolves(): void {
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('r-1', 'resolve', 'pipelinq');

		$result = $this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => 'in_progress'])->resolve('org-1', 'r-1');

		$this->assertSame(['status' => 'resolved', 'id' => 'r-1'], $result);
	}//end testARequestInProgressResolves()

	/**
	 * A request waiting for the customer resumes first.
	 *
	 * @return void
	 */
	public function testARequestWaitingForTheCustomerResumesFirst(): void {
		$calls = [];
		$this->engine->method('transitionAsSystem')->willReturnCallback(
			static function (string $objectId, string $action, string $app) use (&$calls): ObjectEntity {
				$calls[] = [$objectId, $action, $app];
				return new ObjectEntity();
			}
		);

		$result = $this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer'])->resolve('org-1', 'r-1');

		$this->assertSame('resolved', $result['status']);
		$this->assertSame([['r-1', 'resume', 'pipelinq'], ['r-1', 'resolve', 'pipelinq']], $calls);
	}//end testARequestWaitingForTheCustomerResumesFirst()

	/**
	 * Another organisation's request, a complaint, a missing one or no claim: not found.
	 *
	 * @return void
	 */
	public function testOnlyTheCallersOwnRequestIsFound(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$this->assertSame(['status' => 'not_found'], $this->service(['ticketType' => 'request', 'client' => 'org-2', 'status' => 'in_progress'])->resolve('org-1', 'r-1'));
		$this->assertSame(['status' => 'not_found'], $this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => 'in_progress'])->resolve('', 'r-1'));
		$this->assertSame(['status' => 'not_found'], $this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => 'in_progress'])->resolve('org-1', 'r-2'));
	}//end testOnlyTheCallersOwnRequestIsFound()

	/**
	 * A complaint is not a request.
	 *
	 * @return void
	 */
	public function testAComplaintIsNotResolvedHere(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$this->assertSame(['status' => 'not_found'], $this->service(['ticketType' => 'complaint', 'client' => 'org-1', 'status' => 'in_progress'])->resolve('org-1', 'r-1'));
	}//end testAComplaintIsNotResolvedHere()

	/**
	 * A new, resolved or closed request is not open for the client.
	 *
	 * @return void
	 */
	public function testARequestThatIsNotOpenIsRefused(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');

		foreach (['new', 'resolved', 'closed', 'completed'] as $status) {
			$this->assertSame(
				['status' => 'not_open'],
				$this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => $status])->resolve('org-1', 'r-1'),
				$status
			);
			$this->setUp();
		}
	}//end testARequestThatIsNotOpenIsRefused()
}//end class
