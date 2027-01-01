<?php

/**
 * Coverage tests for PortalQuoteController: the portal quote acceptance
 * endpoint's assertion, audience, refusal and failure paths.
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

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Controller\PortalQuoteController;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalQuoteAcceptance;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Tests for the portal quote acceptance endpoint.
 */
#[CoversClass(\OCA\Pipelinq\Controller\PortalQuoteController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalQuoteAcceptance::class)]
#[UsesClass(\OCA\Pipelinq\Controller\Support\PortalAssertionGate::class)]
#[UsesTrait(\OCA\Pipelinq\Controller\Support\TrimmedRequestText::class)]
#[UsesTrait(\OCA\Pipelinq\Controller\Support\RejectedTokenCount::class)]
class PortalQuoteControllerCoverageTest extends TestCase {

	/** @var PortalAssertionVerifierInterface&MockObject */
	private PortalAssertionVerifierInterface $verifier;

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $quotes;

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var IThrottler&MockObject */
	private IThrottler $throttler;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var array<string, mixed> */
	private array $params = [];

	protected function setUp(): void {
		$this->verifier  = $this->createMock(PortalAssertionVerifierInterface::class);
		$this->quotes    = $this->createMock(MainRegisterReader::class);
		$this->engine    = $this->createMock(TransitionEngine::class);
		$this->throttler = $this->createMock(IThrottler::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}

	private function controller(): PortalQuoteController {
		$request = $this->createStub(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === PortalAssertionVerifierInterface::HEADER ? 'jwt-token' : '')
		);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-05T10:15:00+00:00'));

		return new PortalQuoteController(
			$request,
			$this->verifier,
			new PortalQuoteAcceptance(quotes: $this->quotes, engine: $this->engine, time: $time),
			$this->throttler,
			$this->logger,
		);
	}

	private function client(): void {
		$this->verifier->method('verify')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['jwt-token'], $args) ?? ['audience' => 'client', 'clientId' => 'c1']));
	}

	private function fullForm(): void {
		$this->params = [
			'quote'            => ' q1 ',
			'acceptedName'     => ' Ahmed Benali ',
			'statementRead'    => true,
			'statementTerms'   => 'true',
			'statementPayment' => true,
		];
	}

	public function testAnInvalidAssertionIsUnauthorisedAndThrottled(): void {
		$this->verifier->method('verify')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt')->with('pipelinq_portal_quote', '10.0.0.1');

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'unauthorized'], $response->getData());
	}

	public function testAThrottlerFailureIsSwallowed(): void {
		$this->verifier->method('verify')->willReturn(null);
		$this->throttler->method('registerAttempt')->willThrowException(new \RuntimeException('cache down'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->accept()->getStatus());
	}

	public function testAnUnknownAudienceIsForbidden(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'employee', 'clientId' => 'c1']);
		$this->quotes->expects($this->never())->method('find');
		$this->throttler->expects($this->never())->method('registerAttempt');

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'forbidden'], $response->getData());
	}

	public function testAcceptedQuoteReturnsOkWithTrimmedInput(): void {
		$this->client();
		$this->fullForm();
		$this->quotes->expects($this->once())->method('find')->with('salesQuote', 'q1')
			->willReturn(['id' => 'q1', 'client' => 'c1', 'status' => 'sent']);
		$this->quotes->expects($this->once())->method('save')->with(
			'salesQuote',
			$this->callback(static fn (array $d): bool => $d['acceptedName'] === 'Ahmed Benali'),
			'q1'
		);

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['status' => 'accepted', 'id' => 'q1', 'acceptedAt' => '2026-12-05T10:15:00+00:00'],
			$response->getData()
		);
	}

	public function testNotFoundIsRefusedAndThrottled(): void {
		$this->client();
		$this->fullForm();
		$this->quotes->method('find')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt');

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'not_found'], $response->getData());
	}

	public function testAQuoteThatIsNotOpenIsAConflictWithoutThrottling(): void {
		$this->client();
		$this->fullForm();
		$this->quotes->method('find')->willReturn(['client' => 'c1', 'status' => 'accepted']);
		$this->throttler->expects($this->never())->method('registerAttempt');

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => 'not_open'], $response->getData());
	}

	public function testAnUntickedStatementOrNonStringNameIsIncomplete(): void {
		$this->client();
		$this->fullForm();
		$this->params['statementTerms'] = 'yes';
		$this->params['acceptedName']   = ['not', 'a', 'string'];
		$this->quotes->method('find')->willReturn(['client' => 'c1', 'status' => 'sent']);
		$this->quotes->expects($this->never())->method('save');

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(['error' => 'incomplete'], $response->getData());
	}

	public function testAStoreFailureIsLoggedAndUnavailable(): void {
		$this->client();
		$this->fullForm();
		$this->quotes->method('find')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: portal quote acceptance not saved', ['reason' => 'db down']);

		$response = $this->controller()->accept();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'unavailable'], $response->getData());
	}
}
