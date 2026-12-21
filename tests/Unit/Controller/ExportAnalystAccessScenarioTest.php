<?php

/**
 * Scenario tests for the export-analyst group on the BI export endpoints.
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
 * @spec openspec/specs/crm-access-groups/spec.md#requirement-export-configuration-shall-be-limited-to-export-analysts
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ExportJobController;
use OCA\Pipelinq\Controller\ExportRunController;
use OCA\Pipelinq\Kernel\Contracts\ExportDestinationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportJobServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportRunServiceInterface;
use OCA\Pipelinq\Service\Export\ExportAccessPolicy;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the real export controllers, ExportAdminGate and ExportAccessPolicy;
 * only the group memberships, the export_analyst_group setting and the export
 * services are stand-ins.
 */
class ExportAnalystAccessScenarioTest extends TestCase {

	/**
	 * With export_analyst_group set to bi, a member of bi who is no admin
	 * saves an export job and it is accepted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-export-configuration-shall-be-limited-to-export-analysts
	 */
	public function testAnAnalystConfiguresAnExport(): void {
		$jobs = $this->createMock(originalClassName: ExportJobServiceInterface::class);
		$jobs->expects($this->once())->method('createJob')
			->with(['name' => 'Nightly clients'], 'bea')
			->willReturn(['id' => 'job-1', 'name' => 'Nightly clients']);

		$controller = new ExportJobController(
			request: $this->request(body: ['name' => 'Nightly clients', '_route' => 'x']),
			jobs: $jobs,
			destinations: $this->createMock(originalClassName: ExportDestinationServiceInterface::class),
			policy: $this->policy(uid: 'bea', groups: ['bi'], analystGroup: 'bi'),
			userSession: $this->session(uid: 'bea'),
			l10n: $this->l10n(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$response = $controller->createJob();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['job' => ['id' => 'job-1', 'name' => 'Nightly clients']], actual: $response->getData());
	}//end testAnAnalystConfiguresAnExport()

	/**
	 * The same member of bi is refused once no analyst group is set: the
	 * group alone grants the access.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-export-configuration-shall-be-limited-to-export-analysts
	 */
	public function testAMemberOfAnUnnamedGroupCannotConfigureAnExport(): void {
		$jobs = $this->createMock(originalClassName: ExportJobServiceInterface::class);
		$jobs->expects($this->never())->method('createJob');

		$controller = new ExportJobController(
			request: $this->request(body: ['name' => 'Nightly clients']),
			jobs: $jobs,
			destinations: $this->createMock(originalClassName: ExportDestinationServiceInterface::class),
			policy: $this->policy(uid: 'bea', groups: ['bi'], analystGroup: ''),
			userSession: $this->session(uid: 'bea'),
			l10n: $this->l10n(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertSame(expected: 403, actual: $controller->createJob()->getStatus());
	}//end testAMemberOfAnUnnamedGroupCannotConfigureAnExport()

	/**
	 * With export_analyst_group empty, an authenticated user who is no admin
	 * is refused the run history and the runs are never read; an admin still
	 * gets them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-access-groups/spec.md#requirement-export-configuration-shall-be-limited-to-export-analysts
	 */
	public function testNobodyButAdminsBeforeAGroupIsSet(): void {
		$refused = $this->runHistoryFor(uid: 'piet', groups: ['sales', 'bi'], runReads: 0);
		$this->assertSame(expected: 403, actual: $refused->getStatus());
		$this->assertSame(expected: ['error' => 'Insufficient permissions'], actual: $refused->getData());

		$admitted = $this->runHistoryFor(uid: 'root', groups: ['admin'], runReads: 1);
		$this->assertSame(expected: 200, actual: $admitted->getStatus());
		$this->assertSame(expected: ['runs' => [['id' => 'run-1']]], actual: $admitted->getData());
	}//end testNobodyButAdminsBeforeAGroupIsSet()

	/**
	 * GET the export run history as the given user, with no analyst group set.
	 *
	 * @param string             $uid      The session user.
	 * @param array<int, string> $groups   The user's groups.
	 * @param int                $runReads How often the runs must be read.
	 *
	 * @return \OCP\AppFramework\Http\JSONResponse The answer.
	 */
	private function runHistoryFor(string $uid, array $groups, int $runReads): \OCP\AppFramework\Http\JSONResponse {
		$runs = $this->createMock(originalClassName: ExportRunServiceInterface::class);
		$runs->expects($this->exactly(count: $runReads))->method('listRuns')->willReturn([['id' => 'run-1']]);

		$controller = new ExportRunController(
			request: $this->request(body: []),
			runs: $runs,
			jobs: $this->createMock(originalClassName: ExportJobServiceInterface::class),
			policy: $this->policy(uid: $uid, groups: $groups, analystGroup: ''),
			userSession: $this->session(uid: $uid),
			l10n: $this->l10n(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		return $controller->listRuns();
	}//end runHistoryFor()

	/**
	 * The real export access policy over stand-in groups and settings.
	 *
	 * @param string             $uid          The user.
	 * @param array<int, string> $groups       The user's groups ('admin' makes them admin).
	 * @param string             $analystGroup The export_analyst_group app config value.
	 *
	 * @return ExportAccessPolicy The policy.
	 */
	private function policy(string $uid, array $groups, string $analystGroup): ExportAccessPolicy {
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
				ExportAccessPolicy::ANALYST_GROUP_KEY => $analystGroup,
				default => $default,
			}
		);

		return new ExportAccessPolicy(appConfig: $appConfig, groupManager: $groupManager);
	}//end policy()

	/**
	 * A session for the given user.
	 *
	 * @param string $uid The user.
	 *
	 * @return IUserSession The session.
	 */
	private function session(string $uid): IUserSession {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A request carrying the given body.
	 *
	 * @param array<string, mixed> $body The body parameters.
	 *
	 * @return IRequest The request.
	 */
	private function request(array $body): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($body);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));

		return $request;
	}//end request()

	/**
	 * An IL10N that returns the source text.
	 *
	 * @return IL10N The translator.
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return $l10n;
	}//end l10n()
}//end class
