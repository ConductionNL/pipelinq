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
use OCA\Pipelinq\Kernel\Contracts\IncomingCallFinderInterface;
use OCA\Pipelinq\Service\Cti\ScreenPopRecord;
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
	 * Stub settings service.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settingsService;

	/**
	 * Stub container.
	 *
	 * @var ContainerInterface
	 */
	private ContainerInterface $container;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createStub(type: SettingsService::class);
		$this->container       = $this->createStub(type: ContainerInterface::class);
		$this->controller      = $this->controllerWith(container: $this->container);
	}//end setUp()

	/**
	 * A controller for a signed-in admin over the given container.
	 *
	 * @param ContainerInterface $container The container the controller reads services from.
	 *
	 * @return SettingsController The controller.
	 */
	private function controllerWith(ContainerInterface $container): SettingsController {
		$appManager = $this->createStub(type: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$groupManager = $this->createStub(type: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);
		$user = $this->createStub(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createStub(type: IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new SettingsController(
			request: $this->createStub(type: IRequest::class),
			container: $container,
			appManager: $appManager,
			groupManager: $groupManager,
			settingsService: $this->settingsService,
			userSession: $userSession,
			l10n: $l10n,
			logger: $this->createStub(type: LoggerInterface::class),
		);
	}//end controllerWith()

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
	 * The settings answer says whether the screen pop can be on, and says yes when it cannot tell.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function testIndexSaysWhetherTheScreenPopCanBeOn(): void {
		$this->settingsService->method('getSettings')->willReturn([]);
		$finder = $this->createStub(type: IncomingCallFinderInterface::class);
		$finder->method('isPossible')->willReturnOnConsecutiveCalls(false, true);
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($finder): object {
				if ($id !== IncomingCallFinderInterface::class) {
					throw new \RuntimeException(message: 'unexpected ' . $id);
				}

				return $finder;
			}
		);

		$this->assertFalse(condition: $this->controller->index()->getData()['screenPopPossible']);
		$this->assertTrue(condition: $this->controller->index()->getData()['screenPopPossible']);
	}//end testIndexSaysWhetherTheScreenPopCanBeOn()

	/**
	 * When the finder cannot be had, the card is told to ask, as it always did.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function testIndexSaysTheScreenPopIsPossibleWhenItCannotTell(): void {
		$this->settingsService->method('getSettings')->willReturn([]);
		$this->container->method('get')->willThrowException(new \RuntimeException(message: 'not registered'));

		$this->assertTrue(condition: $this->controller->index()->getData()['screenPopPossible']);
	}//end testIndexSaysTheScreenPopIsPossibleWhenItCannotTell()

	/**
	 * The page's answer is the endpoint's answer without the screen pop check, and asks no OpenRegister-backed service.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/page-renders-without-openregister-reads/specs/admin-settings/spec.md#requirement-the-app-page-renders-without-waiting-on-openregister
	 */
	public function testPageAnswerReadsNoOpenRegisterBackedService(): void {
		$this->settingsService->method('getSettings')->willReturn(['register' => '1', 'lead_stale_threshold_days' => '9']);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ScreenPopRecord::class)
			->willThrowException(new \RuntimeException(message: 'not registered'));

		$answer = $this->controllerWith(container: $container)->pageAnswer();

		$this->assertArrayNotHasKey(key: 'screenPopPossible', array: $answer);
		$this->assertSame(expected: ['register' => '1', 'lead_stale_threshold_days' => '9'], actual: $answer['config']);
		$this->assertSame(expected: 9, actual: $answer['leadStaleThresholdDays']);
		$this->assertTrue(condition: $answer['isAdmin']);
	}//end testPageAnswerReadsNoOpenRegisterBackedService()

	/**
	 * The page carries the recorded screen pop answer, so the card need not ask; with no record it leaves the key out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function testPageAnswerCarriesTheRecordedScreenPop(): void {
		$this->settingsService->method('getSettings')->willReturn([]);
		$record = $this->createStub(type: ScreenPopRecord::class);
		$record->method('possible')->willReturnOnConsecutiveCalls(false, true, null);
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($record): object {
				if ($id !== ScreenPopRecord::class) {
					throw new \RuntimeException(message: 'unexpected ' . $id);
				}

				return $record;
			}
		);

		$this->assertFalse(condition: $this->controller->pageAnswer()['screenPopPossible']);
		$this->assertTrue(condition: $this->controller->pageAnswer()['screenPopPossible']);
		$this->assertArrayNotHasKey(key: 'screenPopPossible', array: $this->controller->pageAnswer());
	}//end testPageAnswerCarriesTheRecordedScreenPop()

	/**
	 * Test getUserSettings returns user settings.
	 *
	 * @return void
	 */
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
		$this->settingsService->method('loadSettings')->willReturnMap([
			[
				true,
				[
					'registers' => [['id' => 18]],
					'schemas' => [['id' => 47], ['id' => 72]],
					'failed' => ['schemas' => []],
				],
			],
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
