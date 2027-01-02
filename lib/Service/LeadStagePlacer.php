<?php

/**
 * Pipelinq LeadStagePlacer.
 *
 * Every lead sits in a pipeline stage. A lead without a stage is invisible on
 * the pipeline board and in every per-stage figure, and nothing tells the user
 * it is missing (pipelinq review F1). The lead form only set a stage when a
 * default pipeline existed, the enquiry flow and the relation backfill set a
 * pipeline without a stage, and the API accepted a lead with neither.
 *
 * This class decides where a lead belongs: its own pipeline, or the default
 * lead pipeline, and in it the first stage that is not closed. It is pure: it
 * reads arrays and returns the fields to add. The creating listener applies it
 * on every new lead, and the BackfillLeadRelations repair step applies it to
 * the leads already stored.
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

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Places a lead in its pipeline's first open stage.
 *
 * @spec openspec/specs/lead-management/spec.md
 */
final class LeadStagePlacer {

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
	 * The fields a NEW lead is missing to sit in a stage.
	 *
	 * Fills in the pipeline (default when absent), the stage (first open
	 * stage when absent), the stage order, and an entry time when the lead
	 * has none.
	 *
	 * @param array<string, mixed>             $lead      The lead data.
	 * @param array<int, array<string, mixed>> $pipelines Stored pipelines.
	 * @param string|null                      $now       ISO 8601 entry time; null means now.
	 *
	 * @return array<string, mixed> The fields to merge into the lead; [] when nothing is missing or nothing fits.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function forNewLead(array $lead, array $pipelines, ?string $now = null): array {
		$patch = $this->stagePatch(lead: $lead, pipelines: $pipelines);
		if ($patch === null) {
			return [];
		}

		if (isset($patch['stage']) === true || $this->isBlank(value: $lead['stageEnteredAt'] ?? null) === true) {
			$patch['stageEnteredAt'] = $this->entryMoment(iso: $now);
		}

		return $patch;
	}//end forNewLead()

	/**
	 * The fields a STORED lead is missing to sit in a stage.
	 *
	 * Like forNewLead(), but a lead that already had a stage keeps its entry
	 * time as it is (unset means aging falls back to the creation date), so a
	 * repair run does not restart anyone's aging.
	 *
	 * @param array<string, mixed>             $lead      The lead data.
	 * @param array<int, array<string, mixed>> $pipelines Stored pipelines.
	 * @param string|null                      $enteredAt ISO 8601 entry time for a newly placed lead, usually its creation.
	 *
	 * @return array<string, mixed> The fields to merge into the lead; [] when nothing is missing or nothing fits.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function forStoredLead(array $lead, array $pipelines, ?string $enteredAt = null): array {
		$patch = $this->stagePatch(lead: $lead, pipelines: $pipelines);
		if ($patch === null) {
			return [];
		}

		if (isset($patch['stage']) === true) {
			$patch['stageEnteredAt'] = $this->entryMoment(iso: $enteredAt);
		}

		return $patch;
	}//end forStoredLead()

	/**
	 * The pipeline, stage and stage order a lead is missing.
	 *
	 * A lead with a stage keeps it; only a missing `stageOrder` is filled in.
	 * A lead without a stage goes to the first open stage of its own
	 * pipeline, or of the default pipeline when it has none. A lead on a
	 * pipeline that does not exist is left alone: guessing a pipeline would
	 * silently move it.
	 *
	 * @param array<string, mixed>             $lead      The lead data.
	 * @param array<int, array<string, mixed>> $pipelines Stored pipelines.
	 *
	 * @return array<string, mixed>|null The fields, or null when no pipeline fits.
	 */
	private function stagePatch(array $lead, array $pipelines): ?array {
		$pipeline = $this->pipelineFor(lead: $lead, pipelines: $pipelines);
		if ($pipeline === null) {
			return null;
		}

		$patch = [];
		if (trim((string)($lead['pipeline'] ?? '')) === '') {
			$patch['pipeline'] = (string)$pipeline['id'];
		}

		if (trim((string)($lead['stage'] ?? '')) === '') {
			return $this->withFirstOpenStage(patch: $patch, pipeline: $pipeline);
		}

		return array_merge($patch, $this->missingStageOrder(lead: $lead, pipeline: $pipeline));
	}//end stagePatch()

	/**
	 * Place a stageless lead on the pipeline's first open stage, when it has one.
	 *
	 * @param array<string, mixed> $patch The patch so far.
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return array<string, mixed> The patch.
	 */
	private function withFirstOpenStage(array $patch, array $pipeline): array {
		$first = $this->firstOpenStage(pipeline: $pipeline);
		if ($first === null) {
			return $patch;
		}

		$patch['stage'] = $first['name'];
		$patch['stageOrder'] = $first['order'];
		return $patch;
	}//end withFirstOpenStage()

	/**
	 * The stage order of a lead whose stage is known but whose order is blank.
	 *
	 * @param array<string, mixed> $lead The lead, with a stage.
	 * @param array<string, mixed> $pipeline The pipeline.
	 *
	 * @return array<string, mixed> `stageOrder`, or nothing when it is set or unknown.
	 */
	private function missingStageOrder(array $lead, array $pipeline): array {
		$order = $this->stageOrder(pipeline: $pipeline, stageName: trim((string)($lead['stage'] ?? '')));
		if ($order !== null && $this->isBlank(value: $lead['stageOrder'] ?? null) === true) {
			return ['stageOrder' => $order];
		}

		return [];
	}//end missingStageOrder()

	/**
	 * An ISO 8601 moment: the given one, or now.
	 *
	 * @param string|null $iso The moment, or null for now.
	 *
	 * @return string The moment.
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function entryMoment(?string $iso): string {
		if ($iso !== null && trim($iso) !== '') {
			return $iso;
		}

		return (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
	}//end entryMoment()

	/**
	 * The pipeline a lead belongs to: its own, or the default when it has none.
	 *
	 * @param array<string, mixed>             $lead      The lead data.
	 * @param array<int, array<string, mixed>> $pipelines Stored pipelines.
	 *
	 * @return array<string, mixed>|null The pipeline, or null.
	 */
	private function pipelineFor(array $lead, array $pipelines): ?array {
		$pipelineId = trim((string)($lead['pipeline'] ?? ''));
		if ($pipelineId === '') {
			return $this->defaultPipeline(pipelines: $pipelines);
		}

		foreach ($pipelines as $pipeline) {
			if ((string)($pipeline['id'] ?? '') === $pipelineId) {
				return $pipeline;
			}
		}

		return null;
	}//end pipelineFor()

	/**
	 * The order of a named stage in a pipeline.
	 *
	 * @param array<string, mixed> $pipeline  The pipeline.
	 * @param string               $stageName The stage name.
	 *
	 * @return int|null The order, or null when the stage is unknown.
	 */
	private function stageOrder(array $pipeline, string $stageName): ?int {
		if ($stageName === '') {
			return null;
		}

		foreach ((array)($pipeline['stages'] ?? []) as $stage) {
			if ($this->isNamedStage(stage: $stage, stageName: $stageName) === true) {
				return (int)$stage['order'];
			}
		}

		return null;
	}//end stageOrder()

	/**
	 * Whether a stage entry has this name and an order.
	 *
	 * @param mixed  $stage     One entry of the pipeline's stages.
	 * @param string $stageName The name looked for.
	 *
	 * @return bool
	 */
	private function isNamedStage(mixed $stage, string $stageName): bool {
		return is_array($stage) === true && (string)($stage['name'] ?? '') === $stageName && isset($stage['order']) === true;
	}//end isNamedStage()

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

	/**
	 * Whether a value is empty for placement purposes.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for null and blank strings.
	 */
	private function isBlank(mixed $value): bool {
		return $value === null || (is_string($value) === true && trim($value) === '');
	}//end isBlank()
}//end class
