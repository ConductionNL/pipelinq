<?php

/**
 * Unit tests for SettingsController.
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

use OCA\Pipelinq\Controller\SettingsController;
use OCA\Pipelinq\Service\Cti\IncomingCallFinder;
use OCA\Pipelinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for SettingsController.
 */
class SettingsControllerTest extends TestCase {

	/**
	 * The controller under test.
	 *
	 * @var SettingsController
	 */
	private SettingsController $controller;

	/**
	 * Mock settings service.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settingsService;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);

		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$groupManager->method('isAdmin')->willReturn(true);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($user);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->controller = new SettingsController(
			request: $request,
			container: $container,
			appManager: $appManager,
			groupManager: $groupManager,
			settingsService: $this->settingsService,
			userSession: $userSession,
			l10n: $l10n,
			logger: $logger,
		);
	}//end setUp()

	/**
	 * Test index returns settings.
	 *
	 * @return void
	 */
	public function testIndexReturnsSettings(): void {
		$this->settingsService->method('getSettings')->willReturn(['register' => '1']);

		$response = $this->controller->index();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$data = $response->getData();
		$this->assertTrue(condition: $data['success']);
		$this->assertTrue(condition: $data['isAdmin']);
		$this->assertArrayHasKey(key: 'config', array: $data);
	}//end testIndexReturnsSettings()

	/**
	 * Test getUserSettings returns user settings.
	 *
	 * @return void
	 */
	/**
	 * The settings say whether the screen pop can be on, so the incoming-call card can skip its first read.
	 *
	 * @return void
	 */
	public function testIndexCarriesWhetherTheScreenPopCanBeOn(): void {
		foreach ([true, false] as $on) {
			$finder = $this->createMock(originalClassName: IncomingCallFinder::class);
			$finder->method('screenPopOn')->willReturn($on);
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->with(IncomingCallFinder::class)->willReturn($finder);
			$settingsService = $this->createMock(originalClassName: SettingsService::class);
			$settingsService->method('getSettings')->willReturn([]);
			$userSession = $this->createMock(originalClassName: IUserSession::class);
			$appManager = $this->createMock(originalClassName: IAppManager::class);
			$appManager->method('getInstalledApps')->willReturn(['openregister']);
			$controller = new SettingsController(
				request: $this->createMock(originalClassName: IRequest::class),
				container: $container,
				appManager: $appManager,
				groupManager: $this->createMock(originalClassName: IGroupManager::class),
				settingsService: $settingsService,
				userSession: $userSession,
				l10n: $this->createMock(originalClassName: IL10N::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			);
			$this->assertSame($on, $controller->index()->getData()['screenPop']);
		}

		// A finder that cannot be built leaves it untold, so the card asks as before.
		$this->settingsService->method('getSettings')->willReturn([]);
		$this->assertNull($this->controller->index()->getData()['screenPop']);
	}//end testIndexCarriesWhetherTheScreenPopCanBeOn()

	public function testGetUserSettingsReturnsSettings(): void {
		$this->settingsService->method('getUserSettings')->willReturn(
			[
				'notify_assignments' => true,
			]
		);

		$response = $this->controller->getUserSettings();

		$data = $response->getData();
		$this->assertTrue(condition: $data['notify_assignments']);
	}//end testGetUserSettingsReturnsSettings()

	/**
	 * Test that the settings read payload no longer carries the removed
	 * REST API token / OAuth admin maps (remove-dead-rest-api-auth).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/remove-dead-rest-api-auth/tasks.md#task-4.2
	 */
	public function testIndexExcludesRemovedTokenAndOauthMaps(): void {
		$this->settingsService->method('getSettings')->willReturn(['register' => '1']);

		$response = $this->controller->index();

		$data = $response->getData();
		$this->assertArrayNotHasKey(key: 'apiTokens', array: $data);
		$this->assertArrayNotHasKey(key: 'oauthConfig', array: $data);
	}//end testIndexExcludesRemovedTokenAndOauthMaps()

	/**
	 * A re-import that OpenRegister completed without rejecting anything is a success.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function testReimportReportsSuccessWhenNothingWasRejected(): void {
		$this->settingsService->method('loadSettings')->with(true)->willReturn([
			'registers' => [['id' => 18]],
			'schemas' => [['id' => 47], ['id' => 72]],
			'failed' => ['schemas' => []],
		]);
		$this->settingsService->method('getSettings')->willReturn(['register' => '18']);

		$data = $this->controller->reimport()->getData();

		$this->assertTrue(condition: $data['success']);
		$this->assertSame(expected: 'Configuration re-imported successfully', actual: $data['message']);
		$this->assertSame(expected: 2, actual: $data['result']['schemas']);
		$this->assertSame(expected: [], actual: $data['result']['rejectedSchemas']);
	}//end testReimportReportsSuccessWhenNothingWasRejected()

	/**
	 * A schema OpenRegister refused is a failed re-import, and the response names it.
	 *
	 * Regression for 2026-09-26: sixteen schemas were rejected for a missing
	 * slug and the endpoint still answered "re-imported successfully".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function testReimportNamesTheSchemasOpenRegisterRejected(): void {
		$this->settingsService->method('loadSettings')->willReturn([
			'registers' => [['id' => 18]],
			'schemas' => [['id' => 47]],
			'failed' => [
				'schemas' => [
					['key' => 'partyFieldSet', 'slug' => 'partyFieldSet', 'error' => "imported schema fragment is missing a 'slug'"],
					['key' => 'survey', 'slug' => 'survey', 'error' => "imported schema fragment is missing a 'slug'"],
				],
			],
		]);
		$this->settingsService->method('getSettings')->willReturn([]);

		$response = $this->controller->reimport();
		$data = $response->getData();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertFalse(condition: $data['success']);
		// The l10n double returns the untranslated template, so the message is
		// checked for being the rejection template, not for the substituted slugs.
		$this->assertStringContainsString(needle: 'rejected %1$s schema(s): %2$s', haystack: $data['message']);
		$this->assertSame(
			expected: ['partyFieldSet', 'survey'],
			actual: array_column($data['result']['rejectedSchemas'], 'slug')
		);
		$this->assertStringContainsString(needle: 'missing a', haystack: $data['result']['rejectedSchemas'][0]['error']);
	}//end testReimportNamesTheSchemasOpenRegisterRejected()
}//end class
