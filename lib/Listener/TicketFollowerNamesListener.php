<?php

/**
 * Pipelinq TicketFollowerNamesListener.
 *
 * Keeps the names of the client's contacts who follow a ticket on the ticket,
 * so the client portal can list them without contact UUIDs leaving the server.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `followerNames` on every ticket save, in memory before the save (like
 * TicketHandlerNameListener): the full names of the reporting `contact` and of
 * the `followers`, reporter first, each name once; and `reporterName`, the
 * reporting contact's full name alone (client-request-reporter). Only a contact whose
 * `client` is the ticket's own `client` counts, so a ticket never names
 * someone of another organisation. A ticket without a client names nobody.
 * A ticket without a reporting contact keeps the `reporterName` it was given
 * (a team or a submitter not on file).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
 */
class TicketFollowerNamesListener implements IEventListener {

	/**
	 * The ticket property that holds the followers' names.
	 *
	 * @var string
	 */
	public const FIELD = 'followerNames';

	/**
	 * The ticket property that holds the reporting contact's full name
	 * (client-request-reporter, board conduction/PtTicket 'Gemeld door').
	 *
	 * @var string
	 */
	public const REPORTER_FIELD = 'reporterName';

	/**
	 * At most this many contacts are read for one ticket.
	 *
	 * @var integer
	 */
	public const MAX_FOLLOWERS = 20;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the followed contacts.
	 * @param IAppConfig             $appConfig     The app configuration (register, schemas).
	 * @param LoggerInterface        $logger        Logs a contact that could not be read.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a ticket that is about to be created or updated.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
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
	 * Set `followerNames` when it differs from what the ticket holds.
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

		$ticket  = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$changes = $this->changes(ticket: $ticket);
		if ($changes === []) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), $changes));
	}//end record()

	/**
	 * The name fields that differ from what the ticket holds.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array<string, mixed> The fields to write, empty when both hold.
	 */
	private function changes(array $ticket): array {
		$changes = [];
		$names   = $this->names(ticket: $ticket);
		$stored  = $ticket[self::FIELD] ?? [];
		if (is_array($stored) === false || array_values($stored) !== $names) {
			$changes[self::FIELD] = $names;
		}

		return array_merge($changes, $this->reporterChange(ticket: $ticket));
	}//end changes()

	/**
	 * The `reporterName` to write, empty when it holds. A ticket without a
	 * reporting contact keeps the reporter it was given (a team or a submitter
	 * not on file, as an example set or a web form writes it); only a contact's
	 * name is derived.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array<string, string> The field to write, or nothing.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
	 */
	private function reporterChange(array $ticket): array {
		if ($this->hasContact(ticket: $ticket) === false) {
			return [];
		}

		$reporter = $this->reporterName(ticket: $ticket);
		if (($ticket[self::REPORTER_FIELD] ?? '') === $reporter) {
			return [];
		}

		return [self::REPORTER_FIELD => $reporter];
	}//end reporterChange()

	/**
	 * Whether the ticket names a reporting contact.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return bool True when `contact` is a non-empty id.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
	 */
	private function hasContact(array $ticket): bool {
		$contact = $ticket['contact'] ?? null;
		return is_string($contact) === true && trim($contact) !== '';
	}//end hasContact()

	/**
	 * The reporting contact's full name when it belongs to the ticket's client, else ''.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return string The name.
	 */
	private function reporterName(array $ticket): string {
		$client = $ticket['client'] ?? null;
		if (is_string($client) === false || trim($client) === '') {
			return '';
		}

		$contact = (string)$ticket['contact'];

		return $this->nameOf(id: trim($contact), client: trim($client));
	}//end reporterName()

	/**
	 * The names of the reporter and the followers of the ticket's own client.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return list<string> The names, reporter first, each once.
	 */
	private function names(array $ticket): array {
		$client = $ticket['client'] ?? null;
		if (is_string($client) === false || trim($client) === '') {
			return [];
		}

		$names = [];
		foreach (array_slice($this->contactIds(ticket: $ticket), 0, self::MAX_FOLLOWERS) as $id) {
			$name = $this->nameOf(id: $id, client: trim($client));
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}

		return $names;
	}//end names()

	/**
	 * The reporting contact's id, then the followers' ids, each once.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return list<string> The contact ids.
	 */
	private function contactIds(array $ticket): array {
		$ids       = [];
		$followers = $ticket['followers'] ?? [];
		if (is_array($followers) === false) {
			$followers = [];
		}

		foreach ([($ticket['contact'] ?? null), ...array_values($followers)] as $id) {
			if (is_string($id) === true && trim($id) !== '' && in_array(trim($id), $ids, true) === false) {
				$ids[] = trim($id);
			}
		}

		return $ids;
	}//end contactIds()

	/**
	 * A contact's full name when it belongs to the given client, else ''.
	 *
	 * @param string $id     The contact UUID.
	 * @param string $client The ticket's client UUID.
	 *
	 * @return string The name.
	 */
	private function nameOf(string $id, string $client): string {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		if ($register === '' || $schema === '') {
			return '';
		}

		try {
			// Server-side derivation of names only, bounded to the ticket's own
			// client below; the saver (a portal reply, a sweep) need not read contacts.
			$contact = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketFollowerNamesListener: a followed contact could not be read; it is left out',
				['exception' => $e->getMessage()]
			);
			return '';
		}

		if ($contact === null) {
			return '';
		}

		$data = (array)$contact->getObject();
		if (($data['client'] ?? null) !== $client || is_string($data['name'] ?? null) === false) {
			return '';
		}

		return trim($data['name']);
	}//end nameOf()
}//end class
