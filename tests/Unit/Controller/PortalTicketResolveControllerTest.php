<?php

/**
 * Unit tests for PortalTicketResolveController.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Controller\PortalTicketResolveController;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalTicketResolution;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for the endpoint that resolves an organisation's own request.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
class PortalTicketResolveControllerTest extends TestCase {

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
	 * The brute-force throttle.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler $throttler;

	/**
	 * The `request` parameter the caller sends.
	 *
	 * @var mixed
	 */
	private mixed $sent = 'r-1';

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tickets = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->engine  = $this->createMock(originalClassName: TransitionEngine::class);
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
	}//end setUp()

	/**
	 * The controller for a contact of `org-1` resolving request `r-1`, stored as given.
	 *
	 * @param array<string, mixed> $ticket The stored ticket `r-1`.
	 *
	 * @return PortalTicketResolveController
	 */
	private function controller(array $ticket): PortalTicketResolveController {
		$this->tickets->method('find')->willReturnMap(
			[
				['ticket', 'r-1', $ticket],
			]
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn('jwt-token');
		$request->method('getParam')->willReturnMap(
			[
				['request', null, $this->sent],
			]
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$verifier = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn(['audience' => 'client', 'clientId' => 'org-1']);

		return new PortalTicketResolveController(
			request: $request,
			verifier: $verifier,
			resolution: new PortalTicketResolution(tickets: $this->tickets, engine: $this->engine),
			throttler: $this->throttler,
			logger: new NullLogger()
		);
	}//end controller()

	/**
	 * Scenario: Another organisation's ticket. A contact of `org-1` resolving a
	 * request of `org-2` gets 404 and no transition runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	public function testAnotherOrganisationsTicketIsNotFound(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-2', 'status' => 'in_progress'])->resolve();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testAnotherOrganisationsTicketIsNotFound()

	/**
	 * A request of the caller's own organisation that is not open answers 409, no transition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	public function testANewRequestIsAConflict(): void {
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'new'])->resolve();

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
	}//end testANewRequestIsAConflict()
	/**
	 * A request that is not the caller's counts as a rejected attempt for the brute-force throttle.
	 *
	 * @return void
	 */
	public function testANotFoundRequestIsCountedByTheThrottle(): void {
		$this->throttler->expects($this->once())->method('registerAttempt')->with('pipelinq_portal_request_resolve', '10.0.0.1');

		$this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-2', 'status' => 'in_progress'])->resolve();
	}//end testANotFoundRequestIsCountedByTheThrottle()

	/**
	 * A request of the caller's own that is not open is not counted as an attempt.
	 *
	 * @return void
	 */
	public function testAConflictIsNotCountedByTheThrottle(): void {
		$this->throttler->expects($this->never())->method('registerAttempt');

		$this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'new'])->resolve();
	}//end testAConflictIsNotCountedByTheThrottle()

	/**
	 * The request id is read without surrounding spaces.
	 *
	 * @return void
	 */
	public function testTheRequestIdIsTrimmed(): void {
		$this->sent = ' r-1 ';

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'new'])->resolve();

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
	}//end testTheRequestIdIsTrimmed()

	/**
	 * A request id that is not a string names no request.
	 *
	 * @return void
	 */
	public function testANonStringRequestIdIsNotFound(): void {
		$this->sent = ['r-1'];

		$response = $this->controller(ticket: ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'new'])->resolve();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testANonStringRequestIdIsNotFound()

	/**
	 * When the request cannot be read the endpoint answers 503, without detail.
	 *
	 * @return void
	 */
	public function testAFailingReadIsUnavailable(): void {
		$this->tickets->method('find')->willThrowException(new \RuntimeException('database down'));

		$response = $this->controller(ticket: [])->resolve();

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unavailable'], actual: $response->getData());
	}//end testAFailingReadIsUnavailable()
}//end class
