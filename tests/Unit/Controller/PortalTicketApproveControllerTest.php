<?php

/**
 * Unit tests for EndpointOwnTicketController::approve.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Pipelinq\Controller\EndpointOwnTicketController;
use OCA\Pipelinq\Controller\Support\EndpointOwnTicketAction;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointTicketApproval;
use OCA\Pipelinq\Service\Endpoint\EndpointTicketResolution;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for the endpoint that approves an organisation's own request that waits for it.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
class PortalTicketApproveControllerTest extends TestCase {

	/**
	 * The ticket reader.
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
		$this->tickets = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->engine  = $this->createMock(originalClassName: TransitionEngine::class);
	}//end setUp()

	/**
	 * The controller for a contact of `org-1` approving request `r-1`, stored as given.
	 *
	 * @param array<string, mixed> $ticket The stored ticket `r-1`.
	 *
	 * @return EndpointOwnTicketController
	 */
	private function controller(array $ticket): EndpointOwnTicketController {
		$this->tickets->method('find')->willReturnMap(
			[
				['ticket', 'r-1', $ticket],
			]
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn('jwt-token');
		$request->method('getParam')->willReturnMap(
			[
				['request', null, 'r-1'],
			]
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$verifier = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn(['audience' => 'client', 'clientId' => 'org-1']);

		return new EndpointOwnTicketController(
			request: $request,
			action: new EndpointOwnTicketAction(
				request: $request,
				verifier: $verifier,
				throttler: $this->createMock(originalClassName: IThrottler::class),
				logger: new NullLogger()
			),
			resolution: new EndpointTicketResolution(tickets: $this->tickets, engine: $this->engine),
			approval: new EndpointTicketApproval(tickets: $this->tickets, engine: $this->engine, time: $this->createMock(originalClassName: ITimeFactory::class))
		);
	}//end controller()

	/**
	 * Scenario: Another organisation's ticket is not approved. A contact of
	 * `org-1` approving a request of `org-2` gets 404 and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testAnotherOrganisationsTicketIsNotFound(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');
		$this->tickets->expects($this->never())->method('save');

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-2', 'status' => 'awaiting_customer'])->approve();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testAnotherOrganisationsTicketIsNotFound()

	/**
	 * Scenario: A ticket that does not wait for the customer. A request of the
	 * caller's own organisation in progress answers 409, nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testARequestInProgressIsAConflict(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');
		$this->tickets->expects($this->never())->method('save');

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'in_progress'])->approve();

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_open'], actual: $response->getData());
	}//end testARequestInProgressIsAConflict()
	/**
	 * Scenario: A contact approves a ticket that waits for them. The endpoint
	 * answers 200, files the approval and resumes the ticket.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testAWaitingRequestIsApproved(): void {
		$this->tickets->expects($this->once())->method('save')->willReturn(['id' => 'm-1']);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('r-1', 'resume', 'pipelinq');

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer'])->approve();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'approved', actual: $response->getData()['status']);
		$this->assertSame(expected: 'r-1', actual: $response->getData()['id']);
	}//end testAWaitingRequestIsApproved()
}//end class
