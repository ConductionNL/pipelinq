<?php

/**
 * Unit tests for DashboardController.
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

use OCA\Pipelinq\Controller\DashboardController;
use OCA\Pipelinq\Controller\PreferencesController;
use OCA\Pipelinq\Controller\SettingsController;
use OCA\Pipelinq\Controller\SetupController;
use OCA\Pipelinq\Kernel\Contracts\MenuStructureInterface;
use OCA\Pipelinq\Service\AdministratorSetupStatus;
use OCA\Pipelinq\Service\SemanticHandoffService;
use OCA\Pipelinq\Service\Settings\MenuStructure;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for DashboardController.
 */
class DashboardControllerTest extends TestCase {
	/**
	 * Test page returns TemplateResponse.
	 *
	 * @return void
	 */
	public function testPageReturnsTemplateResponse(): void {
		$request = $this->createMock(IRequest::class);
		$controller = new DashboardController(
			$request,
			$this->createMock(IInitialState::class),
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
		);

		$response = $controller->page();

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
	}//end testPageReturnsTemplateResponse()

	/**
	 * The page hands the installed version to the frontend, which the user
	 * settings footer prints (it read "pipelinq 0.1.0" from package.json).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/simple-tour-and-readable-labels/specs/navigation-ia/spec.md#requirement-the-user-settings-show-the-installed-app-version-req-nia-108
	 */
	public function testPageProvidesTheInstalledVersion(): void {
		$provided = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->once())
			->method('getAppVersion')
			->with('pipelinq')
			->willReturn('0.5.13-beta');

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$appManager,
			$this->createMock(SemanticHandoffService::class),
		);
		$controller->page();

		$this->assertSame('0.5.13-beta', ($provided['version'] ?? null));
	}//end testPageProvidesTheInstalledVersion()

	/**
	 * The page hands the menu structure and its modules to the frontend under their own keys.
	 *
	 * @return void
	 */
	public function testPageProvidesTheMenuStructureAndItsModules(): void {
		$provided = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
		);
		$controller->page();

		$this->assertArrayHasKey(MenuStructureInterface::KEY, $provided);
		$this->assertArrayHasKey(MenuStructureInterface::MODULES_KEY, $provided);
	}//end testPageProvidesTheMenuStructureAndItsModules()

	/**
	 * What the page says about where cases live, for a given answer of the
	 * installed case app.
	 *
	 * @param array{register: string, schema: string}|null $location The resolved location.
	 *
	 * @return mixed The `case_target` initial state.
	 */
	private function caseTargetFor(?array $location): mixed {
		$provided = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);
		$handoff = $this->createMock(SemanticHandoffService::class);
		$handoff->expects($this->once())
			->method('implementerLocation')
			->with('https://openregister.app/ns#Case')
			->willReturn($location);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$handoff,
		);
		$controller->page();

		$this->assertArrayHasKey('case_target', $provided);

		return $provided['case_target'];
	}//end caseTargetFor()

	/**
	 * The page names the register and schema of the installed case app, under
	 * the keys the ticket page's `@config.caseRegister` and `@config.caseSchema`
	 * read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ticket-decisions/spec.md#requirement-decisions-on-the-linked-case-show-on-the-ticket-req-tdt-002
	 */
	public function testPageNamesWhereTheInstalledCaseAppKeepsItsCases(): void {
		$this->assertSame(
			['caseRegister' => 'cases', 'caseSchema' => 'case-file'],
			$this->caseTargetFor(location: ['register' => 'cases', 'schema' => 'case-file'])
		);
	}//end testPageNamesWhereTheInstalledCaseAppKeepsItsCases()

	/**
	 * Without a case app the map is empty, so the tokens stay unresolved and
	 * the ticket page mounts no list for a case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ticket-decisions/spec.md#requirement-decisions-on-the-linked-case-show-on-the-ticket-req-tdt-002
	 */
	public function testPageNamesNoCaseTargetWithoutACaseApp(): void {
		$this->assertSame([], $this->caseTargetFor(location: null));
	}//end testPageNamesNoCaseTargetWithoutACaseApp()
	/**
	 * The page carries the two walkthrough preferences lazily, as the preferences endpoint answers them.
	 *
	 * @return void
	 */
	public function testPageCarriesTheWalkthroughPreferences(): void {
		$lazy         = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnMap(
			[
				['anna', 'pipelinq', 'pref_walkthroughseenversion', '', '1'],
				['anna', 'pipelinq', 'pref_walkthroughseenversion-progress', '', ''],
			]
		);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
			new PreferencesController($this->createMock(IRequest::class), $config, $session),
		);
		$controller->page();

		$this->assertArrayHasKey('walkthrough_preferences', $lazy);
		$this->assertSame(['seen' => '1', 'progress' => null], $lazy['walkthrough_preferences']());
	}//end testPageCarriesTheWalkthroughPreferences()

	/**
	 * Signed out, the preferences endpoint refuses, so the page carries nothing and the shell asks as before.
	 *
	 * @return void
	 */
	public function testNoUserCarriesNoWalkthroughPreferences(): void {
		$lazy         = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
			new PreferencesController($this->createMock(IRequest::class), $this->createMock(IConfig::class), $session),
		);
		$controller->page();

		$this->assertNull($lazy['walkthrough_preferences']());
		$this->assertNull(actual: $lazy['user_preferences']());
	}//end testNoUserCarriesNoWalkthroughPreferences()

	/**
	 * The page carries every stored preference as `{values: {...}}`, an object even when empty.
	 *
	 * @return void
	 */
	public function testPageCarriesTheUserPreferences(): void {
		$this->assertSame(
			expected: '{"values":{"columnstickets":"{\\"columns\\":[\\"title\\"]}"}}',
			actual: json_encode($this->userPreferencesFor(stored: ['pref_columnstickets' => '{"columns":["title"]}']))
		);
		$this->assertSame(expected: '{"values":{}}', actual: json_encode($this->userPreferencesFor(stored: [])));
	}//end testPageCarriesTheUserPreferences()

	/**
	 * The `user_preferences` initial state for a signed-in user with these stored values.
	 *
	 * @param array<string, string> $stored The stored user values by config key.
	 *
	 * @return mixed The carried state.
	 */
	private function userPreferencesFor(array $stored): mixed {
		$lazy         = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserKeys')->willReturn(array_keys($stored));
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, mixed $default=''): mixed => ($stored[$key] ?? $default)
		);

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $initialState,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			menuStructure: new MenuStructure(),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			handoffService: $this->createMock(originalClassName: SemanticHandoffService::class),
			preferences: new PreferencesController(request: $this->createMock(originalClassName: IRequest::class), config: $config, userSession: $session),
		);
		$controller->page();

		$this->assertArrayHasKey(key: 'user_preferences', array: $lazy);

		return $lazy['user_preferences']();
	}//end userPreferencesFor()

	/**
	 * The page carries the settings answer lazily, as SettingsController::pageAnswer() gives it.
	 *
	 * @return void
	 */
	public function testPageCarriesTheSettingsAnswer(): void {
		$answer = ['success' => true, 'openRegisters' => true, 'isAdmin' => false, 'config' => ['register' => '7'], 'leadStaleThresholdDays' => 14];
		$this->assertSame(expected: $answer, actual: $this->settingsStateFor(answer: $answer));
	}//end testPageCarriesTheSettingsAnswer()

	/**
	 * A failing settings read leaves the state empty, so the store asks the endpoint.
	 *
	 * @return void
	 */
	public function testFailingSettingsCarryNothing(): void {
		$this->assertNull(actual: $this->settingsStateFor(answer: new \RuntimeException(message: 'register missing')));
	}//end testFailingSettingsCarryNothing()

	/**
	 * The page never calls the settings endpoint itself, whose screen pop check reads OpenRegister.
	 *
	 * @return void
	 */
	public function testPageDoesNotCallTheSettingsEndpoint(): void {
		$settings = $this->createMock(originalClassName: SettingsController::class);
		$settings->expects($this->never())->method('index');
		$settings->method('pageAnswer')->willReturn(['success' => true]);
		$this->assertSame(expected: ['success' => true], actual: $this->settingsStateWith(settings: $settings));
	}//end testPageDoesNotCallTheSettingsEndpoint()

	/**
	 * The lazy `settings` initial state for a given page answer.
	 *
	 * @param array|\Throwable $answer What SettingsController::pageAnswer() answers or throws.
	 *
	 * @return mixed The state the page would carry.
	 */
	private function settingsStateFor(array|\Throwable $answer): mixed {
		$settings = $this->createMock(originalClassName: SettingsController::class);
		if ($answer instanceof \Throwable) {
			$settings->method('pageAnswer')->willThrowException($answer);
		} else {
			$settings->method('pageAnswer')->willReturn($answer);
		}

		return $this->settingsStateWith(settings: $settings);
	}//end settingsStateFor()

	/**
	 * The lazy `settings` initial state the page carries with this settings controller.
	 *
	 * @param SettingsController $settings The settings controller double.
	 *
	 * @return mixed The state the page would carry.
	 */
	private function settingsStateWith(SettingsController $settings): mixed {
		$lazy         = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $initialState,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			menuStructure: new MenuStructure(),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			handoffService: $this->createMock(originalClassName: SemanticHandoffService::class),
			settings: $settings,
		);
		$controller->page();

		return $lazy['settings']();
	}//end settingsStateWith()

	/**
	 * The `manifest_delta` initial state for a stored app setting.
	 *
	 * @param string $stored The stored `manifest_delta` value.
	 *
	 * @return mixed The provided initial state.
	 */
	private function manifestDeltaFor(string $stored): mixed {
		$provided = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($key === 'manifest_delta' ? $stored : $default)
		);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$appConfig,
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
		);
		$controller->page();

		$this->assertArrayHasKey('manifest_delta', $provided);

		return $provided['manifest_delta'];
	}//end manifestDeltaFor()

	/**
	 * A stored delta travels with the page as a map.
	 *
	 * @return void
	 */
	public function testPageCarriesTheStoredManifestDelta(): void {
		$this->assertSame(
			['menu' => [['id' => 'Clients', 'label' => 'Personen']]],
			$this->manifestDeltaFor(stored: '{"menu":[{"id":"Clients","label":"Personen"}]}')
		);
	}//end testPageCarriesTheStoredManifestDelta()

	/**
	 * No setting, broken JSON or a list all carry an empty map, so the bundle merges nothing.
	 *
	 * @return void
	 */
	public function testPageCarriesAnEmptyDeltaForNothingUsable(): void {
		$this->assertSame([], $this->manifestDeltaFor(stored: ''));
		$this->assertSame([], $this->manifestDeltaFor(stored: '{not json'));
		$this->assertSame([], $this->manifestDeltaFor(stored: '[1,2]'));
	}//end testPageCarriesAnEmptyDeltaForNothingUsable()

	/**
	 * The `show_support_note` initial state for a stored app setting (null: not set).
	 *
	 * @param string|null $stored The stored value, or null when the setting is absent.
	 *
	 * @return mixed The provided initial state.
	 */
	private function supportNoteFor(?string $stored): mixed {
		$provided     = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($key === 'show_support_note' && $stored !== null ? $stored : $default)
		);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$appConfig,
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
		);
		$controller->page();

		$this->assertArrayHasKey('show_support_note', $provided);

		return $provided['show_support_note'];
	}//end supportNoteFor()

	/**
	 * The support note opens unless the install set `show_support_note` to false.
	 *
	 * @return void
	 */
	public function testPageCarriesWhetherTheSupportNoteMayOpen(): void {
		$this->assertTrue($this->supportNoteFor(stored: null));
		$this->assertTrue($this->supportNoteFor(stored: 'true'));
		$this->assertTrue($this->supportNoteFor(stored: ''));
		$this->assertFalse($this->supportNoteFor(stored: 'false'));
		$this->assertFalse($this->supportNoteFor(stored: ' FALSE '));
	}//end testPageCarriesWhetherTheSupportNoteMayOpen()

	/**
	 * The lazy initial states of a page built with the given readers.
	 *
	 * @param PreferencesController|null $preferences The preferences reader.
	 *
	 * @return array<string, \Closure> The lazy states by key.
	 */
	private function lazyStatesWith(?PreferencesController $preferences): array {
		$lazy         = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $data) use (&$lazy): void {
				$lazy[$key] = $data;
			}
		);

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $initialState,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			menuStructure: new MenuStructure(),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			handoffService: $this->createMock(originalClassName: SemanticHandoffService::class),
			preferences: $preferences,
		);
		$controller->page();

		return $lazy;
	}//end lazyStatesWith()

	/**
	 * Without the preferences and settings readers every lazy state is null.
	 *
	 * @return void
	 */
	public function testWithoutReadersTheLazyStatesAreNull(): void {
		$lazy = $this->lazyStatesWith(preferences: null);

		$this->assertNull($lazy['walkthrough_preferences']());
		$this->assertNull($lazy['user_preferences']());
		$this->assertNull($lazy['settings']());
	}//end testWithoutReadersTheLazyStatesAreNull()

	/**
	 * A failing stored-preferences read carries nothing.
	 *
	 * @return void
	 */
	public function testAFailingPreferencesReadCarriesNothing(): void {
		$preferences = $this->createMock(originalClassName: PreferencesController::class);
		$preferences->expects($this->once())->method('storedPreferences')->willThrowException(new \RuntimeException('config down'));

		$this->assertNull($this->lazyStatesWith(preferences: $preferences)['user_preferences']());
	}//end testAFailingPreferencesReadCarriesNothing()

	/**
	 * Render the page with a container answering these users and status; return the lazy `setup_status` answer.
	 *
	 * @param bool         $isAdmin  Whether the signed-in user is an administrator.
	 * @param DataResponse $status   What the setup controller answers.
	 * @param bool         $signedIn Whether anybody is signed in.
	 *
	 * @return mixed What the page hands the shell under `setup_status`.
	 */
	private function setupStatusState(bool $isAdmin, DataResponse $status, bool $signedIn=true): mixed {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('sanne');
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$setup = $this->createMock(SetupController::class);
		$setup->method('status')->willReturn($status);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([[IUserSession::class, $session], [IGroupManager::class, $groups], [SetupController::class, $setup]]);

		$lazy         = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $fn) use (&$lazy): void {
				$lazy[$key] = $fn;
			}
		);

		$controller = new DashboardController(
			$this->createMock(IRequest::class),
			$initialState,
			$this->createMock(IAppConfig::class),
			new MenuStructure(),
			$this->createMock(IAppManager::class),
			$this->createMock(SemanticHandoffService::class),
			null,
			null,
			new AdministratorSetupStatus($container),
		);
		$controller->page();

		return $lazy['setup_status']();
	}//end setupStatusState()

	/**
	 * An administrator's page carries the setup status document, so the shell skips the request.
	 *
	 * @return void
	 */
	public function testAnAdministratorsPageCarriesTheSetupStatus(): void {
		$document = ['version' => 1, 'completed' => false, 'steps' => ['welcome' => ['done' => true]]];

		$this->assertSame($document, $this->setupStatusState(isAdmin: true, status: new DataResponse($document)));
	}//end testAnAdministratorsPageCarriesTheSetupStatus()

	/**
	 * Anyone else, nobody signed in and a failed read carry null: the shell asks the endpoint.
	 *
	 * @return void
	 */
	public function testAnyoneElseOrAFailedReadCarriesNoSetupStatus(): void {
		$ok = new DataResponse(['version' => 1]);

		$this->assertNull($this->setupStatusState(isAdmin: false, status: $ok));
		$this->assertNull($this->setupStatusState(isAdmin: true, status: $ok, signedIn: false));
		$this->assertNull($this->setupStatusState(isAdmin: true, status: new DataResponse(['message' => 'no'], 500)));
	}//end testAnyoneElseOrAFailedReadCarriesNoSetupStatus()
}//end class
