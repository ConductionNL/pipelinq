<?php

/**
 * Pipelinq LeadPipelineChoice.
 *
 * Which pipeline a lead goes on and where in it: the pipelines that apply to
 * leads, the default one among them, and a pipeline's first open stage. It is
 * pure: it reads the stored pipelines as arrays and returns the one it picks.
 * LeadStagePlacer uses it to place a new or stored lead, OrphanedLeadPlacer
 * to move a lead off a deleted pipeline, and LeadPipelineDefault to answer the
 * default lead pipeline.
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
 * @spec openspec/specs/lead-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Picks the lead pipeline and its first open stage.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
final class LeadPipelineChoice {

	/**
	 * The logical slug a lead pipeline is scoped to.
	 *
	 * @var string
	 */
	private const LEAD_SLUG = 'lead';

	/**
	 * Pick the pipeline a lead without one goes on.
	 *
	 * Only pipelines that apply to leads count. A pipeline marked default wins;
	 * otherwise the first one. Any pipeline beats none: a lead on the wrong
	 * pipeline is visible and can be moved, a lead on none cannot be seen.
	 *
	 * @param array<int, array<string, mixed>> $pipelines Stored pipelines.
	 *
	 * @return array<string, mixed>|null The pipeline, or null when none applies.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function defaultPipeline(array $pipelines): ?array {
		$fallback = null;
		foreach ($pipelines as $pipeline) {
			if (trim((string)($pipeline['id'] ?? '')) === '' || $this->appliesToLeads(pipeline: $pipeline) === false) {
				continue;
			}

			if (($pipeline['isDefault'] ?? false) === true) {
				return $pipeline;
			}

			$fallback ??= $pipeline;
		}

		return $fallback;
	}//end defaultPipeline()

	/**
	 * The first stage of a pipeline that is not closed, by stage order.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return array{name: string, order: int}|null The stage, or null when the pipeline has no open stage.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function firstOpenStage(array $pipeline): ?array {
		$stages = array_filter(
			(array)($pipeline['stages'] ?? []),
			static fn ($stage): bool => is_array($stage) === true
				&& trim((string)($stage['name'] ?? '')) !== ''
				&& ($stage['isClosed'] ?? false) !== true
		);
		return $this->lowestStage(stages: $stages);
	}//end firstOpenStage()

	/**
	 * The stage with the lowest order (a missing order sorts as 0 and reads as 1).
	 *
	 * @param array<array-key, array<string, mixed>> $stages Named stages.
	 *
	 * @return array{name: string, order: int}|null The stage, or null when there is none.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function lowestStage(array $stages): ?array {
		$stages = array_values($stages);
		if ($stages === []) {
			return null;
		}

		usort(
			$stages,
			static fn (array $left, array $right): int => ((int)($left['order'] ?? 0) <=> (int)($right['order'] ?? 0))
		);

		return [
			'name' => (string)$stages[0]['name'],
			'order' => (int)($stages[0]['order'] ?? 1),
		];
	}//end lowestStage()

	/**
	 * Whether a pipeline can hold leads.
	 *
	 * Mirrors pipelineAppliesTo() in src/services/pipelineUtils.js: a pipeline
	 * that declares no scope applies to everything.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return bool True when leads may sit on it.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
	 */
	public function appliesToLeads(array $pipeline): bool {
		$slugs = self::mappedSlugs(pipeline: $pipeline);
		if ($slugs === []) {
			$entityType = (string)($pipeline['entityType'] ?? '');
			if ($entityType === '' || $entityType === 'both') {
				return true;
			}

			$slugs = [$entityType];
		}

		return in_array(self::LEAD_SLUG, $slugs, true);
	}//end appliesToLeads()

	/**
	 * The schema slugs the pipeline's property mappings name.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return array<int, string> The slugs.
	 */
	private static function mappedSlugs(array $pipeline): array {
		$slugs = [];
		foreach ((array)($pipeline['propertyMappings'] ?? []) as $mapping) {
			if (is_array($mapping) === true && (string)($mapping['schemaSlug'] ?? '') !== '') {
				$slugs[] = (string)$mapping['schemaSlug'];
			}
		}

		return $slugs;
	}//end mappedSlugs()
}//end class
