<?php

/**
 * Unit tests for EndpointQuoteSigningController.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Controller\EndpointQuoteSigningController;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointQuoteSigning;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The sign, decline and viewDocument receivers: the assertion gate and the answers.
 */
class EndpointQuoteSigningControllerTest extends TestCase {

	/** @var PortalAssertionVerifierInterface&MockObject */
	private PortalAssertionVerifierInterface $verifier;

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $quotes;

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var QuoteSigningDocument&MockObject */
	private QuoteSigningDocument $document;

	/** @var IThrottler&MockObject */
	private IThrottler $throttler;

	/**
	 * The request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->verifier  = $this->createMock(PortalAssertionVerifierInterface::class);
		$this->quotes    = $this->createMock(MainRegisterReader::class);
		$this->engine    = $this->createMock(TransitionEngine::class);
		$this->document  = $this->createMock(QuoteSigningDocument::class);
		$this->throttler = $this->createMock(IThrottler::class);
	}//end setUp()

	/**
	 * The controller over a request that carries the assertion header.
	 *
	 * @return EndpointQuoteSigningController
	 */
	private function controller(): EndpointQuoteSigningController {
		$request = $this->createStub(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === PortalAssertionVerifierInterface::HEADER ? 'jwt-token' : '')
		);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-23T11:00:00+00:00'));

		return new EndpointQuoteSigningController(
			$request,
			$this->verifier,
			new EndpointQuoteSigning(
				quotes: $this->quotes,
				engine: $this->engine,
				document: $this->document,
				time: $time,
				logger: $this->createMock(LoggerInterface::class)
			),
			$this->throttler,
		);
	}//end controller()

	/**
	 * A verified client assertion for client c1, subject s1.
	 *
	 * @return void
	 */
	private function client(): void {
		$this->verifier->method('verify')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['jwt-token'], array_slice($args, 0, count(['jwt-token']))) ?? ['audience' => 'client', 'clientId' => 'c1', 'sub' => 's1']));
	}//end client()

	/**
	 * Without a valid assertion nothing is read and the call is throttled.
	 *
	 * @return void
	 */
	public function testAnInvalidAssertionIsUnauthorised(): void {
		$this->verifier->method('verify')->willReturn(null);
		$this->quotes->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->sign()->getStatus());
	}//end testAnInvalidAssertionIsUnauthorised()

	/**
	 * The customer audience accepts with acceptQuote, not here.
	 *
	 * @return void
	 */
	public function testTheCustomerAudienceIsForbidden(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'customer', 'clientId' => 'c1']);
		$this->quotes->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->decline()->getStatus());
	}//end testTheCustomerAudienceIsForbidden()

	/**
	 * Signing with the consent answers 200, signed by the assertion's subject.
	 *
	 * @return void
	 */
	public function testSigningWithConsentIsOk(): void {
		$this->client();
		$this->params = ['quote' => ' q1 ', 'consent' => 'true', 'signedBy' => 'forged'];
		$this->quotes->method('find')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['salesQuote', 'q1'], array_slice($args, 0, count(['salesQuote', 'q1']))) ?? ['id' => 'q1', 'client' => 'c1', 'status' => 'sent']));
		$this->quotes->expects($this->once())->method('save')->with(
			'salesQuote',
			$this->callback(static fn (array $data): bool => $data['signedBy'] === 's1'),
			'q1'
		);

		$response = $this->controller()->sign();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('signed', $response->getData()['status']);
	}//end testSigningWithConsentIsOk()

	/**
	 * The refusals map to 422, 409 and 404; a foreign quote is throttled.
	 *
	 * @return void
	 */
	public function testRefusalsMapToTheirStatus(): void {
		$this->client();
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c1', 'status' => 'sent']],
				['salesQuote', 'q2', ['id' => 'q2', 'client' => 'c1', 'status' => 'rejected']],
				['salesQuote', 'q3', ['id' => 'q3', 'client' => 'c9', 'status' => 'sent']],
			]
		);
		$this->throttler->expects($this->once())->method('registerAttempt')->with('pipelinq_portal_quote', '10.0.0.1');

		$this->params = ['quote' => 'q1', 'reason' => ' '];
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller()->decline()->getStatus());
		$this->params = ['quote' => 'q2', 'consent' => true];
		$this->assertSame(Http::STATUS_CONFLICT, $this->controller()->sign()->getStatus());
		$this->params = ['quote' => 'q3'];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->document()->getStatus());
	}//end testRefusalsMapToTheirStatus()

	/**
	 * A failing store answers 503 without leaking the reason.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsUnavailable(): void {
		$this->client();
		$this->params = ['quote' => 'q1'];
		$this->quotes->method('find')->willThrowException(new RuntimeException('db down'));

		$response = $this->controller()->document();
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'unavailable'], $response->getData());
	}//end testAFailingStoreIsUnavailable()
}//end class
