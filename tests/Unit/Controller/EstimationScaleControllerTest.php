<?php

/**
 * Unit tests for EstimationScaleController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\EstimationScaleController;
use OCA\Pipelinq\Service\EstimationScaleAdmin;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The Schattingsschalen routes.
 */
class EstimationScaleControllerTest extends TestCase {
	/**
	 * The service double.
	 *
	 * @var EstimationScaleAdmin&MockObject
	 */
	private EstimationScaleAdmin&MockObject $scales;

	/**
	 * The controller under test.
	 *
	 * @var EstimationScaleController
	 */
	private EstimationScaleController $controller;

	/**
	 * Wire the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->scales = $this->createMock(EstimationScaleAdmin::class);
		$this->controller = new EstimationScaleController(
			request: $this->createMock(IRequest::class),
			scales: $this->scales,
		);
	}//end setUp()

	/**
	 * Every route is for administrators only.
	 *
	 * @return void
	 */
	public function testEveryRouteIsAdminOnly(): void {
		foreach (['index', 'create', 'setActive'] as $method) {
			$reflection = new ReflectionMethod(EstimationScaleController::class, $method);
			$this->assertCount(1, $reflection->getAttributes(AuthorizedAdminSetting::class), $method);
			$this->assertCount(0, $reflection->getAttributes(NoAdminRequired::class), $method);
		}
	}//end testEveryRouteIsAdminOnly()

	/**
	 * The list answers the scales under `scales`.
	 *
	 * @return void
	 */
	public function testIndexAnswersTheScales(): void {
		$this->scales->method('list')->willReturn([['id' => 'fib']]);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['scales' => [['id' => 'fib']]], $response->getData());
	}//end testIndexAnswersTheScales()

	/**
	 * A refusal keeps its status and body, without the status key.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsStatus(): void {
		$this->scales->method('setActive')->with('tsh', true)
			->willReturn(['status' => 409, 'error' => 'Scope Projecten already has an active scale: Fibonacci.', 'blocking' => 'Fibonacci']);

		$response = $this->controller->setActive(id: 'tsh', active: true);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('Fibonacci', $response->getData()['blocking']);
		$this->assertArrayNotHasKey('status', $response->getData());
	}//end testARefusalKeepsItsStatus()

	/**
	 * A new set answers 201.
	 *
	 * @return void
	 */
	public function testCreateAnswers201(): void {
		$this->scales->method('create')->with('Uren', 'Taken', '1, 2')->willReturn(['status' => 201]);

		$this->assertSame(201, $this->controller->create(name: 'Uren', scope: 'Taken', values: '1, 2')->getStatus());
	}//end testCreateAnswers201()
}//end class
