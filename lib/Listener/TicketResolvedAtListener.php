<?php

/**
 * Pipelinq TicketResolvedAtListener.
 *
 * Stamps `resolvedAt` on a ticket the moment it reaches a closed status, from
 * any screen, form, import or API call, so the week figures on My work and the
 * reports can count answers by the day they were given.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\WorklistService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;

/**
 * Sets `resolvedAt` to now when a ticket enters a closed status and the
 * write does not carry its own value. A ticket that stays closed keeps the
 * time it was first closed.
 *
 * @template-implements IEventListener<Event>
 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
 */
class TicketResolvedAtListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config, source of the ticket schema id.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Handle a ticket create or update before it is stored.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = $this->entityOf(event: $event);
		$ticketSchema = $this->appConfig->getValueString(Application::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$old = [];
		if ($event instanceof ObjectUpdatingEvent) {
			$old = (array)($event->getOldObject()?->getObject() ?? []);
		}

		$modified = (array)$event->getModifiedData();
		if ($this->needsStamp(ticket: array_merge((array)$entity->getObject(), $modified), old: $old) === false) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(
			array_merge($modified, ['resolvedAt' => (new DateTimeImmutable())->format(DATE_ATOM)])
		);
	}//end handle()

	/**
	 * The object being written.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return ObjectEntity The object.
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end entityOf()

	/**
	 * Whether the ticket being written needs the time it was answered: it is
	 * closed, the write brings no time of its own (an import, a form, a
	 * correction), and it was not already closed with a time.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be stored.
	 * @param array<string, mixed> $old    The stored ticket, empty on a create.
	 *
	 * @return bool True when `resolvedAt` must be set.
	 */
	private function needsStamp(array $ticket, array $old): bool {
		if ($this->isClosed(status: $ticket['status'] ?? null) === false) {
			return false;
		}

		$incoming = trim((string)($ticket['resolvedAt'] ?? ''));
		if ($incoming === '') {
			return true;
		}

		return $incoming === trim((string)($old['resolvedAt'] ?? '')) && $this->isClosed(status: $old['status'] ?? null) === false;
	}//end needsStamp()

	/**
	 * Whether a status closes a ticket.
	 *
	 * @param mixed $status The status value.
	 *
	 * @return bool True for a closed status.
	 */
	private function isClosed(mixed $status): bool {
		return in_array((string)$status, WorklistService::TERMINAL_TICKET_STATUSES, true);
	}//end isClosed()
}//end class
