<?php

/**
 * Unit tests for the VerifiesEndpointAssertion trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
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

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\VerifiesEndpointAssertion;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\TestCase;

/**
 * A controller using the trait reads the portal claims with its own audiences and throttle action.
 *
 * @spec exclude shared plumbing of the portal controllers, no spec surface of its own.
 */
final class VerifiesEndpointAssertionTest extends TestCase {

	/**
	 * A controller-like host using the trait.
	 *
	 * @param array|null $claims    What the verifier answers.
	 * @param IThrottler $throttler The throttler.
	 *
	 * @return object The host, with `claims()`.
	 */
	private function host(?array $claims, IThrottler $throttler): object {
		$verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('203.0.113.9');

		return new class($verifier, $throttler, $request) {
			use VerifiesEndpointAssertion;

			private const AUDIENCES = ['client-portal'];

			private const THROTTLE_ACTION = 'pipelinq-portal-test';

			public function __construct(
				private PortalAssertionVerifierInterface $verifier,
				private IThrottler $throttler,
				private IRequest $request,
			) {
			}

			public function claims(): array|JSONResponse {
				return $this->requirePortalClaims();
			}
		};
	}//end host()

	/**
	 * Claims for one of the host's audiences come back as they are.
	 *
	 * @return void
	 */
	public function testClaimsForTheHostsAudienceComeBack(): void {
		$claims = ['audience' => 'client-portal', 'clientId' => 'c-1'];
		$host   = $this->host(claims: $claims, throttler: $this->createMock(IThrottler::class));

		$this->assertSame($claims, $host->claims());
	}//end testClaimsForTheHostsAudienceComeBack()

	/**
	 * Claims for another audience are forbidden.
	 *
	 * @return void
	 */
	public function testOtherAudienceIsForbidden(): void {
		$host   = $this->host(claims: ['audience' => 'supplier-portal'], throttler: $this->createMock(IThrottler::class));
		$answer = $host->claims();

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(403, $answer->getStatus());
	}//end testOtherAudienceIsForbidden()

	/**
	 * A missing or invalid assertion is unauthorised and counts against the host's throttle action.
	 *
	 * @return void
	 */
	public function testInvalidAssertionIsThrottledUnderTheHostsAction(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())
			->method('registerAttempt')
			->with('pipelinq-portal-test', '203.0.113.9');
		$answer = $this->host(claims: null, throttler: $throttler)->claims();

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(401, $answer->getStatus());
	}//end testInvalidAssertionIsThrottledUnderTheHostsAction()
}//end class
