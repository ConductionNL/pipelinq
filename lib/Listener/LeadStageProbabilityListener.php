<?php

/**
 * Pipelinq LeadStageProbabilityListener.
 *
 * A lead that moves to another stage takes that stage's probability.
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
 * Stage probability mapping (pipeline scenarios 43-45). The lead's stored
 * `probability` is the stage-denormalised value the recency-decayed
 * `winProbability` calculation reads, so a move to a stage that carries a
 * probability writes it on the lead; a stage without one leaves the lead's
 * value as it is, and a write that stays in its stage changes nothing.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
 */
class LeadStageProbabilityListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the pipeline.
	 * @param IAppConfig             $appConfig     The register and schema ids.
	 * @param LoggerInterface        $logger        For an unreadable pipeline.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Set the probability of a lead that enters a stage with one.
	 *
	 * @param Event $event The update about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = $event->getNewObject();
		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($leadSchema === '' || (string)$entity->getSchema() !== $leadSchema) {
			return;
		}

		$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$old = (array)($event->getOldObject()?->getObject() ?? []);
		$stageName = $this->enteredStage(data: $data, old: $old);
		if ($stageName === '') {
			return;
		}

		$probability = $this->stageProbability(
			pipeline: $this->pipeline(pipelineId: (string)$data['pipeline']),
			stageName: $stageName
		);
		if ($probability === null || ($data['probability'] ?? null) === $probability) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), ['probability' => $probability]));
	}//end handle()

	/**
	 * The stage the write moves the lead into, or '' when it stays put.
	 *
	 * @param array<string, mixed> $data The lead as it will be stored.
	 * @param array<string, mixed> $old  The lead as it was.
	 *
	 * @return string The stage's name.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	private function enteredStage(array $data, array $old): string {
		$stageName = (string)($data['stage'] ?? '');
		$pipelineId = (string)($data['pipeline'] ?? '');
		if ($stageName === '' || $pipelineId === '') {
			return '';
		}

		$samePipeline = (string)($old['pipeline'] ?? '') === $pipelineId;
		if ($samePipeline === true && (string)($old['stage'] ?? '') === $stageName) {
			return '';
		}

		return $stageName;
	}//end enteredStage()

	/**
	 * The probability of the named stage, when it carries a valid one.
	 *
	 * @param array<string, mixed> $pipeline  The pipeline.
	 * @param string               $stageName The stage's name.
	 *
	 * @return int|null The probability (0-100), or null.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	private function stageProbability(array $pipeline, string $stageName): ?int {
		foreach ((array)($pipeline['stages'] ?? []) as $stage) {
			if (is_array($stage) === false || (string)($stage['name'] ?? '') !== $stageName) {
				continue;
			}

			$value = $stage['probability'] ?? null;
			if (is_numeric($value) === false || (float)$value < 0 || (float)$value > 100) {
				return null;
			}

			return (int)round((float)$value);
		}

		return null;
	}//end stageProbability()

	/**
	 * Read the pipeline the lead sits in.
	 *
	 * @param string $pipelineId The pipeline uuid.
	 *
	 * @return array<string, mixed> The pipeline, or empty when it cannot be read.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	private function pipeline(string $pipelineId): array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pipeline_schema', '');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$entity = $this->objectService->find(id: $pipelineId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->warning('LeadStageProbabilityListener: pipeline not readable', ['pipeline' => $pipelineId, 'exception' => $e->getMessage()]);
			return [];
		}

		if ($entity === null) {
			return [];
		}

		return (array)$entity->getObject();
	}//end pipeline()
}//end class
