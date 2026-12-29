<?php

/**
 * Unit tests for the shared run of an organisation's own request action.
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
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\PortalOwnTicketAction;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The paths of PortalOwnTicketAction the controller tests do not reach: a
 * refused caller, a step that fails, a request id that is no text and a
 * throttle that fails while counting a refusal.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
#[CoversClass(\OCA\Pipelinq\Controller\Support\PortalOwnTicketAction::class)]
#[UsesClass(\OCA\Pipelinq\Controller\Support\PortalAssertionGate::class)]
class PortalOwnTicketActionTest extends TestCase {

	/**
	 * The brute-force throttle.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler $throttler;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The action for one request.
	 *
	 * @param array<string, mixed>|null $claims What the verifier answers.
	 * @param mixed                     $sent   The posted `request` parameter.
	 *
	 * @return PortalOwnTicketAction
	 */
	private function action(?array $claims, mixed $sent='r-1'): PortalOwnTicketAction {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturn('jwt-token');
		$request->method('getParam')->willReturnMap([['request', null, $sent]]);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$verifier = $this->createMock(originalClassName: PortalAssertionVerifierInterface::class);
		$verifier->method('verify')->willReturn($claims);

		return new PortalOwnTicketAction(request: $request, verifier: $verifier, throttler: $this->throttler, logger: $this->logger);
	}//end action()

	/**
	 * A caller without a valid assertion is refused before the step runs.
	 *
	 * @return void
	 */
	public function testARefusedCallerNeverReachesTheStep(): void {
		$ran      = false;
		$response = $this->action(claims: null)->run(
			action: 'approve',
			step: static function () use (&$ran): array {
				$ran = true;
				return ['status' => 'approved'];
			}
		);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertFalse(condition: $ran);
	}//end testARefusedCallerNeverReachesTheStep()

	/**
	 * A step that fails answers 503 and logs why, in the action's own words.
	 *
	 * @return void
	 */
	public function testAFailingStepIsUnavailable(): void {
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: portal request not resolved', ['reason' => 'store down']);

		$response = $this->action(claims: ['audience' => 'client', 'clientId' => 'org-1'])->run(
			action: 'resolve',
			step: static function (): array {
				throw new RuntimeException('store down');
			}
		);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unavailable'], actual: $response->getData());
	}//end testAFailingStepIsUnavailable()

	/**
	 * A request id that is no text reaches the step as empty; the client comes
	 * from the assertion.
	 *
	 * @return void
	 */
	public function testARequestIdThatIsNoTextIsEmpty(): void {
		$seen     = [];
		$response = $this->action(claims: ['audience' => 'client', 'clientId' => 'org-1'], sent: ['r-1'])->run(
			action: 'approve',
			step: static function (string $client, string $request) use (&$seen): array {
				$seen = [$client, $request];
				return ['status' => 'approved', 'id' => $request];
			}
		);

		$this->assertSame(expected: ['org-1', ''], actual: $seen);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testARequestIdThatIsNoTextIsEmpty()

	/**
	 * The portal subject reference of the assertion reaches the step as its third argument,
	 * and as empty when the assertion carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	public function testTheSubjectReferenceReachesTheStep(): void {
		$seen = [];
		$step = static function (string $client, string $request, string $subject) use (&$seen): array {
			$seen[] = $subject;
			return ['status' => 'approved', 'id' => $request];
		};

		$this->action(claims: ['audience' => 'client', 'clientId' => 'org-1', 'sub' => 'sub-fatima'])->run(action: 'approve', step: $step);
		$this->action(claims: ['audience' => 'client', 'clientId' => 'org-1'])->run(action: 'approve', step: $step);

		$this->assertSame(expected: ['sub-fatima', ''], actual: $seen);
	}//end testTheSubjectReferenceReachesTheStep()

	/**
	 * A not-found refusal stays 404 when the throttle fails to count it.
	 *
	 * @return void
	 */
	public function testANotFoundStandsWhenTheThrottleFails(): void {
		$this->throttler->expects($this->once())->method('registerAttempt')
			->with(PortalOwnTicketAction::THROTTLE_APPROVE, '10.0.0.1')
			->willThrowException(new RuntimeException('cache down'));

		$response = $this->action(claims: ['audience' => 'client', 'clientId' => 'org-1'])->run(
			action: 'approve',
			step: static fn (): array => ['status' => 'not_found']
		);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
	}//end testANotFoundStandsWhenTheThrottleFails()
}//end class
