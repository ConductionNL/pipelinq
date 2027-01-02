<?php

/**
 * Unit tests for TeamLoadController (GET /api/routing/team-load).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/skill-routing/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\TeamLoadController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\TeamLoadService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The team load is read by a privileged, signed-in user only.
 */
class TeamLoadControllerTest extends TestCase {

	/**
	 * Build the controller.
	 *
	 * @param string|null $uid        The signed-in user, or null.
	 * @param boolean     $privileged Whether the access policy calls them privileged.
	 * @param array       $rows       What the service answers.
	 *
	 * @return TeamLoadController The controller.
	 */
	private function controller(?string $uid, bool $privileged, array $rows=[]): TeamLoadController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$service = $this->createMock(TeamLoadService::class);
		$service->method('getTeamLoad')->willReturn($rows);
		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);

		return new TeamLoadController(
			request: $this->createMock(IRequest::class),
			teamLoad: $service,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A privileged user gets the rows.
	 *
	 * @return void
	 */
	public function testListsTheRows(): void {
		$rows     = [['userId' => 'lotte', 'open' => 9]];
		$response = $this->controller(uid: 'pieter', privileged: true, rows: $rows)->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => $rows], actual: $response->getData());
	}//end testListsTheRows()

	/**
	 * No session answers 401, an unprivileged user 403.
	 *
	 * @return void
	 */
	public function testRefusesWithoutSessionOrPrivilege(): void {
		$this->assertSame(expected: [Http::STATUS_UNAUTHORIZED, ['message' => 'Authentication required']], actual: $this->refused(uid: null, privileged: true));
		$this->assertSame(expected: [Http::STATUS_FORBIDDEN, ['message' => 'Forbidden']], actual: $this->refused(uid: 'pieter', privileged: false));
	}//end testRefusesWithoutSessionOrPrivilege()

	/**
	 * The status and body CrmPrivilegeMiddleware answers for index(), as Nextcloud dispatches it.
	 *
	 * @param string|null $uid        The signed-in user, or null.
	 * @param boolean     $privileged Whether the access policy calls them privileged.
	 *
	 * @return array{int, mixed}|null The refusal, or null when index() may run.
	 */
	private function refused(?string $uid, bool $privileged): ?array {
		$session = $this->createStub(type: IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createStub(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$policy = $this->createStub(type: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);
		$middleware = new CrmPrivilegeMiddleware(check: new CrmPrivilegeCheck(userSession: $session, policy: $policy), l10n: $this->createStub(type: IL10N::class));
		$controller = $this->controller(uid: $uid, privileged: $privileged);
		try {
			$middleware->beforeController($controller, 'index');
		} catch (CrmPrivilegeRefused $refused) {
			$response = $middleware->afterException($controller, 'index', $refused);
			return [$response->getStatus(), $response->getData()];
		}

		return null;
	}//end refused()


	/**
	 * A failing team-load read is logged and answered 500 without its detail.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndAnswered500(): void {
		$session = $this->createMock(IUserSession::class);
		$user    = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn(true);

		$failure = new RuntimeException('register down');
		$service = $this->createMock(TeamLoadService::class);
		$service->method('getTeamLoad')->willThrowException($failure);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('TeamLoadController: getTeamLoad failed', ['exception' => $failure]);

		$response = (new TeamLoadController(
			request: $this->createMock(IRequest::class),
			teamLoad: $service,
			logger: $logger
		))->index();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Operation failed'], actual: $response->getData());
	}//end testAFailingReadIsLoggedAndAnswered500()
}//end class
