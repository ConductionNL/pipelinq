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

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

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
	 * @param LeadStageEntry $stageEntry The stage a lead update enters.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	public function __construct(
		private readonly LeadStageEntry $stageEntry,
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
		$entered     = $this->stageEntry->entered(event: $event);
		$probability = $this->stageProbability(stage: $entered['stage'] ?? []);
		if ($entered === null || $probability === null || ($entered['save']->object['probability'] ?? null) === $probability) {
			return;
		}

		$entered['save']->merge(fields: ['probability' => $probability]);
	}//end handle()

	/**
	 * The probability a stage carries, when it is a valid one.
	 *
	 * @param array<string, mixed> $stage The pipeline's stage row.
	 *
	 * @return int|null The probability (0-100), or null.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	private function stageProbability(array $stage): ?int {
		$value = $stage['probability'] ?? null;
		if (is_numeric($value) === false || (float)$value < 0 || (float)$value > 100) {
			return null;
		}

		return (int)round((float)$value);
	}//end stageProbability()
}//end class
