<?php

/**
 * Contract tests for KccAgentPanelController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\KccAgentPanelController;
use OCA\Pipelinq\Kernel\Contracts\AgentPanelReaderInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * `GET /api/kcc/agent-panel`: whose calls are read, which call is focused, and who is refused.
 *
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
#[CoversClass(\OCA\Pipelinq\Controller\KccAgentPanelController::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\StandardProtocolPaths::class)]
class KccAgentPanelControllerTest extends TestCase {

	/**
	 * The CRM privilege check of the last controller built.
	 *
	 * @var CrmPrivilegeCheck
	 */
	private CrmPrivilegeCheck $check;

	/**
	 * Call an action as a request does: the CRM privilege middleware runs first, with the real check.
	 *
	 * @param KccAgentPanelController $controller The controller.
	 * @param string $method The action's method name.
	 *
	 * @return JSONResponse The refusal the middleware answers, or the action's response.
	 */
	private function dispatch(KccAgentPanelController $controller, string $method): JSONResponse {
		$middleware = new CrmPrivilegeMiddleware(check: $this->check, l10n: $this->createStub(IL10N::class));
		try {
			$middleware->beforeController($controller, $method);
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, $method, $refused);
		}

		return $controller->$method();
	}//end dispatch()
	/**
	 * Build the controller.
	 *
	 * @param AgentPanelReaderInterface $panel The panel reader.
	 * @param string|null $uid The signed-in uid, or null for anonymous.
	 * @param bool $privileged Whether that user is in a privileged group.
	 *
	 * @return KccAgentPanelController The controller.
	 */
	private function controller(AgentPanelReaderInterface $panel, ?string $uid, bool $privileged = true): KccAgentPanelController {
		$request = $this->createMock(IRequest::class);
		// A uid in the request must not be read: the calls asked about are the session's.
		$request->method('getParam')->willReturn('agent-2');

		$user = null;
		if ($uid !== null) {
			$user = $this->createConfiguredMock(IUser::class, ['getUID' => $uid]);
		}

		$session = $this->createConfiguredMock(IUserSession::class, ['getUser' => $user]);
		$this->check = new CrmPrivilegeCheck($session, $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => $privileged]));

		return new KccAgentPanelController(
			$request,
			$session,
			$panel,
		);
	}//end controller()

	/**
	 * The route names this controller and method, and the page route stays the documented one.
	 *
	 * @return void
	 */
	public function testTheRouteNamesThisMethod(): void {
		$routes = (require dirname(__DIR__, 3) . '/appinfo/routes.php')['routes'];
		$found = array_values(array_filter($routes, static fn (array $route): bool => $route['url'] === '/api/kcc/agent-panel'));

		$this->assertCount(1, $found);
		$this->assertSame('kccAgentPanel#show', $found[0]['name']);
		$this->assertSame('GET', $found[0]['verb']);
		$this->assertTrue(method_exists(KccAgentPanelController::class, 'show'));
	}//end testTheRouteNamesThisMethod()

	/**
	 * The signed-in agent's calls are read, with the call the link asked to focus.
	 *
	 * @return void
	 */
	public function testTheSignedInAgentsCallsAreReadWithTheFocus(): void {
		$answer = ['enabled' => true, 'calls' => [['callId' => '42', 'fromNumber' => '+31612345678', 'startedAt' => 'x']], 'call' => ['callId' => '42']];
		$panel = $this->createMock(AgentPanelReaderInterface::class);
		$panel->expects($this->once())->method('forAgent')->with('agent-1', '42')->willReturn($answer);

		$response = $this->controller(panel: $panel, uid: 'agent-1')->show(callId: '42');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($answer, $response->getData());
	}//end testTheSignedInAgentsCallsAreReadWithTheFocus()

	/**
	 * An anonymous caller (401) and a user outside the privileged groups (403) are refused, nothing is read.
	 *
	 * @return void
	 */
	public function testAnonymousAndUnprivilegedUsersAreRefused(): void {
		$panel = $this->createMock(AgentPanelReaderInterface::class);
		$panel->expects($this->never())->method('forAgent');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->dispatch($this->controller(panel: $panel, uid: null), 'show')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->dispatch($this->controller(panel: $panel, uid: 'visitor', privileged: false), 'show')->getStatus());
	}//end testAnonymousAndUnprivilegedUsersAreRefused()
}//end class
