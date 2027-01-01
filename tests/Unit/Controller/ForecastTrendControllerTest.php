<?php

/**
 * Unit tests for ForecastTrendController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ForecastTrendController;
use OCA\Pipelinq\Kernel\Contracts\ForecastAccessInterface;
use OCA\Pipelinq\Service\Forecast\ForecastTrendService;
use OCA\Pipelinq\Service\ForecastSnapshotQuery;
use OCA\Pipelinq\Tests\Unit\Support\NextcloudDispatch;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the forecast trend endpoint.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
#[CoversClass(ForecastTrendController::class)]
class ForecastTrendControllerTest extends TestCase {

	/**
	 * Call trend() as Nextcloud dispatches it, for a user and request parameters.
	 *
	 * @param string                  $uid    The acting user, '' for none
	 * @param array<string, mixed>    $params The request parameters
	 * @param callable(ForecastSnapshotQuery): bool $mayRead Decides each read
	 * @param ForecastTrendService    $trend  The trend service
	 *
	 * @return mixed The response
	 */
	private function call(string $uid, array $params, callable $mayRead, ForecastTrendService $trend): mixed {
		$request = $this->createStub(type: IRequest::class);
		$request->method(constraint: 'getParam')->willReturnCallback(
			callback: static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		$access = $this->createStub(type: ForecastAccessInterface::class);
		$access->method(constraint: 'actingUserId')->willReturn(value: $uid);
		$access->method(constraint: 'mayRead')->willReturnCallback(
			callback: static fn (string $uid, ForecastSnapshotQuery $query): bool => $mayRead($query)
		);
		$controller = new ForecastTrendController(request: $request, access: $access, trend: $trend);

		return NextcloudDispatch::call(controller: $controller, method: 'trend', params: $params);

	}//end call()

	/**
	 * A caller without a session is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAnUnauthenticatedCallerIsRefused(): void {
		$trend = $this->createMock(type: ForecastTrendService::class);
		$trend->expects($this->never())->method('trend');

		$response = $this->call(uid: '', params: [], mayRead: static fn (): bool => true, trend: $trend);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());

	}//end testAnUnauthenticatedCallerIsRefused()

	/**
	 * A caller who may read the level but not the rep level the accuracy comes from is refused.
	 *
	 * @return void
	 */
	public function testAReadDeniedAtTheRepLevelRefusesTheWholeAnswer(): void {
		$trend = $this->createMock(type: ForecastTrendService::class);
		$trend->method('currentPeriodId')->willReturn(value: 'Q1-2027');
		$trend->expects($this->never())->method('trend');

		$notRep = static fn (ForecastSnapshotQuery $q): bool => ($q->level() !== 'rep');
		$response = $this->call(uid: 'ann', params: ['level' => 'team'], mayRead: $notRep, trend: $trend);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());

	}//end testAReadDeniedAtTheRepLevelRefusesTheWholeAnswer()

	/**
	 * The trend is scoped to one rep when the page names one.
	 *
	 * @return void
	 */
	public function testTheTrendIsScopedToOneRep(): void {
		$answer = ['periodId' => 'Q1-2027', 'series' => [], 'movements' => [], 'accuracy' => []];
		$trend = $this->createMock(type: ForecastTrendService::class);
		$trend->method('currentPeriodId')->willReturn(value: 'Q1-2027');
		$trend->expects($this->once())->method('trend')->with('rep', 'bob')->willReturn(value: $answer);

		$response = $this->call(uid: 'ann', params: ['level' => 'rep', 'ownerId' => 'bob'], mayRead: static fn (): bool => true, trend: $trend);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $answer, actual: $response->getData());

	}//end testTheTrendIsScopedToOneRep()
}//end class
