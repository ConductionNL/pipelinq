<?php

/**
 * Pipelinq WinChanceWeightedValue.
 *
 * A lead's value weighted by its qualification score.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * The lead value times its qualification score clamped to 0-100 percent; a
 * lead without a numeric score weighs by its stage's win chance when the
 * caller passes it, else 0.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait WinChanceWeightedValue {

	/**
	 * A lead's value weighted by its win chance.
	 *
	 * The win chance is the lead's qualification score read as a percentage,
	 * clamped to 0-100. A lead without a score takes the win chance of its
	 * pipeline stage (`pipeline.stages[].probability`) when the caller knows
	 * it (Ruben, 14 Dec 2026, commercial dashboard), else it counts as 0
	 * (Ruben, 2026-10-06). The `probability` field is hidden on the lead form
	 * and empty on real installs, so it never feeds a forecast.
	 * RapportageService applies the same rule; keep the two in step.
	 *
	 * @param array<string, mixed> $lead        The lead row.
	 * @param float|int|null       $stageChance The win chance of the lead's stage, 0-100, if known.
	 *
	 * @return float The weighted value.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function winChanceWeightedValue(array $lead, float|int|null $stageChance = null): float {
		$score = ($lead['qualificationScore'] ?? null);
		if (is_numeric($score) === false) {
			$score = $stageChance;
		}

		if (is_numeric($score) === false) {
			return 0.0;
		}

		return ((float)($lead['value'] ?? 0) * (max(0.0, min(100.0, (float)$score)) / 100.0));
	}//end winChanceWeightedValue()
	/**
	 * The win chance per stage of every pipeline: pipeline id to stage name
	 * to `pipeline.stages[].probability` (0-100). Stages without a numeric
	 * probability are left out.
	 *
	 * @param array<int, array<string, mixed>> $pipelines The pipeline rows.
	 *
	 * @return array<string, array<string, float>> The chances.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-without-a-score-weighs-by-its-stage-s-win-chance
	 */
	private function stageChances(array $pipelines): array {
		$chances = [];
		foreach ($pipelines as $pipeline) {
			$ids = [($pipeline['id'] ?? null), ($pipeline['uuid'] ?? null), ($pipeline['@self']['id'] ?? null)];
			$stages = $this->probabilitiesOf(pipeline: $pipeline);
			foreach ($ids as $pipelineId) {
				if (is_scalar($pipelineId) === true && (string) $pipelineId !== '') {
					$chances[(string) $pipelineId] = $stages;
				}
			}
		}

		return $chances;
	}//end stageChances()

	/**
	 * The win chance of each stage of a pipeline that declares a numeric probability.
	 *
	 * @param array<string, mixed> $pipeline The pipeline row.
	 *
	 * @return array<string, float> The chances by stage name.
	 */
	private function probabilitiesOf(array $pipeline): array {
		$stages = [];
		foreach ((array) ($pipeline['stages'] ?? []) as $stage) {
			if (is_array($stage) === true && is_numeric($stage['probability'] ?? null) === true) {
				$stages[(string) ($stage['name'] ?? '')] = (float) $stage['probability'];
			}
		}

		return $stages;
	}//end probabilitiesOf()

	/**
	 * The win chance of a lead's stage in its pipeline, if known.
	 *
	 * @param array<string, mixed>                $lead    The lead row (`pipeline` id, `stage` name).
	 * @param array<string, array<string, float>> $chances The chances from stageChances().
	 *
	 * @return float|null The chance, 0-100, or null.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-without-a-score-weighs-by-its-stage-s-win-chance
	 */
	private function stageChanceOf(array $lead, array $chances): ?float {
		$pipeline = (string) ($lead['pipeline'] ?? '');
		$stage = (string) ($lead['stage'] ?? '');
		return ($chances[$pipeline][$stage] ?? null);
	}//end stageChanceOf()
}//end trait
