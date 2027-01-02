<?php

/**
 * Tests for BlastPerformanceController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\BlastPerformanceController;
use OCA\Pipelinq\Controller\CrmCallerGate;
use OCA\Pipelinq\Kernel\Contracts\BlastPerformanceOverviewInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The endpoint answers the overview for a CRM user and refuses everyone else.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
class BlastPerformanceControllerTest extends TestCase {
	/**
	 * The periods the overview was asked for.
	 *
	 * @var list<array{0: string|null, 1: string|null}>
	 */
	private array $asked = [];

	/**
	 * Build the controller for a caller.
	 *
	 * @param bool $signedIn   Whether a user is signed in.
	 * @param bool $privileged Whether the user has the CRM capability.
	 *
	 * @return BlastPerformanceController
	 */
	private function controllerFor(bool $signedIn, bool $privileged, string $days='0'): BlastPerformanceController {
		$session = $this->createStub(IUserSession::class);
		$user    = null;
		if ($signedIn === true) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn('marketer');
		}

		$session->method('getUser')->willReturn($user);

		$policy = $this->createStub(ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);
		$policy->method('mayAccess')->willReturn($privileged);

		$overview = $this->createStub(BlastPerformanceOverviewInterface::class);
		$overview->method('forPeriod')->willReturnCallback(
			function (?string $from, ?string $to): array {
				$this->asked[] = [$from, $to];
				return ['overview' => [['id' => 'b-1']], 'abTests' => [], 'attribution' => ['dealCount' => 0]];
			}
		);

		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturn($days);

		return new BlastPerformanceController($request, $overview, new CrmCallerGate(userSession: $session, policy: $policy));
	}//end controllerFor()

	/**
	 * A CRM user gets the overview of the period asked for.
	 *
	 * @return void
	 */
	public function testACrmUserGetsTheOverviewOfThePeriod(): void {
		$response = $this->controllerFor(signedIn: true, privileged: true)->overview('2026-03-01', '2026-03-31');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['id' => 'b-1']], $response->getData()['overview']);
		$this->assertSame([['2026-03-01', '2026-03-31']], $this->asked);
	}//end testACrmUserGetsTheOverviewOfThePeriod()

	/**
	 * A period given as days back starts that many days ago and stays open at the end.
	 *
	 * @return void
	 */
	public function testDaysBackBecomeTheStartOfThePeriod(): void {
		$this->controllerFor(signedIn: true, privileged: true, days: '30')->overview(null, null);

		$this->assertSame([[gmdate('Y-m-d', (time() - (30 * 86400))), null]], $this->asked);
	}//end testDaysBackBecomeTheStartOfThePeriod()

	/**
	 * An explicit start wins over days back, and zero days is an open period.
	 *
	 * @return void
	 */
	public function testAnExplicitStartWinsAndZeroDaysIsOpen(): void {
		$this->controllerFor(signedIn: true, privileged: true, days: '30')->overview('2026-03-01', null);
		$this->controllerFor(signedIn: true, privileged: true, days: '0')->overview(null, null);

		$this->assertSame([['2026-03-01', null], [null, null]], $this->asked);
	}//end testAnExplicitStartWinsAndZeroDaysIsOpen()

	/**
	 * Without a session the answer is 401 and nothing is counted.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$response = $this->controllerFor(signedIn: false, privileged: false)->overview();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame([], $this->asked);
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * A user without the CRM capability gets 403 and nothing is counted.
	 *
	 * @return void
	 */
	public function testAUserWithoutTheCrmCapabilityIsRefused(): void {
		$response = $this->controllerFor(signedIn: true, privileged: false)->overview();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame([], $this->asked);
	}//end testAUserWithoutTheCrmCapabilityIsRefused()
}//end class
