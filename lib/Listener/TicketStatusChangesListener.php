<?php

/**
 * Pipelinq TicketStatusChangesListener.
 *
 * Records every status a ticket takes, with the moment, on the ticket itself.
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
 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Appends `{status, at}` to a ticket's `statusChanges` when its status changes.
 *
 * A ticket keeps no history of its own, so a timeline of it (board
 * conduction/PtTicket 'Tijdlijn') had no source. This listener writes one on
 * the save itself, before the ticket is stored: in memory, no reads, so every
 * writer (the back office, the API, a lifecycle transition) is covered and the
 * save costs nothing extra (ADR-078). An entry holds the status and the moment
 * only, never who changed it, so the list is safe to show the client.
 *
 * An entry is added only when the status differs from the last recorded one,
 * so a save that repeats the status adds nothing.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
class TicketStatusChangesListener implements IEventListener {

	/**
	 * The property that holds the history.
	 *
	 * @var string
	 */
	public const FIELD = 'statusChanges';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig App config, source of the ticket schema id.
	 * @param ITimeFactory $time      The clock.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Handle an object-creating or object-updating event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->record(event: $event, entity: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->record(event: $event, entity: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Append the new status to the history on the event when it changed.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The creating or updating event.
	 * @param mixed                                   $entity The object being created, or the new object being updated.
	 *
	 * @return void
	 */
	private function record(ObjectCreatingEvent|ObjectUpdatingEvent $event, $entity): void {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$ticket = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$status = $this->text(value: ($ticket['status'] ?? null));
		if ($status === '') {
			return;
		}

		$changes = $this->changes(value: ($ticket[self::FIELD] ?? null));
		$last    = end($changes);
		if (is_array($last) === true && $this->text(value: ($last['status'] ?? null)) === $status) {
			return;
		}

		$changes[] = [
			'status' => $status,
			'at'     => (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM),
		];

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), [self::FIELD => $changes]));
	}//end record()

	/**
	 * The stored history, keeping only well-formed `{status, at}` entries.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, array{status: string, at: string}>
	 */
	private function changes(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$changes = [];
		foreach ($value as $entry) {
			if (is_array($entry) === false || $this->text(value: ($entry['status'] ?? null)) === '') {
				continue;
			}

			$changes[] = [
				'status' => $this->text(value: $entry['status']),
				'at'     => $this->text(value: ($entry['at'] ?? null)),
			];
		}

		return $changes;
	}//end changes()

	/**
	 * A trimmed string, '' for anything that is not a scalar.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
