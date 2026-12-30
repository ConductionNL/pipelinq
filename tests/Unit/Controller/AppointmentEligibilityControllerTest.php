<?php

/**
 * Unit tests for AppointmentEligibilityController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\AppointmentEligibilityController;
use OCA\Pipelinq\Kernel\Contracts\EligibilityServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The service-resource counts read the requested services from the query, and one
 * service lists its matching resources for privileged colleagues only.
 */
#[CoversClass(\OCA\Pipelinq\Controller\AppointmentEligibilityController::class)]
class AppointmentEligibilityControllerTest extends TestCase {

	/**
	 * The controller for a privileged colleague, with this `services` parameter.
	 *
	 * @param EligibilityServiceInterface $eligibility The eligibility service.
	 * @param string                      $services    The `services` query parameter.
	 *
	 * @return AppointmentEligibilityController
	 */
	private function controller(EligibilityServiceInterface $eligibility, string $services): AppointmentEligibilityController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->with('services', '')->willReturn($services);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('crm-user');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(originalClassName: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn(true);

		return new AppointmentEligibilityController(
			request: $request,
			eligibility: $eligibility,
			userSession: $session,
			accessPolicy: $policy,
			l10n: $this->createMock(originalClassName: IL10N::class),
		);
	}//end controller()

	/**
	 * Comma-separated ids are trimmed and empty entries dropped.
	 *
	 * @return void
	 */
	public function testTheRequestedServicesAreTrimmedAndBlanksDropped(): void {
		$eligibility = $this->createMock(originalClassName: EligibilityServiceInterface::class);
		$eligibility->expects($this->once())->method('matchingResourceCounts')
			->with(['svc-1', 'svc-2'])->willReturn(['svc-1' => 2, 'svc-2' => 0]);

		$response = $this->controller(eligibility: $eligibility, services: ' svc-1 ,, ,svc-2')->eligibleResourceCounts();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['counts' => ['svc-1' => 2, 'svc-2' => 0]], actual: $response->getData());
	}//end testTheRequestedServicesAreTrimmedAndBlanksDropped()

	/**
	 * Without a `services` parameter every service is counted.
	 *
	 * @return void
	 */
	public function testWithoutServicesEveryServiceIsCounted(): void {
		$eligibility = $this->createMock(originalClassName: EligibilityServiceInterface::class);
		$eligibility->expects($this->once())->method('matchingResourceCounts')->with([])->willReturn([]);

		$response = $this->controller(eligibility: $eligibility, services: '')->eligibleResourceCounts();

		$this->assertSame(expected: ['counts' => []], actual: $response->getData());
	}//end testWithoutServicesEveryServiceIsCounted()

	/**
	 * A privileged colleague gets the resources the service matches for the id in the path.
	 *
	 * @return void
	 */
	public function testAPrivilegedColleagueGetsTheResourcesOfOneService(): void {
		$eligibility = $this->createMock(originalClassName: EligibilityServiceInterface::class);
		$eligibility->expects($this->once())->method('getMatchingResources')
			->with(serviceId: 'svc-1')->willReturn([['id' => 'res-1']]);

		$response = $this->controller(eligibility: $eligibility, services: '')->eligibleResources(id: 'svc-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['resources' => [['id' => 'res-1']]], actual: $response->getData());
	}//end testAPrivilegedColleagueGetsTheResourcesOfOneService()

	/**
	 * A colleague who is not privileged is refused and the service is not asked.
	 *
	 * @return void
	 */
	public function testAColleagueWithoutPrivilegeIsRefusedTheResourcesOfOneService(): void {
		$eligibility = $this->createMock(originalClassName: EligibilityServiceInterface::class);
		$eligibility->expects($this->never())->method('getMatchingResources');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('outsider');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(originalClassName: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn(false);
		$controller = new AppointmentEligibilityController(
			request: $this->createMock(originalClassName: IRequest::class),
			eligibility: $eligibility,
			userSession: $session,
			accessPolicy: $policy,
			l10n: $this->createMock(originalClassName: IL10N::class),
		);

		$response = $controller->eligibleResources(id: 'svc-1');

		$this->assertSame(expected: 403, actual: $response->getStatus());
	}//end testAColleagueWithoutPrivilegeIsRefusedTheResourcesOfOneService()
}//end class
