<?php

/**
 * Tests for PortalTicketResolveController: the portal assertion, its audience,
 * the throttled refusals and the resolved answer.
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
 * @link https://pipelinq.nl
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
use Psr\Log\LoggerInterface;

/**
 * An organisation marks its own request as resolved from the portal.
 *
 * @covers \OCA\Pipelinq\Controller\PortalTicketResolveController
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
class PortalTicketResolveControllerTest extends TestCase {

	/** @var PortalAssertionVerifierInterface&MockObject */
	private PortalAssertionVerifierInterface $verifier;

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $tickets;

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var IThrottler&MockObject */
	private IThrottler $throttler;

	protected function setUp(): void {
		$this->verifier  = $this->createMock(PortalAssertionVerifierInterface::class);
		$this->tickets   = $this->createMock(MainRegisterReader::class);
		$this->engine    = $this->createMock(TransitionEngine::class);
		$this->throttler = $this->createMock(IThrottler::class);
	}//end setUp()

	/**
	 * The controller, asked to resolve request `r-1`.
	 *
	 * @return PortalTicketResolveController
	 */
	private function controller(): PortalTicketResolveController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === PortalAssertionVerifierInterface::HEADER ? 'jwt-token' : '')
		);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'request' ? ' r-1 ' : $default)
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		return new PortalTicketResolveController(
			$request,
			$this->verifier,
			new PortalTicketResolution(tickets: $this->tickets, engine: $this->engine),
			$this->throttler,
			$this->createMock(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * Without a valid assertion the call is unauthorised and counted by the throttler.
	 *
	 * @return void
	 */
	public function testAnInvalidAssertionIsUnauthorisedAndThrottled(): void {
		$this->verifier->method('verify')->with('jwt-token')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt')->with('pipelinq_portal_request_resolve', '10.0.0.1');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$response = $this->controller()->resolve();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'unauthorized'], $response->getData());
	}//end testAnInvalidAssertionIsUnauthorisedAndThrottled()

	/**
	 * Only the organisation (client) audience may resolve; a citizen or a customer is forbidden.
	 *
	 * @return void
	 */
	public function testOnlyTheClientAudienceMayResolve(): void {
		$this->verifier->method('verify')->willReturnOnConsecutiveCalls(
			['audience' => 'citizen', 'clientId' => 'c-1'],
			['audience' => 'customer', 'clientId' => 'c-1']
		);
		$this->throttler->expects($this->never())->method('registerAttempt');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->resolve()->getStatus());
		$this->assertSame(['error' => 'forbidden'], $this->controller()->resolve()->getData());
	}//end testOnlyTheClientAudienceMayResolve()

	/**
	 * The client's own open request is resolved, read by the trimmed id.
	 *
	 * @return void
	 */
	public function testTheClientsOwnRequestIsResolved(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'client', 'clientId' => 'c-1']);
		$this->tickets->method('find')->with('ticket', 'r-1')->willReturn(['ticketType' => 'request', 'client' => 'c-1', 'status' => 'in_progress']);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('r-1', 'resolve', 'pipelinq');

		$response = $this->controller()->resolve();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'resolved', 'id' => 'r-1'], $response->getData());
	}//end testTheClientsOwnRequestIsResolved()

	/**
	 * Another organisation's request is not found, and that attempt is throttled.
	 *
	 * @return void
	 */
	public function testAnotherOrganisationsRequestIsNotFoundAndThrottled(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'client', 'clientId' => 'c-2']);
		$this->tickets->method('find')->willReturn(['ticketType' => 'request', 'client' => 'c-1', 'status' => 'new']);
		$this->throttler->expects($this->once())->method('registerAttempt');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$response = $this->controller()->resolve();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'not_found'], $response->getData());
	}//end testAnotherOrganisationsRequestIsNotFoundAndThrottled()
}//end class
