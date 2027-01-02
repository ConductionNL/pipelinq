<?php

/**
 * Contract tests for OwnLineDialController::call().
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\OwnLineDialController;
use OCA\Pipelinq\Kernel\Contracts\CtiServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DialLineReaderInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\Cti\Result\OriginateResult;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for dialling from the agent's own line.
 */
class OwnLineDialControllerTest extends TestCase {

	/**
	 * The CRM privilege check of the last controller built.
	 *
	 * @var CrmPrivilegeCheck
	 */
	private CrmPrivilegeCheck $check;

	/**
	 * Call an action as a request does: the CRM privilege middleware runs first, with the real check.
	 *
	 * @param OwnLineDialController $controller The controller.
	 * @param string $method The action's method name.
	 *
	 * @return JSONResponse The refusal the middleware answers, or the action's response.
	 */
	private function dispatch(OwnLineDialController $controller, string $method): JSONResponse {
		$middleware = new CrmPrivilegeMiddleware(check: $this->check, l10n: $this->createStub(IL10N::class));
		try {
			$middleware->beforeController($controller, $method);
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, $method, $refused);
		}

		return $controller->$method();
	}//end dispatch()

	/**
	 * The dial line reader mock.
	 *
	 * @var DialLineReaderInterface&MockObject
	 */
	private $dialLines;

	/**
	 * The CTI service mock.
	 *
	 * @var CtiServiceInterface&MockObject
	 */
	private $cti;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dialLines = $this->createMock(type: DialLineReaderInterface::class);
		$this->cti = $this->createMock(type: CtiServiceInterface::class);
	}//end setUp()

	/**
	 * The controller for a request carrying the given parameters.
	 *
	 * @param array<string, string> $params     The request parameters.
	 * @param string|null           $uid        The signed-in uid, or null for anonymous.
	 * @param bool                  $privileged Whether that user is in a privileged group.
	 *
	 * @return OwnLineDialController The controller.
	 */
	private function controller(array $params, ?string $uid = 'agent-1', bool $privileged = true): OwnLineDialController {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createConfiguredMock(type: IUser::class, configuration: ['getUID' => $uid]);
		}

		$session = $this->createConfiguredMock(type: IUserSession::class, configuration: ['getUser' => $user]);
		$this->check = new CrmPrivilegeCheck(
			userSession: $session,
			policy: $this->createConfiguredMock(type: ObjectOwnerAccessPolicy::class, configuration: ['isPrivileged' => $privileged]),
		);

		return new OwnLineDialController(request: $request, userSession: $session, dialLines: $this->dialLines, ctiService: $this->cti);
	}//end controller()

	/**
	 * The route names this controller and method.
	 *
	 * @return void
	 */
	public function testTheRouteNamesThisMethod(): void {
		$routes = (require dirname(__DIR__, 3) . '/appinfo/routes.php')['routes'];
		$found = array_values(array_filter($routes, static fn (array $route): bool => $route['url'] === '/api/cti/dial-line/calls'));

		self::assertCount(expectedCount: 1, haystack: $found);
		self::assertSame(expected: 'ownLineDial#call', actual: $found[0]['name']);
		self::assertSame(expected: 'POST', actual: $found[0]['verb']);
		self::assertTrue(condition: method_exists(OwnLineDialController::class, 'call'));
	}//end testTheRouteNamesThisMethod()

	/**
	 * The number is dialled from the extension of the agent's own line, never one in the request.
	 *
	 * @return void
	 */
	public function testTheNumberIsDialledFromTheAgentsOwnExtension(): void {
		$this->dialLines->expects($this->once())->method('forAgent')->with('agent-1')
			->willReturn(['enabled' => true, 'extension' => '101', 'busy' => false]);
		$this->cti->expects($this->once())->method('originateCall')->with('agent-1', '101', '+31 6 12345678')
			->willReturn(new OriginateResult(success: true, externalCallId: 'call-1', platform: 'log'));

		$response = $this->controller(params: ['targetNumber' => ' +31 6 12345678 ', 'extension' => '999'])->call();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'call-1', actual: $response->getData()['externalCallId']);
	}//end testTheNumberIsDialledFromTheAgentsOwnExtension()

	/**
	 * A line that is off answers 409 and dials nothing.
	 *
	 * @return void
	 */
	public function testALineThatIsOffDialsNothing(): void {
		$this->dialLines->method('forAgent')->willReturn(['enabled' => false, 'extension' => '', 'busy' => false]);
		$this->cti->expects($this->never())->method('originateCall');

		$response = $this->controller(params: ['targetNumber' => '+31612345678'])->call();

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: 'no-dial-line', actual: $response->getData()['error']);
	}//end testALineThatIsOffDialsNothing()

	/**
	 * A line on a call answers 409 and dials nothing.
	 *
	 * @return void
	 */
	public function testABusyLineDialsNothing(): void {
		$this->dialLines->method('forAgent')->willReturn(['enabled' => true, 'extension' => '101', 'busy' => true]);
		$this->cti->expects($this->never())->method('originateCall');

		$response = $this->controller(params: ['targetNumber' => '+31612345678'])->call();

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: 'line-busy', actual: $response->getData()['error']);
	}//end testABusyLineDialsNothing()

	/**
	 * An undialable number answers 400 and dials nothing.
	 *
	 * @return void
	 */
	public function testAnUndialableNumberDialsNothing(): void {
		$this->dialLines->method('forAgent')->willReturn(['enabled' => true, 'extension' => '101', 'busy' => false]);
		$this->cti->expects($this->never())->method('originateCall');

		$response = $this->controller(params: ['targetNumber' => 'sip:someone@example.org'])->call();

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
	}//end testAnUndialableNumberDialsNothing()

	/**
	 * A platform that refuses answers 502.
	 *
	 * @return void
	 */
	public function testARefusingPlatformAnswersBadGateway(): void {
		$this->dialLines->method('forAgent')->willReturn(['enabled' => true, 'extension' => '101', 'busy' => false]);
		$this->cti->method('originateCall')->willReturn(new OriginateResult(success: false, error: 'CTI adapter error: down'));

		$response = $this->controller(params: ['targetNumber' => '+31612345678'])->call();

		self::assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $response->getStatus());
	}//end testARefusingPlatformAnswersBadGateway()

	/**
	 * An anonymous caller is refused before the line is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->dialLines->expects($this->never())->method('forAgent');

		$response = $this->dispatch($this->controller(params: ['targetNumber' => '+31612345678'], uid: null), 'call');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAnAnonymousCallerIsRefused()
}//end class
