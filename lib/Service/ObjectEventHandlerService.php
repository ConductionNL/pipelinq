<?php

/**
 * Pipelinq ObjectEventHandlerService.
 *
 * Service for handling OpenRegister object events and triggering Pipelinq notifications.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-03-21-crm-workflow-automation/specs/crm-workflow-automation/spec.md#requirement-crm-automation-triggers
 * @spec openspec/changes/archive/2026-06-14-migrate-automation-to-flow-leaf/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\ObjectEventHandlerServiceInterface;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Service for handling object event business logic.
 *
 * Per migrate-automation-to-flow-leaf, the bespoke automation engine has
 * been retired. CRM events are surfaced through the OpenRegister flow leaf
 * (NC Flow / n8n) — this service only handles in-app dispatcher notifications.
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-automation-to-flow-leaf/tasks.md#task-1.1
 */
class ObjectEventHandlerService implements ObjectEventHandlerServiceInterface {
	/**
	 * The field that holds an object's name, per entity type. A type not
	 * listed here keeps it in `title`.
	 *
	 * @var array<string, string>
	 */
	private const NAME_FIELDS = [
		'contact' => 'name',
	];

	/**
	 * The event dispatcher, once built.
	 *
	 * @var ObjectEventDispatcher|null
	 */
	private ?ObjectEventDispatcher $dispatcher = null;

	/**
	 * Constructor.
	 *
	 * The dispatcher (notifications and activity) is resolved from the
	 * container only for a lead, ticket or contact: this service runs on
	 * every object create and update of every app, and building the
	 * notification and activity chain for the rest is work nobody asked for.
	 *
	 * @param SchemaMapService        $schemaMapService The schema map service.
	 * @param ContainerInterface      $container        DI container (the event dispatcher).
	 * @param ObjectUpdateDiffService $diffService      The update diff service.
	 */
	public function __construct(
		private SchemaMapService $schemaMapService,
		private ContainerInterface $container,
		private ObjectUpdateDiffService $diffService,
	) {
	}//end __construct()

	/**
	 * The event dispatcher, built on first use.
	 *
	 * @return ObjectEventDispatcher
	 */
	private function dispatcher(): ObjectEventDispatcher {
		if ($this->dispatcher === null) {
			$this->dispatcher = $this->container->get(ObjectEventDispatcher::class);
		}

		return $this->dispatcher;
	}//end dispatcher()

	/**
	 * Handle a newly created object.
	 *
	 * @param object $objectEntity The created object entity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-03-21-crm-workflow-automation/specs/crm-workflow-automation/spec.md#requirement-crm-automation-triggers
	 */
	#[Override]
	public function handleCreated(object $objectEntity): void {
		$entityType = $this->schemaMapService->resolveEntityType(schemaId: $objectEntity->getSchema());
		if ($this->isRelevantEntityType(entityType: $entityType) === false) {
			return;
		}

		$data = $objectEntity->getObject();
		$objectId = (string)$objectEntity->getId();

		$this->dispatcher()->dispatchCreated(
			entityType: $entityType,
			title: $this->displayName(entityType: $entityType, data: $data),
			objectId: $objectId,
			assignee: $this->stringifyScalar(value: ($data['assignee'] ?? ''))
		);
	}//end handleCreated()

	/**
	 * Handle an updated object.
	 *
	 * @param object $newObject The new object entity.
	 * @param ?object $oldObject The old object entity or null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-03-21-crm-workflow-automation/specs/crm-workflow-automation/spec.md#requirement-crm-automation-triggers
	 */
	#[Override]
	public function handleUpdated(object $newObject, ?object $oldObject): void {
		$entityType = $this->schemaMapService->resolveEntityType(schemaId: $newObject->getSchema());
		if ($this->isRelevantEntityType(entityType: $entityType) === false) {
			return;
		}

		$newData = $newObject->getObject();
		$oldData = $this->extractOldData(oldObject: $oldObject);
		$title = $this->stringifyTitle(title: ($newData['title'] ?? ''));
		$objectId = (string)$newObject->getId();
		$assignee = $this->stringifyScalar(value: ($newData['assignee'] ?? ''));

		$change = ['new' => $newData, 'old' => $oldData, 'entityType' => $entityType, 'title' => $title, 'objectId' => $objectId, 'assignee' => $assignee];
		$this->diffService->dispatchAssigneeChangeIfNeeded(change: $change, dispatcher: $this->dispatcher());

		if ($entityType === 'lead') {
			$this->diffService->dispatchStageChangeIfNeeded(change: $change, dispatcher: $this->dispatcher());
		}

		if ($entityType === 'ticket') {
			$this->diffService->dispatchStatusChangeIfNeeded(change: $change, dispatcher: $this->dispatcher());
		}
	}//end handleUpdated()

	/**
	 * The name a person reads for an object, from the field its type keeps it in.
	 *
	 * A lead and a ticket carry a `title`; a contact has no title and keeps
	 * its name in `name`. Reading `title` for every type handed a contact's
	 * created event an empty name.
	 *
	 * @param string $entityType The entity type.
	 * @param array  $data       The object data.
	 *
	 * @return string The display name, or '' when the object has none.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-each-object-type-publishes-its-own-created-activity
	 */
	private function displayName(string $entityType, array $data): string {
		$field = self::NAME_FIELDS[$entityType] ?? 'title';
		return $this->stringifyTitle(title: ($data[$field] ?? ''));
	}//end displayName()

	/**
	 * Coerce a (possibly translatable) title value to a single display string.
	 *
	 * OpenRegister stores a `translatable: true` string property (the lead
	 * schema's `title` is one) as a per-language map, e.g.
	 * `['en' => 'Acme deal', 'nl' => 'Acme deal']`, so `$data['title']` arrives
	 * as an array — which previously crashed the downstream
	 * ObjectEventDispatcher::dispatchCreated(string $title, ...) with a
	 * TypeError ("must be of type string, array given"), failing every lead
	 * create with a 500. Prefer the English value, then the first scalar
	 * member, then a JSON encoding; a plain scalar passes straight through.
	 *
	 * @param mixed $title The raw title value (string, translatable map, or null).
	 *
	 * @return string A display title string (never an array).
	 */
	private function stringifyTitle(mixed $title): string {
		if (is_array($title) === true) {
			return $this->stringifyTitleMap(title: $title);
		}

		return $this->stringifyScalar(value: $title);
	}//end stringifyTitle()

	/**
	 * A translatable title map as one string: a conventional language first, else the first scalar, else its JSON.
	 *
	 * @param array<mixed> $title The title map.
	 *
	 * @return string The title, '' when it cannot be encoded.
	 */
	private function stringifyTitleMap(array $title): string {
		$text = (self::preferredTitle(title: $title) ?? self::firstScalarTitle(title: $title));
		if ($text !== null) {
			return $text;
		}

		// No usable scalar member: fall back to a compact JSON encoding so
		// the activity/notification still carries something meaningful
		// rather than throwing.
		$encoded = json_encode($title);
		if ($encoded !== false) {
			return $encoded;
		}

		return '';
	}//end stringifyTitleMap()

	/**
	 * The title in the first preferred language that has a scalar value.
	 *
	 * @param array<string, mixed> $title The title per language.
	 *
	 * @return string|null The title, or null.
	 */
	private static function preferredTitle(array $title): ?string {
		foreach (['en', 'en_GB', 'en_US', 'nl', 'nl_NL'] as $lang) {
			if (isset($title[$lang]) === true && is_scalar($title[$lang]) === true) {
				return (string)$title[$lang];
			}
		}

		return null;
	}//end preferredTitle()

	/**
	 * The first scalar value of a title map, in any language.
	 *
	 * @param array<string, mixed> $title The title per language.
	 *
	 * @return string|null The title, or null.
	 */
	private static function firstScalarTitle(array $title): ?string {
		foreach ($title as $value) {
			if (is_scalar($value) === true) {
				return (string)$value;
			}
		}

		return null;
	}//end firstScalarTitle()

	/**
	 * Coerce a scalar-ish value to string, mapping arrays/objects/null to ''.
	 *
	 * Guards the other string arguments forwarded to the dispatcher (e.g.
	 * `assignee`) against the same translatable-map / null shapes.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string The string value, or '' when not a scalar.
	 */
	private function stringifyScalar(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end stringifyScalar()

	/**
	 * Check if the entity type is relevant for event handling.
	 *
	 * @param ?string $entityType The entity type or null.
	 *
	 * @return bool Whether the entity type is relevant.
	 */
	private function isRelevantEntityType(?string $entityType): bool {
		if ($entityType === null) {
			return false;
		}

		return in_array($entityType, ['lead', 'ticket', 'contact'], true);
	}//end isRelevantEntityType()

	/**
	 * Extract old data from an old object entity.
	 *
	 * @param ?object $oldObject The old object entity or null.
	 *
	 * @return array The old object data.
	 */
	private function extractOldData(?object $oldObject): array {
		if ($oldObject !== null) {
			return $oldObject->getObject();
		}

		return [];
	}//end extractOldData()
}//end class
