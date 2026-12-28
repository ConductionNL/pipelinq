<?php

/**
 * Unit test for EndpointQuoteController: another client's quote stays out of reach.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Controller\EndpointQuoteController;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointQuoteAcceptance;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The quote receiver refuses a quote of another client with 404 and writes nothing.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
class PortalQuoteForeignClientTest extends TestCase {

	/**
	 * Scenario: Another client's quote stays out of reach.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public function testAnotherClientsQuoteIsNotFoundAndNothingIsWritten(): void {
		$params  = [
			'quote'            => 'q1',
			'acceptedName'     => 'Ahmed Benali',
			'statementRead'    => true,
			'statementTerms'   => true,
			'statementPayment' => true,
		];
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn('jwt-token');
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$verifier = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn(['audience' => 'client', 'clientId' => 'client-ahmed']);

		$quotes = $this->createMock(originalClassName: MainRegisterReader::class);
		$quotes->method('find')->willReturn(['id' => 'q1', 'client' => 'client-other', 'status' => 'sent']);
		$quotes->expects($this->never())->method('save');

		$engine = $this->createMock(originalClassName: TransitionEngine::class);
		$engine->expects($this->never())->method('transitionAsSystem');

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-05T10:15:00+00:00'));

		$controller = new EndpointQuoteController(
			request: $request,
			verifier: $verifier,
			acceptance: new EndpointQuoteAcceptance(quotes: $quotes, engine: $engine, time: $time),
			throttler: $this->createMock(originalClassName: IThrottler::class),
			logger: new NullLogger(),
		);

		$response = $controller->accept();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testAnotherClientsQuoteIsNotFoundAndNothingIsWritten()
}//end class
