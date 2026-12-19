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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * The sender lookup is resolved from the container only for a ticket with
	 * a reporter address: this listener runs on every object create.
	 *
	 * @param IAppConfig         $appConfig App config, source of the ticket schema id.
	 * @param ContainerInterface $container Resolves the sender lookup.
	 * @param LoggerInterface    $logger    PSR logger.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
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
		if (($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		$entity = $event->getObject();
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$ticket = array_merge($entity->getObject(), $event->getModifiedData());
		$email = trim((string)($ticket['reporterEmail'] ?? ''));
		if ($email === '') {
			return;
		}

		try {
			$patch = $this->patchFor(ticket: $ticket, parties: $this->container->get(TicketSenderParties::class)->partiesFor(address: $email));
			if ($patch !== []) {
				// Merge, never replace: another listener may already have modified the data.
				$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: a submitted ticket could not get its contact or client',
				['ticket' => (string)$entity->getUuid(), 'reason' => $e->getMessage()]
			);
		}

	}//end handle()

	/**
	 * The parties the ticket does not name yet.
	 *
	 * @param array<string, mixed>  $ticket  The ticket as it is about to be stored.
	 * @param array<string, string> $parties The sender's contact and client.
	 *
	 * @return array<string, string> The properties to set.
	 */
	private function patchFor(array $ticket, array $parties): array {
		$patch = [];
		foreach ($parties as $key => $value) {
			if (trim((string)($ticket[$key] ?? '')) === '') {
				$patch[$key] = $value;
			}
		}

		return $patch;

	}//end patchFor()
}//end class
