<?php

/**
 * Pipelinq StageLimitGuard.
 *
 * Refuses a create or update that would put one item more into a pipeline
 * stage that has reached its limit, whatever screen the write came from.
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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use OCP\IL10N;

/**
 * The server-side stage limit (pipeline-stage-limit D2).
 *
 * An item that stays in its stage, or leaves one, is never refused. Only a
 * move or a create into a stage with `maxItems` is counted, across every
 * object type the pipeline boards.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
 */
class StageLimitGuard implements IEventListener {

	/**
	 * Ticket subtypes a pipeline mapping may name; they live in the `ticket` schema.
	 *
	 * @var array<int, string>
	 */
	public const TICKET_SUBTYPES = ['request', 'complaint', 'interaction'];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapServiceInterface $schemaMap Resolves a schema id to its object type.
	 * @param IL10N $l10n Words the refusal in the user's language.
	 * @param PipelineStageCounter $stages Reads a pipeline and counts the items in its stages.
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	public function __construct(
		private SchemaMapServiceInterface $schemaMap,
		private IL10N $l10n,
		private PipelineStageCounter $stages,
	) {
	}//end __construct()

	/**
	 * Check a create or update and refuse it when the target stage is full.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-no-write-puts-an-item-into-a-full-stage-req-psl-002
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$entity = $event->getObject();
			$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
			$this->judge(event: $event, write: new StagedItemWrite(schemaId: (string)$entity->getSchema(), data: $data, old: []));
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$entity = $event->getNewObject();
			$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
			$old = (array)($event->getOldObject()?->getObject() ?? []);
			$this->judge(event: $event, write: new StagedItemWrite(schemaId: (string)$entity->getSchema(), data: $data, old: $old));
		}
	}//end handle()

	/**
	 * Refuse the write when it moves the item into a full stage.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event to stop.
	 * @param StagedItemWrite                         $write The item's schema, new and old state.
	 *
	 * @return void
	 */
	private function judge(ObjectCreatingEvent|ObjectUpdatingEvent $event, StagedItemWrite $write): void {
		$slug = $this->logicalSlug(schemaId: $write->schemaId, data: $write->data);
		$pipelineId = $write->pipelineId();
		if ($slug === null || $pipelineId === '') {
			return;
		}

		$pipeline = $this->stages->pipeline(pipelineId: $pipelineId);
		$column = $this->columnFor(pipeline: $pipeline, slug: $slug);
		if ($column === null) {
			return;
		}

		$stageName = $this->enteredStage(write: $write, column: $column);
		$this->refuseWhenFull(
			event: $event,
			entry: new PipelineStageEntry(pipeline: $pipeline, pipelineId: $pipelineId, stageName: $stageName)
		);
	}//end judge()

	/**
	 * The stage the write moves the item into, or '' when it stays where it was.
	 *
	 * @param StagedItemWrite $write  The item as it will be saved and as it was.
	 * @param string          $column The stage column.
	 *
	 * @return string
	 */
	private function enteredStage(StagedItemWrite $write, string $column): string {
		$stageName = (string)($write->data[$column] ?? '');
		$samePipeline = (string)($write->old['pipeline'] ?? '') === $write->pipelineId();
		if ($stageName === '' || ($samePipeline === true && (string)($write->old[$column] ?? '') === $stageName)) {
			return '';
		}

		return $stageName;
	}//end enteredStage()

	/**
	 * Stop the event when the item enters a stage that already holds its limit.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event to stop.
	 * @param PipelineStageEntry                      $entry The pipeline, its id and the stage entered.
	 *
	 * @return void
	 */
	private function refuseWhenFull(ObjectCreatingEvent|ObjectUpdatingEvent $event, PipelineStageEntry $entry): void {
		if ($entry->stageName === '') {
			return;
		}

		$max = $this->limitOf(pipeline: $entry->pipeline, stageName: $entry->stageName);
		if ($max === null) {
			return;
		}

		$count = $this->stages->countInStage(entry: $entry);
		if ($count < $max) {
			return;
		}

		$event->setErrors(['message' => $this->l10n->t('Stage %1$s is full (%2$s of %3$s)', [$entry->stageName, (string)$count, (string)$max])]);
		$event->stopPropagation();
	}//end refuseWhenFull()

	/**
	 * The slug a pipeline mapping uses for this item: its object type, or the
	 * ticket type for a ticket.
	 *
	 * @param string $schemaId The item's schema id.
	 * @param array<string, mixed> $data The item.
	 *
	 * @return string|null The slug, or null for a schema pipelinq does not map.
	 */
	private function logicalSlug(string $schemaId, array $data): ?string {
		$type = $this->schemaMap->resolveEntityType(schemaId: $schemaId);
		if ($type === 'ticket' && in_array((string)($data['ticketType'] ?? ''), self::TICKET_SUBTYPES, true) === true) {
			return (string)$data['ticketType'];
		}

		return $type;
	}//end logicalSlug()

	/**
	 * The property holding the stage for a slug in this pipeline.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 * @param string $slug The item's slug.
	 *
	 * @return string|null The column property, or null when the pipeline does not board the slug.
	 */
	private function columnFor(array $pipeline, string $slug): ?string {
		foreach ($this->stages->mappings(pipeline: $pipeline) as $mapping) {
			if ($mapping['schemaSlug'] === $slug) {
				return $mapping['columnProperty'];
			}
		}

		return null;
	}//end columnFor()

	/**
	 * The limit of an open stage, or null when it has none.
	 *
	 * @param array<string, mixed> $pipeline The pipeline.
	 * @param string $stageName The stage.
	 *
	 * @return int|null The limit.
	 */
	private function limitOf(array $pipeline, string $stageName): ?int {
		foreach ((array)($pipeline['stages'] ?? []) as $stage) {
			$stage = (array)$stage;
			if ((string)($stage['name'] ?? '') !== $stageName || ($stage['isClosed'] ?? false) === true) {
				continue;
			}

			$max = ($stage['maxItems'] ?? null);
			if (is_numeric($max) === true && (int)$max > 0) {
				return (int)$max;
			}
		}

		return null;
	}//end limitOf()

}//end class
