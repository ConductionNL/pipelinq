<?php

/**
 * Pipelinq SettingsController.
 *
 * Controller for managing Pipelinq application settings.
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
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\IncomingCallFinderInterface;
use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Service\Cti\ScreenPopRecord;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Controller for Pipelinq settings.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/changes/archive/2026-06-14-admin-settings/tasks.md#task-3
 */
class SettingsController extends Controller {
	use OpenRegisterServiceLookup;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ContainerInterface $container The container.
	 * @param IAppManager $appManager The app manager.
	 * @param IGroupManager $groupManager The group manager.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param IUserSession $userSession The user session.
	 * @param IL10N $l10n The localization service.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly IGroupManager $groupManager,
		private SettingsServiceInterface $settingsService,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Get current Pipelinq settings.
	 *
	 * @return JSONResponse The settings response.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/changes/archive/2026-06-14-admin-settings/tasks.md#task-3
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$response = $this->answer();
		$response['screenPopPossible'] = $this->screenPopPossible();

		return new JSONResponse(data: $response);
	}//end index()

	/**
	 * The settings answer the app page carries as initial state.
	 *
	 * The same answer as index(), except that `screenPopPossible` comes only
	 * from the record the last configuration read left in app config: the
	 * live check reads an OpenRegister object, and the page must not wait on
	 * OpenRegister to render. With no record the key is left out and the
	 * incoming-call card asks the server itself.
	 *
	 * @return array<string, mixed> The settings answer.
	 *
	 * @spec openspec/changes/page-renders-without-openregister-reads/specs/admin-settings/spec.md#requirement-the-app-page-renders-without-waiting-on-openregister
	 */
	public function pageAnswer(): array {
		$answer   = $this->answer();
		$possible = $this->recordedScreenPop();
		if ($possible !== null) {
			$answer['screenPopPossible'] = $possible;
		}

		return $answer;
	}//end pageAnswer()

	/**
	 * Whether the screen pop can be on, from the app-config record only, or null when none.
	 *
	 * @return bool|null The recorded answer, or null.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	private function recordedScreenPop(): ?bool {
		try {
			return $this->container->get(ScreenPopRecord::class)->possible();
		} catch (\Throwable) {
			return null;
		}
	}//end recordedScreenPop()

	/**
	 * The settings answer from app config and the current user only.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function answer(): array {
		$user = $this->userSession->getUser();
		$isAdmin = $user !== null && $this->groupManager->isAdmin($user->getUID());

		$config = $this->settingsService->getSettings();

		return [
			'success' => true,
			'openRegisters' => in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()),
			'isAdmin' => $isAdmin,
			'config' => $config,
			// Surfaced as a top-level camelCase property so the Vue settings
			// store can read it without parsing the raw config map (REQ-LM-002).
			'leadStaleThresholdDays' => (int)($config['lead_stale_threshold_days'] ?? 14),
		];
	}//end answer()

	/**
	 * Whether the screen pop can be on for any agent of this install.
	 *
	 * The page carries this answer, so the incoming-call card does not ask
	 * `GET /api/cti/incoming-call` on an install where the answer is always
	 * "not enabled" (perf-K1, 7 Dec 2026). When it cannot be told, true: the
	 * card then asks, as it always did.
	 *
	 * @return bool False only when no agent can get a screen pop.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	private function screenPopPossible(): bool {
		try {
			return $this->container->get(IncomingCallFinderInterface::class)->isPossible();
		} catch (\Throwable) {
			return true;
		}
	}//end screenPopPossible()

	/**
	 * Update Pipelinq settings — the canonical instance-wide write.
	 *
	 * This is the ADR-066 canonical write verb, matching
	 * {@see \OCA\OpenRegister\AppHost\Controller\GenericSettingsControllerBase::update()}.
	 * Pipelinq does NOT adopt `\OCA\OpenRegister\AppHost\Routes::standard()`,
	 * and it ships its own SettingsController — so
	 * `AppHost\Bootstrap::aliasControllerUnlessLeafDefinesIt()` never aliases
	 * the generic in and this leaf owes the method itself. Measured on the dev
	 * instance 2026-08-08, before this change: `PUT /api/settings` answered
	 * **405 Method Not Allowed** (no PUT route existed), not a 500.
	 *
	 * Scope: INSTANCE-WIDE. The write goes to
	 * {@see SettingsService::updateSettings()}, which persists the app-config
	 * map (`register`, `*_schema`, `export.*`, thresholds, …) shared by every
	 * user of the instance. It deliberately does NOT touch the per-user
	 * surface served by {@see updateUserSettings()} — that is a different
	 * scope with a different (non-admin) auth posture.
	 *
	 * Auth: the AuthorizedAdminSetting posture, identical to {@see create()}.
	 * An instance-wide write must never inherit the non-admin posture of the
	 * per-user write or of the {@see index()} read.
	 *
	 * Attribute syntax is deliberately NOT written out in this docblock:
	 * gate-5 (route-auth) decides by grepping the lines above the signature,
	 * so a comment quoting the attribute would satisfy the gate on its own and
	 * a later deletion of the real attribute would still report PASS. The
	 * posture is asserted properly, by reflection, in
	 * tests/Unit/Controller/SettingsControllerWriteTest.php.
	 *
	 * @return JSONResponse The updated settings response.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(): JSONResponse {
		$data = $this->request->getParams();

		// A refused value is a 400 with the service's own message, not a 500.
		// The only refusal today is a raw Matomo token written into the
		// credential REFERENCE field (marketing-search-intelligence): the
		// admin has to be told what to do instead, and an unhandled throw
		// would tell them only that saving failed.
		try {
			$config = $this->settingsService->updateSettings($data);
		} catch (UnexpectedValueException $e) {
			return new JSONResponse(['success' => false, 'error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(
			[
				'success' => true,
				'config' => $config,
			]
		);
	}//end update()

	/**
	 * Legacy alias for {@see update()} — `POST /api/settings`.
	 *
	 * The canonical AppHost route table keeps `settings#create` for the
	 * fleet's pre-ADR-066 `index/create/load` dialect, and pipelinq has live
	 * callers on it (`src/store/modules/settings.js::saveSettings()`), so the
	 * POST verb stays reachable and behaviourally identical (ADR-029).
	 *
	 * The attribute is repeated deliberately: Nextcloud's SecurityMiddleware
	 * evaluates the attributes of the DISPATCHED method only, so delegating to
	 * `update()` does not carry `update()`'s posture across.
	 *
	 * @return JSONResponse The updated settings response.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(): JSONResponse {
		return $this->update();
	}//end create()

	/**
	 * Re-import the Pipelinq configuration from the JSON file.
	 *
	 * @return JSONResponse The re-import result.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function reimport(): JSONResponse {
		try {
			$result = $this->settingsService->loadSettings(force: true);
			return $this->reimported(result: $result);
		} catch (\Exception $e) {
			$this->logger->error('SettingsController::reimport failed', ['exception' => $e]);
			return new JSONResponse(
				[
					'success' => false,
					'message' => $this->l10n->t('An unexpected error occurred'),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end reimport()

	/**
	 * The answer to a finished import: success only when OpenRegister rejected no schema.
	 *
	 * @param array<string, mixed> $result What the import reported.
	 *
	 * @return JSONResponse
	 */
	private function reimported(array $result): JSONResponse {
		// A schema OpenRegister rejects is not an exception here: the
		// ImportHandler logs it, lists it under `failed.schemas` and
		// imports the rest. Counting only what arrived turned sixteen
		// missing schemas into "re-imported successfully" on 2026-09-26
		// (four fragments shipped without a slug), so the rejections
		// decide `success` and are named in the message.
		$rejected = $this->rejectedSchemas(result: $result);
		$message = $this->l10n->t('Configuration re-imported successfully');
		if ($rejected !== []) {
			$message = $this->l10n->t(
				'Configuration re-imported, but OpenRegister rejected %1$s schema(s): %2$s',
				[count($rejected), implode(', ', array_column($rejected, 'slug'))]
			);
		}

		return new JSONResponse(
			[
				'success' => ($rejected === []),
				'message' => $message,
				'config' => $this->settingsService->getSettings(),
				'result' => [
					'registers' => count($result['registers'] ?? []),
					'schemas' => count($result['schemas'] ?? []),
					'rejectedSchemas' => $rejected,
				],
			]
		);
	}//end reimported()

	/**
	 * The schemas OpenRegister refused during an import, as slug and reason.
	 *
	 * @param array $result The ConfigurationService import result.
	 *
	 * @return array<int, array{slug: string, error: string}>
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function rejectedSchemas(array $result): array {
		$failed = $result['failed']['schemas'] ?? [];
		if (is_array($failed) === false) {
			return [];
		}

		$rejected = [];
		foreach ($failed as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$rejected[] = [
				'slug' => (string)($entry['slug'] ?? $entry['key'] ?? ''),
				'error' => (string)($entry['error'] ?? ''),
			];
		}

		return $rejected;
	}//end rejectedSchemas()

	/**
	 * Get user settings for the current user.
	 *
	 * @return JSONResponse The user settings response.
	 *
	 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-settings/tasks.md#task-7
	 */
	#[NoAdminRequired]
	public function getUserSettings(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			data: $this->settingsService->getUserSettings(userId: $user->getUID())
		);
	}//end getUserSettings()

	/**
	 * Update user settings for the current user.
	 *
	 * @return JSONResponse The updated user settings response.
	 *
	 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-settings/tasks.md#task-8
	 */
	#[NoAdminRequired]
	public function updateUserSettings(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['message' => 'Not logged in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$data = $this->request->getParams();

		return new JSONResponse(
			data: $this->settingsService->updateUserSettings(userId: $user->getUID(), data: $data)
		);
	}//end updateUserSettings()
}//end class
