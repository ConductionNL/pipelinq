<?php

/**
 * Pipelinq PreferencesController.
 *
 * Generic per-user key/value preferences, backed by Nextcloud IConfig
 * user values. Used by shared @conduction/nextcloud-vue widgets (e.g.
 * CnSupportDialog's "seen" flag) that need to persist a small per-user
 * UI flag cross-device without a bespoke endpoint per feature.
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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Per-user preferences controller.
 *
 * @spec openspec/specs/admin-settings/spec.md#REQ-AS-011
 */
class PreferencesController extends Controller {
	/**
	 * The app setting that, set to `false`, keeps the first-visit walkthrough from opening on its own.
	 */
	public const WALKTHROUGH_AUTOSTART_KEY = 'walkthrough_autostart';

	/**
	 * The walkthrough's `completionConfigKey` as this endpoint stores it (sanitised).
	 */
	private const WALKTHROUGH_SEEN_KEY = 'walkthroughseenversion';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IConfig $config The Nextcloud config (user values).
	 * @param IUserSession $userSession The user session.
	 * @param IAppConfig|null $appConfig Reads the walkthrough autostart setting.
	 * @param IAppManager|null $appManager Reads the installed app version.
	 */
	public function __construct(
		IRequest $request,
		private readonly IConfig $config,
		private readonly IUserSession $userSession,
		private readonly ?IAppConfig $appConfig=null,
		private readonly ?IAppManager $appManager=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Read a per-user preference value.
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @NoAdminRequired
	 * @spec            openspec/changes/reverse-2026-05-26-be-settings/tasks.md#task-1
	 */
	public function getPreference(string $key): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$safeKey = $this->sanitizeKey(key: $key);
		if ($safeKey === '') {
			return new JSONResponse(data: ['message' => 'Invalid key'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$value = $this->config->getUserValue(
			userId: $user->getUID(),
			appName: AppIdentity::APP_ID,
			key: 'pref_' . $safeKey,
			default: ''
		);

		$stored = null;
		if ($value !== '') {
			$stored = $value;
		}

		if ($stored === null && $safeKey === self::WALKTHROUGH_SEEN_KEY) {
			$stored = $this->walkthroughSeenWithoutAutostart();
		}

		return new JSONResponse(data: ['value' => $stored]);
	}//end getPreference()

	/**
	 * Write a per-user preference value. An empty value clears it.
	 *
	 * @param string $key The preference key (kebab/alphanumeric).
	 * @param string $value The value to store (empty string clears it).
	 *
	 * @return JSONResponse `{value: string|null}`.
	 *
	 * @NoAdminRequired
	 * @spec            openspec/changes/reverse-2026-05-26-be-settings/tasks.md#task-2
	 */
	public function setPreference(string $key, string $value = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$safeKey = $this->sanitizeKey(key: $key);
		if ($safeKey === '') {
			return new JSONResponse(data: ['message' => 'Invalid key'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$this->storePreference(userId: $user->getUID(), key: 'pref_' . $safeKey, value: $value);

		return new JSONResponse(data: ['value' => $this->valueOrNull(value: $value)]);
	}//end setPreference()

	/**
	 * The value a preference answers with: null for the empty string, which means "not set".
	 *
	 * @param string $value The stored or submitted value.
	 *
	 * @return string|null The value, or null when it is empty.
	 */
	private function valueOrNull(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end valueOrNull()

	/**
	 * Save a user's preference, or delete it when the value is empty.
	 *
	 * @param string $userId The user.
	 * @param string $key    The stored key, with its `pref_` prefix.
	 * @param string $value  The value; '' deletes the preference.
	 *
	 * @return void
	 */
	private function storePreference(string $userId, string $key, string $value): void {
		if ($value === '') {
			$this->config->deleteUserValue(userId: $userId, appName: AppIdentity::APP_ID, key: $key);
			return;
		}

		$this->config->setUserValue(userId: $userId, appName: AppIdentity::APP_ID, key: $key, value: $value);
	}//end storePreference()

	/**
	 * Every preference the signed-in user has stored, as `GET /api/preferences/{key}` would answer each.
	 *
	 * Keyed by the sanitised key the endpoint stores under (`columnstickets`,
	 * `cnsavedviewmenu`), each the stored string. A key the user never set is
	 * absent, which reads as `{value: null}`. The walkthrough-seen fallback the
	 * endpoint applies is applied here too, so a carried answer and a fetched
	 * one never differ. Null when nobody is signed in.
	 *
	 * @return array<string, string>|null The stored values by key, or null.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	public function storedPreferences(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $this->withWalkthroughFallback(values: $this->storedValues(uid: $user->getUID()));
	}//end storedPreferences()

	/**
	 * The user's stored `pref_` values by sanitised key, skipping empty values and unsafe keys.
	 *
	 * @param string $uid The signed-in user's id.
	 *
	 * @return array<string, string> The stored values by key.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function storedValues(string $uid): array {
		$values = [];
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $stored) {
			$key = $this->preferenceKeyOf(stored: $stored);
			if ($key === null) {
				continue;
			}

			$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $stored, default: '');
			if ($value !== '') {
				$values[$key] = $value;
			}
		}

		return $values;
	}//end storedValues()

	/**
	 * The preference key a stored config key carries, or null when it is no safe `pref_` key.
	 *
	 * @param string $stored The config key as stored.
	 *
	 * @return string|null The sanitised key, or null.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function preferenceKeyOf(string $stored): ?string {
		if (str_starts_with($stored, 'pref_') === false) {
			return null;
		}

		$key = substr($stored, offset: 5);
		if ($key === '' || $this->sanitizeKey(key: $key) !== $key) {
			return null;
		}

		return $key;
	}//end preferenceKeyOf()

	/**
	 * Add the walkthrough-seen fallback when the user stored no seen version.
	 *
	 * @param array<string, string> $values The stored values by key.
	 *
	 * @return array<string, string> The values, with the fallback when it applies.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function withWalkthroughFallback(array $values): array {
		if (isset($values[self::WALKTHROUGH_SEEN_KEY]) === true) {
			return $values;
		}

		$fallback = $this->walkthroughSeenWithoutAutostart();
		if ($fallback !== null) {
			$values[self::WALKTHROUGH_SEEN_KEY] = $fallback;
		}

		return $values;
	}//end withWalkthroughFallback()

	/**
	 * The seen version a user without one reads when the walkthrough does not start on its own.
	 *
	 * With the app setting `walkthrough_autostart` at `false` (a demo or story
	 * set sets it), a user who never saw the tour reads the installed version
	 * as seen, so neither the first-visit nor the version-bump tour covers the
	 * page. Nothing is written: the tour stays available as a replay from the
	 * user settings, and the setting back at `true` restores the first visit.
	 *
	 * @return string|null The installed app version, or null when the tour starts as usual.
	 *
	 * @spec openspec/changes/walkthrough-autostart-setting/specs/pipelinq-walkthrough/spec.md
	 */
	private function walkthroughSeenWithoutAutostart(): ?string {
		if ($this->appConfig === null || $this->appManager === null) {
			return null;
		}

		$autostart = $this->appConfig->getValueString(AppIdentity::APP_ID, self::WALKTHROUGH_AUTOSTART_KEY, 'true');
		if (strtolower(trim($autostart)) !== 'false') {
			return null;
		}

		$version = $this->appManager->getAppVersion(appId: AppIdentity::APP_ID);
		if ($version === '') {
			return null;
		}

		return $version;
	}//end walkthroughSeenWithoutAutostart()

	/**
	 * Restrict keys to a safe charset so callers cannot reach arbitrary
	 * IConfig user values outside the `pref_` namespace.
	 *
	 * @param string $key The raw key.
	 *
	 * @return string The sanitised key, or '' when nothing safe remains.
	 */
	private function sanitizeKey(string $key): string {
		$safe = preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key));
		return substr((string)$safe, offset: 0, length: 59);
	}//end sanitizeKey()
}//end class
