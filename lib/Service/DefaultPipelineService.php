<?php

/**
 * Pipelinq DefaultPipelineService.
 *
 * Service for creating default pipelines in the Pipelinq application.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Service for creating default pipelines.
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-default-pipelines-mvp
 */
class DefaultPipelineService {
	use InjectedObjectService;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param PipelineStageData $stageData The stage data provider.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param SystemAccountRunnerInterface $systemAccount The account the writes run as when nobody is signed in.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private PipelineStageData $stageData,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly SystemAccountRunnerInterface $systemAccount,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Create the default pipelines when the register holds no pipeline at all.
	 *
	 * An instance that has pipelines of its own (an example set's, or ones an
	 * admin made) does not get the defaults back after they were removed.
	 *
	 * A repair step (`occ upgrade`, app install) runs with nobody signed in,
	 * and OpenRegister refuses an Anonymous write. Then the pipelines are
	 * written as the pipelinq system account, with OpenRegister's checks on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 * @spec openspec/specs/pipeline/spec.md
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-default-pipelines-are-only-created-in-an-empty-register
	 */
	public function createDefaultPipelines(): void {
		try {
			$this->systemAccount->runAsCurrentOrSystem(fn () => $this->createDefaultPipelinesAsCaller());
		} catch (\Exception $e) {
			$this->logger->error('Pipelinq: Failed to create default pipelines', ['exception' => $e->getMessage()]);
		}
	}//end createDefaultPipelines()

	/**
	 * Create the default pipelines when the register holds none, as the active user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-default-pipelines-are-only-created-in-an-empty-register
	 */
	private function createDefaultPipelinesAsCaller(): void {
		$registerId = $this->registerResolver->resolve();
		$pipelineSchemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');

		if ($registerId === '' || $pipelineSchemaId === '') {
			$this->logger->warning(
				'Pipelinq: Cannot create default pipelines -- register or pipeline schema not configured'
			);
			return;
		}

		try {
			$this->createWhenEmpty(registerId: $registerId, schemaId: $pipelineSchemaId);
		} catch (\Exception $e) {
			$this->logger->error('Pipelinq: Failed to create default pipelines', ['exception' => $e->getMessage()]);
		}//end try
	}//end createDefaultPipelinesAsCaller()

	/**
	 * Create the default pipelines unless the register already holds a pipeline.
	 *
	 * @param string $registerId The register ID.
	 * @param string $schemaId The pipeline schema ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-default-pipelines-are-only-created-in-an-empty-register
	 */
	private function createWhenEmpty(string $registerId, string $schemaId): void {
		$objectService = $this->getObjectService();

		$existing = $objectService->findAll(
			['filters' => ['register' => $registerId, 'schema' => $schemaId], 'limit' => 1]
		);

		if (empty($existing) === false) {
			$this->logger->info('Pipelinq: The register has pipelines, skipping the default pipelines');
			return;
		}

		$this->saveDefaultPipelines(registerId: $registerId, schemaId: $schemaId);
	}//end createWhenEmpty()

	/**
	 * Save the sales pipeline and the service requests pipeline.
	 *
	 * @param string $registerId The register ID.
	 * @param string $schemaId The pipeline schema ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	private function saveDefaultPipelines(string $registerId, string $schemaId): void {
		$target = [$registerId, $schemaId];
		$viewId = $this->defaultViewId();
		$currency = $this->appConfig->getValueString(AppIdentity::APP_ID, 'currency', 'EUR');

		$sales = $this->stageData->getSalesPipelineData(viewId: $viewId, currency: $currency);
		$this->savePipeline(target: $target, data: $sales);

		$serviceRequests = $this->stageData->getServiceRequestsPipelineData(viewId: $viewId);
		$this->savePipeline(target: $target, data: $serviceRequests);
	}//end saveDefaultPipelines()

	/**
	 * The configured default view ID, or null when none is set.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	private function defaultViewId(): string|null {
		// Retrieve the default view ID if available.
		$defaultViewId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'default_view', '');
		$viewId = null;
		if ($defaultViewId !== '') {
			$viewId = $defaultViewId;
		}

		return $viewId;
	}//end defaultViewId()

	/**
	 * Save a pipeline object.
	 *
	 * @param array{0: string, 1: string} $target The register ID and the pipeline schema ID.
	 * @param array                       $data   The pipeline data.
	 *
	 * @return void
	 */
	private function savePipeline(array $target, array $data): void {
		$this->getObjectService()->saveObject(
			$data,
			new ObjectSaveOptions(target: new ObjectFindTarget(register: $target[0], schema: $target[1]))
		);

		$title = $data['title'] ?? 'Unknown';
		$this->logger->info("Pipelinq: Created default {$title}");
	}//end savePipeline()
}//end class
