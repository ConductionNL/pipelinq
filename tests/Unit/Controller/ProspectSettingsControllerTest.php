<?php

/**
 * Unit tests for ProspectSettingsController.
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

use OCA\Pipelinq\Controller\ProspectSettingsController;
use OCA\Pipelinq\Service\IcpConfigService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for ProspectSettingsController.
 */
class ProspectSettingsControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var ProspectSettingsController
	 */
	private ProspectSettingsController $controller;

	/**
	 * Mock ICP config service.
	 *
	 * @var IcpConfigService
	 */
	private IcpConfigService $icpConfig;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createStub(IRequest::class);
		$container = $this->createStub(ContainerInterface::class);
		$appManager = $this->createStub(IAppManager::class);
		$this->icpConfig = $this->createMock(IcpConfigService::class);

		$this->controller = new ProspectSettingsController($request,
			$container,
			$appManager,
			$this->icpConfig,
		);
	}//end setUp()

	/**
	 * Test index returns ICP settings.
	 *
	 * @return void
	 */
	public function testIndexReturnsSettings(): void {
		$this->icpConfig->method('getSettings')->willReturn([
			'sbiCodes' => ['62'],
		]);

		$response = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$data = $response->getData();
		$this->assertSame(['62'], $data['sbiCodes']);
	}//end testIndexReturnsSettings()

	/**
	 * Test update returns saved status.
	 *
	 * @return void
	 */
	public function testUpdateReturnsSaved(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn(['sbiCodes' => ['62']]);
		$this->icpConfig->method('saveSettings')->willReturn('abc12345');

		$container = $this->createStub(ContainerInterface::class);
		$appManager = $this->createStub(IAppManager::class);

		$controller = new ProspectSettingsController($request, $container, $appManager, $this->icpConfig
		);

		$response = $controller->update();

		$data = $response->getData();
		$this->assertSame('saved', $data['status']);
		$this->assertSame('abc12345', $data['icpHash']);
	}//end testUpdateReturnsSaved()

	/**
	 * An employee count that is not a whole number of 0 or more is refused
	 * before anything is saved; a numeric text count is accepted.
	 *
	 * @return void
	 */
	public function testUpdateRefusesACountThatIsNotAWholeNumber(): void {
		$this->icpConfig->expects($this->once())->method('saveSettings')->willReturn('abc12345');
		$container = $this->createStub(ContainerInterface::class);
		$appManager = $this->createStub(IAppManager::class);

		foreach ([['employeeCountMin' => 'bogus'], ['employeeCountMax' => -1], ['employeeCountMin' => '2.5'], ['employeeCountMax' => 1.5]] as $params) {
			$request = $this->createStub(IRequest::class);
			$request->method('getParams')->willReturn($params);
			$response = (new ProspectSettingsController($request, $container, $appManager, $this->icpConfig))->update();
			$this->assertSame(400, $response->getStatus(), json_encode($params));
		}

		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn(['employeeCountMin' => '10', 'employeeCountMax' => 50]);
		$response = (new ProspectSettingsController($request, $container, $appManager, $this->icpConfig))->update();
		$this->assertSame(200, $response->getStatus());
	}//end testUpdateRefusesACountThatIsNotAWholeNumber()

	/**
	 * Test update returns 500 on exception.
	 *
	 * @return void
	 */
	public function testUpdateReturns500OnException(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn([]);
		$this->icpConfig->method('saveSettings')
			->willThrowException(new \RuntimeException('Save failed'));

		$container = $this->createStub(ContainerInterface::class);
		$appManager = $this->createStub(IAppManager::class);

		$controller = new ProspectSettingsController($request, $container, $appManager, $this->icpConfig
		);

		$response = $controller->update();

		$this->assertSame(500, $response->getStatus());
	}//end testUpdateReturns500OnException()

	/**
	 * Both endpoints name the delegated settings class, so an admin can
	 * delegate them like the app's other admin endpoints.
	 *
	 * @return void
	 */
	public function testTheEndpointsNameTheDelegatedSettingsClass(): void {
		foreach (['index', 'update'] as $name) {
			$attributes = (new \ReflectionMethod(\OCA\Pipelinq\Controller\ProspectSettingsController::class, $name))->getAttributes(\OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $name);
			$this->assertSame(expected: ['settings' => \OCA\Pipelinq\Settings\AdminSettings::class], actual: $attributes[0]->getArguments(), message: $name);
		}
	}//end testTheEndpointsNameTheDelegatedSettingsClass()
}//end class
