<?php

/**
 * Pipelinq PipelineStageCounter.
 *
 * Reads a pipeline and counts the items in one of its stages, for the stage limit.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a pipeline and counts the items in one of its stages.
 *
 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
 */
class PipelineStageCounter {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     The app configuration.
	 * @param LoggerInterface        $logger        The logger.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	public function __construct(
		private ObjectServiceInterface $objectService,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read the pipeline the item sits in.
	 *
	 * @param string $pipelineId The pipeline uuid.
	 *
	 * @return array<string, mixed> The pipeline, or empty when it cannot be read.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	public function pipeline(string $pipelineId): array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$entity = $this->objectService->find(id: $pipelineId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->warning('StageLimitGuard: pipeline not readable', ['pipeline' => $pipelineId, 'exception' => $e->getMessage()]);
			return [];
		}

		if ($entity === null) {
			return [];
		}

		return (array)$entity->getObject();
	}//end pipeline()

	/**
	 * The pipeline's mappings, each with a slug and a column property.
	 *
	 * A pipeline without propertyMappings boards what the board shows for it
	 * (pipelineEntitySlugs, UNSCOPED_SLUGS in PipelineBoard.vue): its legacy
	 * entityType, or leads and requests, each on `stage`.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return array<int, array{schemaSlug: string, columnProperty: string}> The mappings.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	public function mappings(array $pipeline): array {
		if (empty($pipeline['propertyMappings']) === true) {
			return $this->unscopedMappings(entityType: (string)($pipeline['entityType'] ?? ''));
		}

		$mappings = [];
		foreach ((array)($pipeline['propertyMappings'] ?? []) as $mapping) {
			$slug = (string)(((array)$mapping)['schemaSlug'] ?? '');
			if ($slug === '') {
				continue;
			}

			$column = (string)(((array)$mapping)['columnProperty'] ?? '');
			if ($column === '') {
				$column = 'stage';
			}

			$mappings[] = ['schemaSlug' => $slug, 'columnProperty' => $column];
		}

		return $mappings;
	}//end mappings()

	/**
	 * The mappings of a pipeline that declares none, on the `stage` column.
	 *
	 * @param string $entityType The pipeline's legacy entityType, or ''.
	 *
	 * @return array<int, array{schemaSlug: string, columnProperty: string}> The mappings.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	private function unscopedMappings(string $entityType): array {
		$slugs = ['lead', 'request'];
		if ($entityType !== '' && $entityType !== 'both') {
			$slugs = [$entityType];
		}

		return array_map(
			static fn (string $slug): array => ['schemaSlug' => $slug, 'columnProperty' => 'stage'],
			$slugs
		);
	}//end unscopedMappings()

	/**
	 * Count the pipeline's items already in a stage, across its mapped types.
	 *
	 * @param PipelineStageEntry $entry The pipeline, its uuid and the stage.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	public function countInStage(PipelineStageEntry $entry): int {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$count = 0;
		foreach ($this->mappings(pipeline: $entry->pipeline) as $mapping) {
			$filters = $this->filtersFor(slug: $mapping['schemaSlug']);
			if ($filters === null) {
				continue;
			}

			$filters += ['register' => $register, 'pipeline' => $entry->pipelineId, $mapping['columnProperty'] => $entry->stageName];
			try {
				$count += $this->objectService->count(['filters' => $filters]);
			} catch (Throwable $e) {
				$this->logger->warning('StageLimitGuard: counting a stage failed', ['stage' => $entry->stageName, 'exception' => $e->getMessage()]);
			}
		}

		return $count;
	}//end countInStage()

	/**
	 * The schema filter for a mapped slug; a ticket subtype narrows the ticket schema.
	 *
	 * @param string $slug The mapped slug.
	 *
	 * @return array<string, string>|null The filters, or null when the schema is not configured.
	 */
	private function filtersFor(string $slug): ?array {
		$type = $slug;
		$filters = [];
		if (in_array($slug, StageLimitGuard::TICKET_SUBTYPES, true) === true) {
			$type = 'ticket';
			$filters['ticketType'] = $slug;
		}

		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $type.'_schema', '');
		if ($schema === '') {
			return null;
		}

		return ['schema' => $schema] + $filters;
	}//end filtersFor()
}//end class
