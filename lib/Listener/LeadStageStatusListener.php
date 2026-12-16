<?php

/**
 * Pipelinq LeadStageStatusListener.
 *
 * A lead moved to another stage takes the status that stage stands for.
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
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lead lifecycle via pipeline stages (lead-management scenarios 33-36). The
 * stage strip, the kanban and the edit form write `stage`; the lead's `status`
 * follows the stage it lands on: a closed stage marked won makes it won, any
 * other closed stage lost, and an open stage reopens a won or lost lead. The
 * lead schema's lifecycle declares win, lose and reopen, so OpenRegister
 * accepts each of these moves and records it in the audit trail. A write that
 * stays in its stage, or a stage the pipeline does not know, changes nothing.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
 */
class LeadStageStatusListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the pipeline.
	 * @param IAppConfig             $appConfig     The register and schema ids.
	 * @param LoggerInterface        $logger        For an unreadable pipeline.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Give a lead that enters another stage the status of that stage.
	 *
	 * @param Event $event The update about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity     = $event->getNewObject();
		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($leadSchema === '' || (string)$entity->getSchema() !== $leadSchema) {
			return;
		}

		$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$old  = (array)($event->getOldObject()?->getObject() ?? []);
		if ($this->stageChanged(data: $data, old: $old) === false) {
			return;
		}

		$stage = $this->stage(pipelineId: (string)$data['pipeline'], stageName: (string)$data['stage']);
		if ($stage === null) {
			return;
		}

		$status = $this->statusFor(stage: $stage);
		if ($status === (string)($data['status'] ?? '')) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), ['status' => $status]));
	}//end handle()

	/**
	 * The status a lead on this stage has.
	 *
	 * @param array<string, mixed> $stage The pipeline's stage row.
	 *
	 * @return string open, won or lost.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-lead-lifecycle-via-pipeline-stages-mvp
	 */
	private function statusFor(array $stage): string {
		if (($stage['isClosed'] ?? false) !== true) {
			return 'open';
		}

		if (($stage['isWon'] ?? false) === true) {
			return 'won';
		}

		// Every other closed stage ends the deal unsuccessfully.
		return 'lost';
	}//end statusFor()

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
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$entity = $this->objectService->find(id: $pipelineId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->warning('LeadStageStatusListener: pipeline not readable', ['pipeline' => $pipelineId, 'exception' => $e->getMessage()]);
			return null;
		}

		foreach ((array)($entity?->getObject()['stages'] ?? []) as $stage) {
			if (is_array($stage) === true && (string)($stage['name'] ?? '') === $stageName) {
				return $stage;
			}
		}

		return null;
	}//end stage()
}//end class
