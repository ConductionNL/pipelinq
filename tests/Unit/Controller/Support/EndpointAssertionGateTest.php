<?php

/**
 * EndpointAssertionGate: a missing assertion is refused even when throttling fails.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\EndpointAssertionGate;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The gate over a verifier that accepts nothing and a throttler that fails.
 */
#[CoversClass(\OCA\Pipelinq\Controller\Support\EndpointAssertionGate::class)]
class EndpointAssertionGateTest extends TestCase {

	/**
	 * A failing throttler does not turn the 401 into an error.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerKeepsTheRefusal(): void {
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn(null);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')
			->with('portal-message', '203.0.113.9')
			->willThrowException(new RuntimeException('database locked'));
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.9');

		$result = (new EndpointAssertionGate(verifier: $verifier, throttler: $throttler))
			->claims(request: $request, audiences: ['client'], throttle: 'portal-message');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(401, $result->getStatus());
		$this->assertSame(['error' => 'unauthorized'], $result->getData());
	}//end testAFailingThrottlerKeepsTheRefusal()
}//end class
