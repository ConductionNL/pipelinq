<?php

/**
 * Gives a ticket a web form created the contact and client its reporter already is.
 *
 * Ruben, 18 December 2026: the website support form creates a ticket with
 * the reporter fields the visitor typed. When the reporter's address belongs
 * to one known contact, the ticket names that contact and its client before
 * it is stored, so the client sees it in its portal. An unknown reporter
 * leaves both empty; staff link the ticket later.
 *
 * A failure never blocks the ticket: the visitor's request is the thing that
 * must not be lost.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Support\TicketSenderParties;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * A new ticket with a reporter address: its contact and client before the save.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
 */
class SubmittedTicketListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig          $appConfig App config, source of the ticket schema id.
	 * @param TicketSenderParties $senders   The one contact with the reporter's address, and its client.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly TicketSenderParties $senders,
	) {

	}//end __construct()

	/**
	 * Handle a ticket being created.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — the ticket must name its client
	 * from its first save, or the client's portal misses it. One bounded
	 * contact lookup, no outbound call.
	 *
	 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false || $this->isTicket(event: $event) === false) {
			return;
		}

		$patch = $this->senders->patchFor(ticket: array_merge($event->getObject()->getObject(), $event->getModifiedData()));
		if ($patch !== []) {
			// Merge, never replace: another listener may already have modified the data.
			$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
		}

	}//end handle()

	/**
	 * Whether the object being created is a ticket.
	 *
	 * @param ObjectCreatingEvent $event The event.
	 *
	 * @return bool
	 */
	private function isTicket(ObjectCreatingEvent $event): bool {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');

		return $ticketSchema !== '' && (string)$event->getObject()->getSchema() === $ticketSchema;

	}//end isTicket()
}//end class
