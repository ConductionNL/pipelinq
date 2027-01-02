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
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\AnalyticsService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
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
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(type: IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $member, string $group): bool => ($member === $uid && in_array($group, $groups, true) === true)
		);
		$groupManager->method('isAdmin')->willReturnCallback(
			static fn (string $member): bool => ($member === $uid && in_array('admin', $groups, true) === true)
		);

		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				ObjectOwnerAccessPolicy::CRM_GROUP_KEY => $crmGroup,
				default => $default,
			}
		);

		$request = $this->createMock(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);

		$analytics = $this->createMock(type: AnalyticsService::class);
		$analytics->expects($this->exactly(count: $overviewCalls))->method('getOverview')->willReturn(['kpis' => ['openLeads' => 4]]);

		$controller = new AnalyticsController(
			request: $request,
			analyticsService: $analytics,
			logger: $this->createMock(type: LoggerInterface::class),
		);

		// As a request runs it: the CRM privilege middleware first, with the real check and policy.
		$check = new CrmPrivilegeCheck(userSession: $session, policy: new ObjectOwnerAccessPolicy(groupManager: $groupManager, appConfig: $appConfig));
		$middleware = new CrmPrivilegeMiddleware(check: $check, l10n: $this->createStub(type: IL10N::class));
		try {
			$middleware->beforeController($controller, 'overview');
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, 'overview', $refused);
		}

		return $controller->overview();
	}//end overviewFor()
}//end class
