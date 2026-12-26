<?php

/**
 * Pipelinq LeadStageEntry.
 *
 * The pipeline stage a lead update moves the lead onto.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the stage row a lead update lands on, for the listeners that follow a
 * stage move (probability, status). A write that stays in its stage, a stage
 * the pipeline does not know, or a pipeline that cannot be read gives null.
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */
class LeadStageEntry {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the pipeline.
	 * @param IAppConfig             $appConfig     The register and schema ids.
	 * @param LoggerInterface        $logger        For an unreadable pipeline.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The lead save and the stage it enters, or null when the update moves no lead to a known stage.
	 *
	 * @param Event $event The event a listener received.
	 *
	 * @return array{save: ObjectSave, stage: array<string, mixed>}|null The save and the stage row.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	public function entered(Event $event): ?array {
		$save = $this->leadUpdate(event: $event);
		if ($save === null) {
			return null;
		}

		$data = $save->object;
		if ($this->stageChanged(data: $data, old: $save->old()) === false) {
			return null;
		}

		$stage = $this->stage(pipelineId: (string)$data['pipeline'], stageName: (string)$data['stage']);
		if ($stage === null) {
			return null;
		}

		return ['save' => $save, 'stage' => $stage];
	}//end entered()

	/**
	 * The lead an updating event writes, or null for another event or schema.
	 *
	 * @param Event $event The event a listener received.
	 *
	 * @return ObjectSave|null The lead save.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectSave::from is the pure reader of the object a save carries.
	 */
	private function leadUpdate(Event $event): ?ObjectSave {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return null;
		}

		return ObjectSave::from(event: $event, schemaId: $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', ''));
	}//end leadUpdate()

	/**
	 * Whether the write moves the lead to another stage.
	 *
	 * @param array<string, mixed> $data The lead as it will be stored.
	 * @param array<string, mixed> $old  The lead as it is stored now.
	 *
	 * @return bool True when it lands on another stage of a pipeline.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	private function stageChanged(array $data, array $old): bool {
		$stageName  = (string)($data['stage'] ?? '');
		$pipelineId = (string)($data['pipeline'] ?? '');
		if ($stageName === '' || $pipelineId === '') {
			return false;
		}

		return (string)($old['pipeline'] ?? '') !== $pipelineId || (string)($old['stage'] ?? '') !== $stageName;
	}//end stageChanged()

	/**
	 * The stage row of a pipeline, by name.
	 *
	 * @param string $pipelineId The pipeline's id.
	 * @param string $stageName  The stage's name.
	 *
	 * @return array<string, mixed>|null The stage, or null when the pipeline or the stage is not there.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	private function stage(string $pipelineId, string $stageName): ?array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$entity = $this->objectService->find(id: $pipelineId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->warning('LeadStageEntry: pipeline not readable', ['pipeline' => $pipelineId, 'exception' => $e->getMessage()]);
			return null;
		}

		return $this->stageNamed(stages: (array)($entity?->getObject()['stages'] ?? []), stageName: $stageName);
	}//end stage()

	/**
	 * The stage with a given name in a pipeline's stages.
	 *
	 * @param array<mixed> $stages    The pipeline's stages.
	 * @param string       $stageName The stage's name.
	 *
	 * @return array<string, mixed>|null The stage, or null when none carries the name.
	 */
	private function stageNamed(array $stages, string $stageName): ?array {
		foreach ($stages as $stage) {
			if (is_array($stage) === true && (string)($stage['name'] ?? '') === $stageName) {
				return $stage;
			}
		}

		return null;
	}//end stageNamed()
}//end class
