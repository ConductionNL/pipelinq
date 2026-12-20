<?php

/**
 * Pipelinq ObjectSave.
 *
 * One object of a configured schema on its way into the store, as the
 * listeners that derive a property in memory before the save see it.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;

/**
 * An object being created or updated: the event and the object as it will be
 * stored (the object merged with what other listeners already modified).
 * The ticket listeners (status changes, handler name, agreement, relations,
 * follower names) and the lead stage listeners (probability, status) read it
 * and write their own property back.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
final class ObjectSave {

	/**
	 * Constructor.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The creating or updating event.
	 * @param array<string, mixed>                    $object The object as it will be stored.
	 */
	private function __construct(
		private readonly ObjectCreatingEvent|ObjectUpdatingEvent $event,
		public readonly array $object,
	) {
	}//end __construct()

	/**
	 * The object of the schema an event saves, or null for another event or
	 * another schema.
	 *
	 * @param Event  $event    The dispatched event.
	 * @param string $schemaId The schema id ('' when not configured: never a match).
	 *
	 * @return self|null The save, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public static function from(Event $event, string $schemaId): ?self {
		if (self::isSave(event: $event) === false) {
			return null;
		}

		$entity = self::entityOf(event: $event);
		if ($schemaId === '' || (string)$entity->getSchema() !== $schemaId) {
			return null;
		}

		return new self(
			event: $event,
			object: array_merge((array)$entity->getObject(), (array)$event->getModifiedData())
		);
	}//end from()

	/**
	 * The object as it is stored now: empty for a creation.
	 *
	 * @return array<string, mixed> The stored object.
	 *
	 * @spec openspec/specs/pipeline/spec.md#requirement-stage-probability-mapping-v1
	 */
	public function old(): array {
		if ($this->event instanceof ObjectCreatingEvent) {
			return [];
		}

		return (array)($this->event->getOldObject()?->getObject() ?? []);
	}//end old()

	/**
	 * Whether the save moves a field from one value to another (never for a creation).
	 *
	 * @param string $field The property.
	 * @param string $from  The value it has now.
	 * @param string $to    The value it will be stored with.
	 *
	 * @return bool True for that move.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public function moves(string $field, string $from, string $to): bool {
		return (string)($this->old()[$field] ?? '') === $from && (string)($this->object[$field] ?? '') === $to;
	}//end moves()

	/**
	 * Write properties on the save. Merge, never replace: another listener
	 * may already have modified the data.
	 *
	 * @param array<string, mixed> $fields The properties and their values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function merge(array $fields): void {
		$this->event->setModifiedData(array_merge((array)$this->event->getModifiedData(), $fields));
	}//end merge()

	/**
	 * Whether the event creates or updates an object.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool True for a creating or updating event.
	 *
	 * @psalm-assert-if-true ObjectCreatingEvent|ObjectUpdatingEvent $event
	 */
	private static function isSave(Event $event): bool {
		return $event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent;
	}//end isSave()

	/**
	 * The object a creating event creates or an updating event writes.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The creating or updating event.
	 *
	 * @return mixed The object entity.
	 */
	private static function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): mixed {
		if ($event instanceof ObjectCreatingEvent) {
			return $event->getObject();
		}

		return $event->getNewObject();
	}//end entityOf()
}//end class
