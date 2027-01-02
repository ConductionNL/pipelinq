<?php

/**
 * Contract tests for IncomingCallController::dialLine().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\IncomingCallController;
use OCA\Pipelinq\Kernel\Contracts\DialLineReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\IncomingCallFinderInterface;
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
 * `GET /api/cti/dial-line`: whose line is read, and who is refused.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1
 */
#[CoversClass(\OCA\Pipelinq\Controller\IncomingCallController::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\StandardProtocolPaths::class)]
class IncomingCallControllerDialLineTest extends TestCase {

	/**
	 * The CRM privilege check of the last controller built.
	 *
	 * @var CrmPrivilegeCheck
	 */
	private CrmPrivilegeCheck $check;

	/**
	 * Call an action as a request does: the CRM privilege middleware runs first, with the real check.
	 *
	 * @param IncomingCallController $controller The controller.
	 * @param string                 $method     The action's method name.
	 *
	 * @return JSONResponse The refusal the middleware answers, or the action's response.
	 */
	private function dispatch(IncomingCallController $controller, string $method): JSONResponse {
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
	 * @param DialLineReaderInterface $reader The dial line reader.
	 * @param string|null $uid The signed-in uid, or null for anonymous.
	 * @param bool $privileged Whether that user is in a privileged group.
	 *
	 * @return IncomingCallController The controller.
	 */
	private function controller(DialLineReaderInterface $reader, ?string $uid, bool $privileged = true): IncomingCallController {
		$request = $this->createMock(type: IRequest::class);
		// A uid in the request must not be read: the line asked about is the session's.
		$request->method('getParam')->willReturn('agent-2');

		$user = null;
		if ($uid !== null) {
			$user = $this->createConfiguredMock(type: IUser::class, configuration: ['getUID' => $uid]);
		}

		$session = $this->createConfiguredMock(type: IUserSession::class, configuration: ['getUser' => $user]);
		$this->check = new CrmPrivilegeCheck(
			userSession: $session,
			policy: $this->createConfiguredMock(type: ObjectOwnerAccessPolicy::class, configuration: ['isPrivileged' => $privileged]),
		);

		return new IncomingCallController(
			request: $request,
			userSession: $session,
			incomingCalls: $this->createMock(type: IncomingCallFinderInterface::class),
			dialLines: $reader,
		);
	}//end controller()

	/**
	 * The route names this controller and method.
	 *
	 * @return void
	 */
	public function testTheRouteNamesThisMethod(): void {
		$routes = (require dirname(__DIR__, 3) . '/appinfo/routes.php')['routes'];
		$found = array_values(array_filter($routes, static fn (array $route): bool => $route['url'] === '/api/cti/dial-line'));

		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertSame(expected: 'incomingCall#dialLine', actual: $found[0]['name']);
		$this->assertSame(expected: 'GET', actual: $found[0]['verb']);
		$this->assertTrue(condition: method_exists(IncomingCallController::class, 'dialLine'));
	}//end testTheRouteNamesThisMethod()

	/**
	 * The reader is asked about the signed-in agent, and its answer goes out unchanged.
	 *
	 * @return void
	 */
	public function testTheSignedInAgentsLineIsRead(): void {
		$answer = ['enabled' => true, 'extension' => '101', 'busy' => false];
		$reader = $this->createMock(type: DialLineReaderInterface::class);
		$reader->expects($this->once())->method('forAgent')->with('agent-1')->willReturn($answer);

		$response = $this->controller(reader: $reader, uid: 'agent-1')->dialLine();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $answer, actual: $response->getData());
	}//end testTheSignedInAgentsLineIsRead()

	/**
	 * An anonymous caller is refused with 401 and the reader is not asked.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$reader = $this->createMock(type: DialLineReaderInterface::class);
		$reader->expects($this->never())->method('forAgent');

		$response = $this->dispatch($this->controller(reader: $reader, uid: null), 'dialLine');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * A user outside the privileged groups is refused with 403 and the reader is not asked.
	 *
	 * @return void
	 */
	public function testAnUnprivilegedUserIsRefused(): void {
		$reader = $this->createMock(type: DialLineReaderInterface::class);
		$reader->expects($this->never())->method('forAgent');

		$response = $this->dispatch($this->controller(reader: $reader, uid: 'visitor', privileged: false), 'dialLine');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAnUnprivilegedUserIsRefused()
}//end class
