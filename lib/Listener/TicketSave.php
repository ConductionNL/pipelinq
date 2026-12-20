<?php

/**
 * Pipelinq TicketSave.
 *
 * One ticket on its way into the store, as the ticket listeners that derive
 * a property in memory before the save see it.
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
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;

/**
 * A ticket being created or updated: the event and the ticket as it will be
 * stored (the object merged with what other listeners already modified).
 * TicketStatusChangesListener, TicketHandlerNameListener,
 * TicketAgreementListener, TicketRelationsListener and
 * TicketFollowerNamesListener read it and write their own property back.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
final class TicketSave {

	/**
	 * Constructor.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The creating or updating event.
	 * @param array<string, mixed>                    $ticket The ticket as it will be stored.
	 */
	private function __construct(
		private readonly ObjectCreatingEvent|ObjectUpdatingEvent $event,
		public readonly array $ticket,
	) {
	}//end __construct()

	/**
	 * The ticket an event saves, or null for another event or another schema.
	 *
	 * @param Event      $event     The dispatched event.
	 * @param IAppConfig $appConfig App config, source of the ticket schema id.
	 *
	 * @return self|null The ticket save, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public static function from(Event $event, IAppConfig $appConfig): ?self {
		if (self::isSave(event: $event) === false) {
			return null;
		}

		$entity       = self::entityOf(event: $event);
		$ticketSchema = $appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return null;
		}

		return new self(
			event: $event,
			ticket: array_merge((array)$entity->getObject(), (array)$event->getModifiedData())
		);
	}//end from()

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
