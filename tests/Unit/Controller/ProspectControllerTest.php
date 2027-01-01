<?php

/**
 * Unit tests for ProspectController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ProspectController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\ProspectDiscoveryService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProspectController.
 */
class ProspectControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var ProspectController
	 */
	private ProspectController $controller;

	/**
	 * Mock discovery service.
	 *
	 * @var ProspectDiscoveryService
	 */
	private ProspectDiscoveryService $discoveryService;

	/**
	 * Mock request.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->setUpController($this->request);
	}//end setUp()

	/**
	 * Build the controller over a request, with a fresh discovery service mock.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return void
	 */
	private function setUpController(IRequest $request): void {
		$this->discoveryService = $this->createMock(ProspectDiscoveryService::class);
		$userSession = $this->createStub(IUserSession::class);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('test-user');
		$userSession->method('getUser')->willReturn($user);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new ProspectController($request,
			$this->discoveryService,
			new CrmPrivilegeCheck($userSession, $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => true, 'mayAccess' => true])),
			$l10n,
		);
	}//end setUpController()

	/**
	 * Test index returns discovery results.
	 *
	 * @return void
	 */
	public function testIndexReturnsResults(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->discoveryService->method('discover')->willReturn([
			'prospects' => [],
			'total' => 0,
		]);

		$response = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
	}//end testIndexReturnsResults()

	/**
	 * Test index returns 400 on error result.
	 *
	 * @return void
	 */
	public function testIndexReturns400OnError(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->discoveryService->method('discover')->willReturn([
			'error' => 'no_icp_configured',
		]);

		$response = $this->controller->index();

		$this->assertSame(400, $response->getStatus());
	}//end testIndexReturns400OnError()

	/**
	 * Test index returns 503 on exception.
	 *
	 * @return void
	 */
	public function testIndexReturns503OnException(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->discoveryService->method('discover')
			->willThrowException(new \RuntimeException('API error'));

		$response = $this->controller->index();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(
			[
				'error' => 'api_unavailable',
				'message' => 'Prospect discovery service is currently unavailable.',
			],
			$response->getData()
		);
	}//end testIndexReturns503OnException()

	/**
	 * A limit that is not a whole number of 0 or more is refused, rather than read as 0 (all).
	 *
	 * @return void
	 */
	public function testIndexRefusesAMalformedLimit(): void {
		foreach (['abc', '-5', ''] as $limit) {
			$request = $this->createStub(IRequest::class);
			$request->method('getParam')->willReturnCallback(
				static fn (string $key, mixed $default = null): mixed => $key === 'limit' ? $limit : $default
			);
			$this->setUpController($request);
			$this->discoveryService->expects($this->never())->method('discover');

			$this->assertSame(400, $this->controller->index()->getStatus(), "limit '$limit'");
		}
	}//end testIndexRefusesAMalformedLimit()

	/**
	 * Limit 0 reaches discovery as 0, which returns every prospect.
	 *
	 * @return void
	 */
	public function testIndexPassesLimitZeroThrough(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $key === 'limit' ? '0' : $default
		);
		$this->discoveryService->expects($this->once())->method('discover')
			->with(false, 0)
			->willReturn(['prospects' => [], 'total' => 0]);

		$this->assertSame(200, $this->controller->index()->getStatus());
	}//end testIndexPassesLimitZeroThrough()

	/**
	 * A lens narrows the answer to its prospects and counts them.
	 *
	 * @return void
	 */
	public function testIndexNarrowsToTheLens(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $key === 'lens' ? 'good-fit' : $default
		);
		$this->discoveryService->method('discover')->willReturn(
			['prospects' => [['kvkNumber' => '1', 'fitScore' => 90], ['kvkNumber' => '2', 'fitScore' => 40]], 'total' => 2]
		);

		$data = $this->controller->index()->getData();

		$this->assertSame(expected: ['1'], actual: array_column(array: $data['prospects'], column_key: 'kvkNumber'));
		$this->assertSame(expected: 1, actual: $data['total']);
	}//end testIndexNarrowsToTheLens()

	/**
	 * A lens asks discovery for every prospect, counts all its matches and then applies the limit.
	 *
	 * @return void
	 */
	public function testALensCountsBeyondTheLimit(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => match ($key) {
				'lens' => 'good-fit',
				'limit' => '1',
				default => $default,
			}
		);
		$this->discoveryService->expects($this->once())->method('discover')
			->with(false, 0)
			->willReturn(
				['prospects' => [['kvkNumber' => '1', 'fitScore' => 95], ['kvkNumber' => '2', 'fitScore' => 40], ['kvkNumber' => '3', 'fitScore' => 80]], 'total' => 3]
			);

		$data = $this->controller->index()->getData();

		$this->assertSame(expected: ['1'], actual: array_column(array: $data['prospects'], column_key: 'kvkNumber'));
		$this->assertSame(expected: 2, actual: $data['total']);
		$this->assertSame(expected: 1, actual: $data['displayed']);
	}//end testALensCountsBeyondTheLimit()

	/**
	 * Without a lens every prospect comes back, with the total discovery gave.
	 *
	 * @return void
	 */
	public function testIndexWithoutALensKeepsEveryProspect(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->discoveryService->method('discover')->willReturn(
			['prospects' => [['kvkNumber' => '1', 'fitScore' => 90], ['kvkNumber' => '2', 'fitScore' => 40]], 'total' => 2]
		);

		$data = $this->controller->index()->getData();

		$this->assertSame(expected: ['1', '2'], actual: array_column(array: $data['prospects'], column_key: 'kvkNumber'));
		$this->assertSame(expected: 2, actual: $data['total']);
	}//end testIndexWithoutALensKeepsEveryProspect()
}//end class
