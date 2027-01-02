<?php

/**
 * Pipelinq InitializeSettings.
 *
 * Repair step to initialize Pipelinq registers, schemas, and default data.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/openregister-integration/spec.md#requirement-auto-configuration-on-install-repair-step
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemTagServiceInterface;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Repair step for initializing Pipelinq settings.
 *
 * @spec openspec/specs/repair-steps/spec.md
 */
class InitializeSettings implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The repair step name.
	 * @spec openspec/specs/repair-steps/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Initialize Pipelinq register and schemas via ConfigurationService';
	}//end getName()

	private const DEFAULT_LEAD_SOURCES = [
		'website',
		'email',
		'phone',
		'referral',
		'partner',
		'campaign',
		'social_media',
		'event',
		// A public tender: how a government or other buyer invites offers.
		// The demo and example data use it (pipelinq review audit).
		'tender',
		'other',
	];

	private const DEFAULT_REQUEST_CHANNELS = [
		'phone',
		'email',
		'website',
		'counter',
		'post',
	];

	/**
	 * Run the repair step.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-auto-configuration-on-install-repair-step
	 */
	#[Override]
	public function run(IOutput $output): void {
		$output->startProgress(5);

		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$this->skipWithoutOpenRegister(output: $output);
			return;
		}

		$output->info('Loading Pipelinq configuration...');
		$output->advance(1);

		$this->loadConfiguration(output: $output);
		$this->createDefaultPipelines(output: $output);
		$this->createDefaultTags(output: $output);
		$this->createDefaultSkills(output: $output);
		$output->finishProgress();
	}//end run()

	/**
	 * Warn that OpenRegister is missing and finish the progress early.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 */
	private function skipWithoutOpenRegister(IOutput $output): void {
		$output->warning('OpenRegister app is not installed -- skipping configuration import');
		$this->logger->warning('Pipelinq: OpenRegister not available, skipping register initialization');
		$output->advance(3);
		$output->finishProgress();
	}//end skipWithoutOpenRegister()

	/**
	 * Import the register and schemas through the settings service.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 */
	private function loadConfiguration(IOutput $output): void {
		try {
			$settingsService = $this->container->get(SettingsServiceInterface::class);
			$result = $settingsService->loadSettings(force: false);

			$registerCount = count($result['registers'] ?? []);
			$schemaCount = count($result['schemas'] ?? []);

			$output->info("Configuration loaded: {$registerCount} registers, {$schemaCount} schemas");
			$this->logger->info('Pipelinq: Register and schemas initialized successfully');
		} catch (\Exception $e) {
			$output->warning('Failed to load configuration: ' . $e->getMessage());
			$this->logger->error('Pipelinq initialization failed', ['exception' => $e->getMessage()]);
		}

		$output->advance(1);
	}//end loadConfiguration()

	/**
	 * Create the default pipelines if none exist.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 */
	private function createDefaultPipelines(IOutput $output): void {
		$output->info('Checking default pipelines...');
		try {
			$settingsService = $this->container->get(SettingsServiceInterface::class);
			$settingsService->createDefaultPipelines();
			$output->info('Default pipelines checked/created');
		} catch (\Exception $e) {
			$output->warning('Failed to create default pipelines: ' . $e->getMessage());
			$this->logger->error('Pipelinq default pipeline creation failed', ['exception' => $e->getMessage()]);
		}

		$output->advance(1);
	}//end createDefaultPipelines()

	/**
	 * Create the default lead sources and request channels.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 */
	private function createDefaultTags(IOutput $output): void {
		$output->info('Checking default lead sources and request channels...');
		try {
			$this->ensureDefaultTags();
			$output->info('Default lead sources and request channels checked/created');
		} catch (\Exception $e) {
			$output->warning('Failed to create default tags: ' . $e->getMessage());
			$this->logger->error('Pipelinq default tag creation failed', ['exception' => $e->getMessage()]);
		}

		$output->advance(1);
	}//end createDefaultTags()

	/**
	 * Make sure the default lead sources and request channels exist.
	 *
	 * @return void
	 */
	private function ensureDefaultTags(): void {
		$systemTagService = $this->container->get(SystemTagServiceInterface::class);
		$systemTagService->ensureDefaults(
			objectType: 'pipelinq_lead_source',
			defaults: self::DEFAULT_LEAD_SOURCES
		);
		$systemTagService->ensureDefaults(
			objectType: 'pipelinq_request_channel',
			defaults: self::DEFAULT_REQUEST_CHANNELS
		);
	}//end ensureDefaultTags()

	/**
	 * Create the default skills if none exist.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 */
	private function createDefaultSkills(IOutput $output): void {
		$output->info('Checking default skills...');
		try {
			$settingsService = $this->container->get(SettingsServiceInterface::class);
			$settingsService->createDefaultSkills();
			$output->info('Default skills checked/created');
		} catch (\Exception $e) {
			$output->warning('Failed to create default skills: ' . $e->getMessage());
			$this->logger->error(
				'Pipelinq default skill creation failed',
				['exception' => $e->getMessage()]
			);
		}

		$output->advance(1);
	}//end createDefaultSkills()
}//end class
