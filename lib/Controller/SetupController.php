<?php

/**
 * Pipelinq first-time setup contract (ADR-042).
 *
 * Backs the abstract CnSetupWizard. Pipelinq's only required choice is the
 * reporting currency (consumed by the commercial dashboard's currency
 * formatting); register mapping and ingest are optional. Reports per-step
 * completion, persists config, and runs any optional server-side actions.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Service\Setup\DemoDataSetup;
use OCA\Pipelinq\Service\SettingsValueGuard;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * First-time setup status + actions for the abstract setup wizard.
 *
 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
 */
class SetupController extends Controller {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var int
	 */
	private const SETUP_VERSION = 1;

	/**
	 * App-config key holding the setup version at which an administrator
	 * closed or finished the setup wizard.
	 *
	 * Written by the `dismiss-setup` action (manifest `setup.dismissAction`)
	 * and reported as `dismissed` by `status()`, so the wizard stays closed in
	 * every browser instead of only the one that closed it. It answers no
	 * step: an open optional step stays open, and the admin card can still
	 * run the wizard again.
	 *
	 * @var string
	 */
	private const DISMISSED_VERSION_KEY = 'setup_dismissed_version';

	/**
	 * Constructor.
	 *
	 * @param string $appName The app id.
	 * @param IRequest $request The request.
	 * @param IAppConfig $appConfig App-config reader/writer.
	 * @param SettingsServiceInterface $settingsService Register/schema + default-data provisioning.
	 * @param DemoDataSetup $demoData The wizard's demo-data step: choices, seeding and the recorded decision.
	 * @param IAppManager $appManager App installed/enabled lookup for integration detection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IAppConfig $appConfig,
		private readonly SettingsServiceInterface $settingsService,
		private readonly DemoDataSetup $demoData,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Report per-step setup status for the wizard.
	 *
	 * ⚠️ THE RESPONSE MUST CARRY AN ENTRY FOR EVERY `manifest.setup.steps[].id`.
	 *
	 * `useSetupStatus` (nextcloud-vue) builds its unmet lists by walking the
	 * MANIFEST's step list and looking each id up in the `steps` map returned
	 * here. A manifest step this endpoint does not mention resolves to
	 * `{}` → `done: false` → it counts as unmet FOREVER, because no action any
	 * operator can take will ever make this endpoint report it.
	 *
	 * `CnAppRoot` then auto-opens `CnSetupWizard` as a full `modal-mask` over
	 * the shell whenever `requiredUnmet` is empty but `optionalUnmet` is not,
	 * and its dismissal is persisted in **localStorage** only. So a permanently
	 * unmet optional step means: every operator, on every fresh browser
	 * profile, in perpetuity, gets the app covered by the setup wizard —
	 * including every Playwright test, each of which runs in a fresh context.
	 *
	 * This endpoint used to report 4 ids while the manifest declared 7. The
	 * three it omitted (`welcome`, `demo-data`, `done`) were unmet forever, and
	 * that is what covered the app: verified in a real browser against a fully
	 * provisioned instance that was, at the same moment, returning
	 * `completed: true` from this very method.
	 *
	 * `welcome` and `done` are prose (`info` / `summary`); there is nothing for
	 * a server to complete, so they are reported done unconditionally. Newer
	 * nextcloud-vue also filters non-actionable steps out of the unmet lists,
	 * but reporting them keeps this contract true for any consumer version.
	 *
	 * `dismissed` carries the setup version the wizard was closed at, or false
	 * when nobody closed it. nextcloud-vue keeps the wizard closed while that
	 * version is at least the manifest's `setup.version`, so a version bump
	 * opens it again.
	 *
	 * @return DataResponse `{ version, completed, dismissed, steps: { <id>: { done } } }`.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 * @spec openspec/specs/first-time-setup/spec.md
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function status(): DataResponse {
		$steps        = $this->stepStates();
		$currencyDone = $steps['currency']['done'];
		if ($currencyDone === true) {
			$this->appConfig->setValueString($this->appName, 'setup_completed_version', (string)self::SETUP_VERSION);
		}

		return new DataResponse(
			[
				'version' => self::SETUP_VERSION,
				'completed' => $currencyDone,
				'dismissed' => $this->dismissedVersion(),
				// The choice step reads its options from here: it declares
				// `optionsSource: datasets` and no options of its own, so a
				// dataset missing from this list is a dataset nobody can pick.
				'datasets' => $this->demoData->choices(),
				// Exactly the ids of `manifest.setup.steps`, asserted by
				// SetupControllerStatusContractTest. Provisioning is not a step:
				// it is an admin settings action.
				'steps' => $steps,
			]
		);
	}//end status()

	/**
	 * Whether each setup step is done, keyed by the step id.
	 *
	 * @return array<string, array{done: bool}> The steps.
	 */
	private function stepStates(): array {
		return [
			'welcome' => ['done' => true],
			'demo-data' => ['done' => $this->demoData->isDecided()],
			// Currency is the single REQUIRED step — once set the app is usable.
			'currency' => ['done' => $this->config(key: 'currency') !== ''],
			// Organisation step done once the operator has named the organisation.
			'organisation' => ['done' => $this->config(key: 'receipt_company_name') !== ''],
			// The till and integrations steps are optional; each is done once one of its fields is set.
			'pos' => ['done' => $this->anyConfigured(keys: ['receipt_printer_host', 'receipt_email_sender'])],
			'integrations' => ['done' => $this->anyConfigured(keys: ['billing_handoff_manager_group'])],
			'done' => ['done' => true],
		];
	}//end stepStates()

	/**
	 * Whether any of the given app config keys holds a value.
	 *
	 * @param list<string> $keys The app config keys.
	 *
	 * @return bool True when at least one key is set.
	 */
	private function anyConfigured(array $keys): bool {
		foreach ($keys as $key) {
			if ($this->config(key: $key) !== '') {
				return true;
			}
		}

		return false;
	}//end anyConfigured()

	/**
	 * Persist app-config values from a `choice` / `config-fields` step.
	 *
	 * @return DataResponse `{ success }`.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function saveConfig(): DataResponse {
		// 🔴 THE DATASET IS VALIDATED BEFORE IT IS STORED. Everything else here
		// is written as posted, because a `config-fields` step declares its own
		// keys and this endpoint cannot know them. The dataset is different:
		// the seed step reads it back and acts on it, so an unknown value would
		// surface a step later with no clue why.
		$refusal = $this->demoData->refuseUnknownDataset(dataset: $this->request->getParam(DemoDataSetup::DATASET_KEY));
		if ($refusal !== null) {
			return $refusal;
		}

		// The organisation step posts the IBAN the quote prints: the same
		// mod-97 refusal as the admin settings, before anything is stored.
		$refused = (new SettingsValueGuard())->refusalMessage(data: $this->request->getParams());
		if ($refused !== null) {
			return new DataResponse(['success' => false, 'message' => $refused], Http::STATUS_BAD_REQUEST);
		}

		foreach ($this->request->getParams() as $key => $value) {
			if ($key === '_route') {
				continue;
			}

			$stored = json_encode($value);
			if (is_scalar($value) === true) {
				$stored = (string)$value;
			}

			$this->appConfig->setValueString($this->appName, (string)$key, $stored);
		}

		return new DataResponse(['success' => true]);
	}//end saveConfig()

	/**
	 * Run a privileged server-side setup action (pipelinq has no required action).
	 *
	 * @param string $actionId The action id.
	 *
	 * @return DataResponse `{ success, message }`.
	 *
	 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(AdminSettings::class)]
	public function runAction(string $actionId): DataResponse {
		if ($actionId === 'provision-register') {
			return $this->provisionRegister();
		}

		// `seed-demo-data` is the id the step used before it asked WHICH
		// dataset, and it still means "seed the one this app builds". Kept so
		// an older manifest, a runbook or a script that posts it keeps working.
		if ($actionId === 'load-demo-data') {
			return $this->demoData->load(posted: $this->request->getParam('dataset'));
		}

		if ($actionId === 'seed-demo-data') {
			return $this->demoData->seed();
		}

		if ($actionId === 'skip-demo-data') {
			return $this->demoData->skip();
		}

		if ($actionId === 'dismiss-setup') {
			return $this->dismissSetup();
		}

		return new DataResponse(
			['success' => false, 'message' => 'Unknown setup action: ' . $actionId],
			Http::STATUS_NOT_FOUND,
		);
	}//end runAction()

	/**
	 * Import the pipelinq register + schemas and (re)create the default
	 * pipelines, skills, lead sources and request channels.
	 *
	 * This mirrors the InitializeSettings repair step that runs on install, but
	 * is invokable on demand from the wizard so an admin who only enabled
	 * OpenRegister AFTER pipelinq (when the install-time repair skipped
	 * provisioning) can complete setup without a CLI repair run. Idempotent —
	 * loadSettings/createDefault* are no-ops when the data already exists.
	 *
	 * @return DataResponse `{ success, message }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function provisionRegister(): DataResponse {
		if ($this->appManager->isInstalled('openregister') === false) {
			return new DataResponse(
				['success' => false, 'message' => 'OpenRegister is not installed — install and enable it, then run this step.'],
				Http::STATUS_PRECONDITION_FAILED,
			);
		}

		try {
			return new DataResponse(['success' => true, 'message' => $this->provisionDefaults()]);
		} catch (\Throwable $e) {
			$this->logger->error('Pipelinq setup provisioning failed', ['exception' => $e->getMessage()]);
			return new DataResponse(
				['success' => false, 'message' => 'Provisioning failed: ' . $e->getMessage()],
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}//end try
	}//end provisionRegister()

	/**
	 * Load the register settings and create the default pipelines and skills.
	 *
	 * @return string The message that says what was provisioned.
	 */
	private function provisionDefaults(): string {
		$result = $this->settingsService->loadSettings(force: false);
		$registerCount = count($result['registers'] ?? []);
		$schemaCount = count($result['schemas'] ?? []);

		$this->settingsService->createDefaultPipelines();
		$this->settingsService->createDefaultSkills();

		return sprintf(
			'Provisioned %d register(s) and %d schema(s); default pipelines and skills are ready.',
			$registerCount,
			$schemaCount,
		);
	}//end provisionDefaults()


	/**
	 * Record that an administrator closed or finished the setup wizard.
	 *
	 * CnAppRoot posts this once (`{ finished }`) when the wizard is closed or
	 * finished. Only the setup version is stored: the open optional steps keep
	 * their state, because closing the wizard is not a choice of example data
	 * or an organisation name.
	 *
	 * @return DataResponse `{ success, dismissed }`.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function dismissSetup(): DataResponse {
		$this->appConfig->setValueString(
			$this->appName,
			self::DISMISSED_VERSION_KEY,
			(string)self::SETUP_VERSION
		);

		return new DataResponse(['success' => true, 'dismissed' => self::SETUP_VERSION]);
	}//end dismissSetup()

	/**
	 * The setup version the wizard was closed at, or false when it never was.
	 *
	 * @return int|false The stored version, or false.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function dismissedVersion(): int|false {
		$stored = $this->config(key: self::DISMISSED_VERSION_KEY);
		if ($stored === '' || ctype_digit($stored) === false) {
			return false;
		}

		return (int)$stored;
	}//end dismissedVersion()

	/**
	 * Read a pipelinq app-config string value.
	 *
	 * @param string $key The config key.
	 *
	 * @return string The value, or '' when unset.
	 */
	private function config(string $key): string {
		return $this->appConfig->getValueString($this->appName, $key, '');
	}//end config()
}//end class
