<?php

/**
 * Pipelinq TicketHandlerNameListener.
 *
 * Keeps the first name of a ticket's handler on the ticket, so the client
 * portal can say who handles it without the handler's user id leaving the
 * server.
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
 * @spec openspec/changes/client-request-handler/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-handles-its-request-by-first-name
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserManager;
use Override;

/**
 * Writes `handlerName`, the first word of the assignee's display name, on
 * every ticket save, in memory before the save (like TicketStatusChangesListener).
 * An assignee that is no Nextcloud user (an agent), or no assignee, leaves it
 * empty. The user id itself is never copied.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-request-handler/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-handles-its-request-by-first-name
 */
class TicketHandlerNameListener implements IEventListener {

	/**
	 * The ticket property that holds the handler's first name.
	 *
	 * @var string
	 */
	public const FIELD = 'handlerName';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig   The app configuration (the ticket schema id).
	 * @param IUserManager $userManager Resolves the assignee to a display name.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * Handle a ticket that is about to be created or updated.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-handler/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-handles-its-request-by-first-name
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
	 * Set `handlerName` when it differs from what the ticket holds.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param mixed                                   $entity The object entity being saved.
	 *
	 * @return void
	 */
	private function record(ObjectCreatingEvent|ObjectUpdatingEvent $event, $entity): void {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$ticket = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$name   = $this->firstName(assignee: ($ticket['assignee'] ?? null));
		$stored = '';
		if (is_string($ticket[self::FIELD] ?? null) === true) {
			$stored = $ticket[self::FIELD];
		}

		if ($name === $stored) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), [self::FIELD => $name]));
	}//end record()

	/**
	 * The first word of the assignee's display name, or '' when there is none.
	 *
	 * @param mixed $assignee The ticket's assignee (a Nextcloud uid, or an agent).
	 *
	 * @return string The first name.
	 */
	private function firstName(mixed $assignee): string {
		if (is_string($assignee) === false || trim($assignee) === '') {
			return '';
		}

		$user = $this->userManager->get(trim($assignee));
		if ($user === null) {
			return '';
		}

		$display = trim($user->getDisplayName());
		// A display name equal to the uid says nothing more than the uid: keep it back.
		if ($display === '' || $display === $user->getUID()) {
			return '';
		}

		$words = preg_split('/\s+/', $display);
		if ($words === false) {
			return $display;
		}

		return $words[0];
	}//end firstName()
}//end class
