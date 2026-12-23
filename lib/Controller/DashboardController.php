<?php

/**
 * Pipelinq DashboardController.
 *
 * Controller for serving the Pipelinq SPA dashboard page.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\MenuStructureInterface;
use OCA\Pipelinq\Kernel\Contracts\SemanticHandoffServiceInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;

/**
 * Controller for the Pipelinq dashboard.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */
class DashboardController extends Controller {
	/**
	 * The semantic kind a case answers to, whichever app implements it.
	 */
	private const KIND_CASE = 'https://openregister.app/ns#Case';

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_seen_version';

	/**
	 * The app setting holding the install's own manifest delta (a story's labels and layout).
	 */
	public const MANIFEST_DELTA_KEY = 'manifest_delta';

	/**
	 * The app setting that, set to `false`, keeps the first-open support note ("Steun Pipelinq") from opening for anyone.
	 */
	public const SUPPORT_NOTE_KEY = 'show_support_note';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IInitialState $initialState The initial state the page hands to the frontend.
	 * @param IAppConfig $appConfig The app configuration.
	 * @param MenuStructureInterface $menuStructure How the stored structure settings read.
	 * @param IAppManager $appManager Reads the installed app version.
	 * @param SemanticHandoffServiceInterface $handoffService Finds where the installed case app keeps its cases.
	 * @param PreferencesController|null $preferences Reads the walkthrough preferences the page carries.
	 * @param SettingsController|null    $settings    Reads the settings answer the page carries.
	 * @param ContainerInterface|null    $container   Resolves the setup controller, the session and the group manager only when the page renders.
	 */
	public function __construct(
		IRequest $request,
		private readonly IInitialState $initialState,
		private readonly IAppConfig $appConfig,
		private readonly MenuStructureInterface $menuStructure,
		private readonly IAppManager $appManager,
		private readonly SemanticHandoffServiceInterface $handoffService,
		private readonly ?PreferencesController $preferences=null,
		private readonly ?SettingsController $settings=null,
		private readonly ?ContainerInterface $container=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Render the main dashboard page.
	 *
	 * The structure settings travel with the page as initial state. The
	 * frontend builds its navigation before anything renders, so it has to
	 * know the structure and the modules without a round trip.
	 *
	 * The installed version travels as `version`: the user settings footer
	 * prints it, and the bundle reads it at run time because a build cannot
	 * know the version it is released as (`appVersionDefine` in
	 * @conduction/nextcloud-vue/webpack).
	 *
	 * Where cases live travels as `case_target`: the register and schema of
	 * whichever installed app implements the case kind, or an empty map when
	 * none does. The ticket page reads them as `@config.caseRegister` and
	 * `@config.caseSchema` to show the decisions on the case a ticket became.
	 *
	 * The two walkthrough preferences the shell reads on every page travel
	 * lazily as `walkthrough_preferences`, so that boot burst loses two
	 * requests (filinq#2644, learniq#3047).
	 *
	 * Every preference the reader stored travels lazily as `user_preferences`
	 * (`{values: {<stored key>: <value>}}`): nextcloud-vue answers its
	 * preference reads from it (the menu's saved views, each list's columns),
	 * so those requests leave the boot burst.
	 *
	 * The `GET /api/settings` answer travels lazily as `settings`: the shell
	 * mounts only once the settings store holds it, so reading it from the
	 * page instead of a round trip takes one request wave off every page's
	 * boot (DONE-5 speed rule, 7 Dec 2026).
	 *
	 * @return TemplateResponse The template response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @spec            openspec/changes/reverse-2026-05-26-be-dashboard-pipeline/tasks.md#task-1
	 * @spec            openspec/changes/simple-structure-profile/specs/navigation-ia/spec.md#REQ-NIA-101
	 * @spec            openspec/changes/simple-tour-and-readable-labels/specs/navigation-ia/spec.md#requirement-the-user-settings-show-the-installed-app-version-req-nia-108
	 * @spec            openspec/specs/ticket-decisions/spec.md#requirement-decisions-on-the-linked-case-show-on-the-ticket-req-tdt-002
	 */
	public function page(): TemplateResponse {
		$this->initialState->provideInitialState(
			MenuStructureInterface::KEY,
			$this->menuStructure->normalise(
				stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructureInterface::KEY, '')
			)
		);
		$this->initialState->provideInitialState(
			MenuStructureInterface::MODULES_KEY,
			$this->menuStructure->normaliseModules(
				stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructureInterface::MODULES_KEY, '')
			)
		);

		$this->initialState->provideInitialState(
			'version',
			$this->appManager->getAppVersion(appId: AppIdentity::APP_ID)
		);

		$caseTarget = [];
		$location = $this->handoffService->implementerLocation(kindUri: self::KIND_CASE);
		if ($location !== null) {
			$caseTarget = ['caseRegister' => $location['register'], 'caseSchema' => $location['schema']];
		}

		$this->initialState->provideInitialState('case_target', $caseTarget);
		$this->initialState->provideInitialState(self::MANIFEST_DELTA_KEY, $this->manifestDelta());
		$this->initialState->provideInitialState(self::SUPPORT_NOTE_KEY, $this->showsSupportNote());
		$this->initialState->provideLazyInitialState('walkthrough_preferences', fn (): ?array => $this->walkthroughPreferences());
		// Speed: an administrator's page carries the setup status, so the shell skips GET /api/setup/status.
		if ($this->container !== null) {
			$this->initialState->provideLazyInitialState('setup_status', fn (): ?array => $this->setupStatusAnswer());
		}

		$this->initialState->provideLazyInitialState('settings', fn (): ?array => $this->settingsAnswer());
		$this->initialState->provideLazyInitialState('user_preferences', fn (): ?array => $this->userPreferences());

		return new TemplateResponse(AppIdentity::APP_ID, 'index');
	}//end page()

	/**
	 * Whether the first-open support note may open: only the app setting `show_support_note` = `false` turns it off.
	 *
	 * An install (a demo, a customer that already pays) sets it with
	 * `occ config:app:set pipelinq show_support_note --value=false`; every
	 * other value, and no value, keeps the note.
	 *
	 * @return bool True when the note may open.
	 */
	private function showsSupportNote(): bool {
		$stored = strtolower(trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SUPPORT_NOTE_KEY, 'true')));

		return $stored !== 'false';
	}//end showsSupportNote()

	/**
	 * The install's own manifest delta, or an empty map when none is set or it is not a JSON object.
	 *
	 * An install (a demo story, a customer) can rename and remove menu items and
	 * retitle pages without Buildiq: the app setting `manifest_delta` holds a keyed
	 * structural delta in the format Buildiq writes, and the bundle merges it over
	 * the built manifest at boot, before Buildiq's own override.
	 *
	 * @return array<string, mixed> The delta.
	 *
	 * @spec openspec/specs/navigation-ia/spec.md
	 */
	private function manifestDelta(): array {
		$stored = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::MANIFEST_DELTA_KEY, ''));
		if ($stored === '') {
			return [];
		}

		$delta = json_decode($stored, true);
		if (is_array($delta) === false || array_is_list($delta) === true) {
			return [];
		}

		return $delta;
	}//end manifestDelta()

	/**
	 * The two walkthrough preferences the shell reads on every page, or null when either read fails.
	 *
	 * The CnAppRoot of nextcloud-vue reads `walkthrough_preferences` (`{seen,
	 * progress}`, each the stored value or null) before it asks `GET
	 * /api/preferences/{key}` for them; carried here, those two requests leave
	 * the page's boot burst. Read through the preferences controller, so the
	 * key sanitising and the signed-in user are the endpoint's own. Null means
	 * the shell asks the endpoint as before.
	 *
	 * @return array{seen: string|null, progress: string|null}|null The preferences, or null.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function walkthroughPreferences(): ?array {
		if ($this->preferences === null) {
			return null;
		}

		$seen     = $this->preferenceValue(response: $this->preferences->getPreference(key: self::WALKTHROUGH_KEY));
		$progress = $this->preferenceValue(response: $this->preferences->getPreference(key: self::WALKTHROUGH_KEY.'-progress'));
		if ($seen === false || $progress === false) {
			return null;
		}

		return ['seen' => $seen, 'progress' => $progress];
	}//end walkthroughPreferences()

	/**
	 * The reader's stored preferences in the shape nextcloud-vue reads from the page, or null.
	 *
	 * `values` is always a JSON object (an empty map too), because the library
	 * only answers from a carried object; null means it asks the endpoint.
	 *
	 * @return array{values: object}|null The carried preferences, or null.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function userPreferences(): ?array {
		if ($this->preferences === null) {
			return null;
		}

		try {
			$values = $this->preferences->storedPreferences();
		} catch (\Throwable $e) {
			return null;
		}

		if ($values === null) {
			return null;
		}

		return ['values' => (object) $values];
	}//end userPreferences()

	/**
	 * The document `GET /api/setup/status` answers an administrator, or null for anyone else or on failure.
	 *
	 * Only a full administrator gets it; anyone else, a delegated admin included, is left to ask the endpoint,
	 * which decides. Null also means the shell asks, so a page never fails on it.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function setupStatusAnswer(): ?array {
		try {
			$user = $this->container?->get(IUserSession::class)->getUser();
			if ($user === null || $this->container->get(IGroupManager::class)->isAdmin($user->getUID()) !== true) {
				return null;
			}

			$response = $this->container->get(SetupController::class)->status();
		} catch (\Throwable $e) {
			return null;
		}

		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end setupStatusAnswer()

	/**
	 * The answer `GET /api/settings` gives the signed-in user, or null when it is not a plain answer.
	 *
	 * The endpoint's own read, so the config map, `openRegisters` and
	 * `isAdmin` are exactly what the settings store would have fetched.
	 * Null means the store asks the endpoint as before.
	 *
	 * @return array<string, mixed>|null The settings answer, or null.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function settingsAnswer(): ?array {
		if ($this->settings === null) {
			return null;
		}

		try {
			$response = $this->settings->index();
		} catch (\Throwable $e) {
			return null;
		}

		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end settingsAnswer()

	/**
	 * The stored value a `GET /api/preferences/{key}` answer carries, or false when it is not a plain answer.
	 *
	 * @param JSONResponse $response The preferences endpoint's answer.
	 *
	 * @return string|null|false The value (null when unset), or false on a failed read.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function preferenceValue(JSONResponse $response): string|null|false {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false || array_key_exists('value', $data) === false) {
			return false;
		}

		if (is_string($data['value']) === false) {
			return null;
		}

		return $data['value'];
	}//end preferenceValue()
}//end class
