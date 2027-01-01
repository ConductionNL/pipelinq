<?php

/**
 * Pipelinq LeadOpeningPipelineChooser.
 *
 * The lead pipeline the Leads list and the pipeline board open on: the
 * default pipeline with the most open leads, else the pipeline with the most
 * open leads, else the first default, else the first pipeline. The server-side
 * twin of `choosePipeline` in src/services/pipelineOrphans.js, so the list can
 * be told where to open through the `config` initial state.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Chooses the lead pipeline a list opens on from the open-lead counts.
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
 */
class LeadOpeningPipelineChooser {

	/**
	 * The id of the pipeline to open on, or '' when there is none.
	 *
	 * @param array<int, array<string, mixed>> $pipelines  The lead pipelines.
	 * @param array<string, int>               $openCounts Open leads per pipeline id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
	 */
	public function choose(array $pipelines, array $openCounts): string {
		$withId = $this->keepWhere(pipelines: $pipelines, wanted: static fn (array $pipeline): bool => self::idOf(pipeline: $pipeline) !== '');
		if ($withId === []) {
			return '';
		}

		$defaults = $this->keepWhere(pipelines: $withId, wanted: static fn (array $pipeline): bool => ($pipeline['isDefault'] ?? false) === true);
		$chosen   = $this->busiest(candidates: $defaults, openCounts: $openCounts)
			?? $this->busiest(candidates: $withId, openCounts: $openCounts)
			?? ($defaults[0] ?? $withId[0]);

		return self::idOf(pipeline: $chosen);
	}//end choose()

	/**
	 * The pipelines the callback accepts, re-indexed from zero.
	 *
	 * @param array<int, array<string, mixed>> $pipelines The pipelines.
	 * @param callable                         $wanted    Whether to keep a pipeline.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function keepWhere(array $pipelines, callable $wanted): array {
		return array_values(array_filter($pipelines, $wanted));
	}//end keepWhere()

	/**
	 * The candidate with the most open leads, the first on a tie; null when none has any.
	 *
	 * @param array<int, array<string, mixed>> $candidates The pipelines to compare.
	 * @param array<string, int>               $openCounts Open leads per pipeline id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function busiest(array $candidates, array $openCounts): ?array {
		$best      = null;
		$bestCount = 0;
		foreach ($candidates as $pipeline) {
			$count = (int)($openCounts[self::idOf(pipeline: $pipeline)] ?? 0);
			if ($count > $bestCount) {
				$best      = $pipeline;
				$bestCount = $count;
			}
		}

		return $best;
	}//end busiest()

	/**
	 * A pipeline's id as a trimmed string.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return string
	 */
	private static function idOf(array $pipeline): string {
		return trim((string)($pipeline['id'] ?? ''));
	}//end idOf()
}//end class
