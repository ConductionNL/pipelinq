<?php

/**
 * Scenario tests for the CRM access groups on the analytics overview.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/crm-access-groups/spec.md#requirement-company-wide-crm-surfaces-shall-be-limited-to-privileged-users
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\AnalyticsController;
use OCA\Pipelinq\Kernel\Contracts\Customer360ReportServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\AnalyticsService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the real AnalyticsController, CrmPrivilegeCheck and
 * ObjectOwnerAccessPolicy; only the group memberships, the crm_group setting
 * and the analytics figures are stand-ins.
 */
class CrmAccessGroupsScenarioTest extends TestCase {

	/**
	 * A member of the built-in sales group gets the overview.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-company-wide-crm-surfaces-shall-be-limited-to-privileged-users
	 */
	public function testASalesColleagueOpensTheAnalytics(): void {
		$response = $this->overviewFor(uid: 'sanne', groups: ['sales'], crmGroup: '', overviewCalls: 1);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['kpis' => ['openLeads' => 4]], actual: $response->getData());
	}//end testASalesColleagueOpensTheAnalytics()

	/**
	 * A colleague in neither admin, sales nor the configured crm_group gets
	 * 403 and the figures are never read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-company-wide-crm-surfaces-shall-be-limited-to-privileged-users
	 */
	public function testAColleagueOutsideTheCrmGroupsIsRefused(): void {
		$response = $this->overviewFor(uid: 'piet', groups: ['finance'], crmGroup: 'klantcontact', overviewCalls: 0);

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Forbidden'], actual: $response->getData());
	}//end testAColleagueOutsideTheCrmGroupsIsRefused()

	/**
	 * With crm_group set to klantcontact its members get the overview, and
	 * admin and sales members still do.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-company-wide-crm-surfaces-shall-be-limited-to-privileged-users
	 */
	public function testADeploymentNamesItsOwnCrmGroup(): void {
		foreach (['klantcontact', 'admin', 'sales'] as $group) {
			$response = $this->overviewFor(uid: 'user-' . $group, groups: [$group], crmGroup: 'klantcontact', overviewCalls: 1);
			$this->assertSame(expected: 200, actual: $response->getStatus(), message: $group);
		}
	}//end testADeploymentNamesItsOwnCrmGroup()

	/**
	 * GET the analytics overview as the given user.
	 *
	 * @param string             $uid           The session user.
	 * @param array<int, string> $groups        The user's groups.
	 * @param string             $crmGroup      The crm_group app config value.
	 * @param int                $overviewCalls How often the figures must be read.
	 *
	 * @return \OCP\AppFramework\Http\JSONResponse The answer.
	 */
	private function overviewFor(string $uid, array $groups, string $crmGroup, int $overviewCalls): \OCP\AppFramework\Http\JSONResponse {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $member, string $group): bool => ($member === $uid && in_array($group, $groups, true) === true)
		);
		$groupManager->method('isAdmin')->willReturnCallback(
			static fn (string $member): bool => ($member === $uid && in_array('admin', $groups, true) === true)
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				ObjectOwnerAccessPolicy::CRM_GROUP_KEY => $crmGroup,
				default => $default,
			}
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);

		$analytics = $this->createMock(originalClassName: AnalyticsService::class);
		$customer360 = $this->createMock(originalClassName: Customer360ReportServiceInterface::class);
		$customer360->expects($this->exactly(count: $overviewCalls))->method('overview')->willReturn(['kpis' => ['openLeads' => 4]]);

		$controller = new AnalyticsController(
			request: $request,
			analyticsService: $analytics,
			customer360: $customer360,
			privilege: new CrmPrivilegeCheck(userSession: $session, policy: new ObjectOwnerAccessPolicy(groupManager: $groupManager, appConfig: $appConfig)),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		return $controller->overview();
	}//end overviewFor()
}//end class
