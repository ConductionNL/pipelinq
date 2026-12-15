<?php

/**
 * The conversation on one organisation ticket in the client portal.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

/**
 * Board conduction/PtTicket: the messages on one request ticket, both ways.
 * A message is a portal interaction (`ticketType` interaction, `channel`
 * portal) whose `parentTicket` is the request. Only messages of the
 * request's own client are read, so a reply that names someone else's
 * request never shows up in that request's conversation.
 *
 * Portaliq has already proven the request is the subject's before it asks
 * (the collection's `messages` provider); the shape is portaliq's case
 * message entry: id, subject, body, receivedAt, direction, senderName, read.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */
class RequestConversation {

	/**
	 * The schema key of tickets and their messages.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ticket';

	/**
	 * The direction portaliq reads as written by the client.
	 *
	 * @var string
	 */
	public const FROM_CLIENT = 'citizen_to_handler';

	/**
	 * The direction portaliq reads as written by the organisation.
	 *
	 * @var string
	 */
	public const TO_CLIENT = 'handler_to_citizen';

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $tickets Reads the request and its messages.
	 */
	public function __construct(
		private readonly MainRegisterReader $tickets,
	) {
	}//end __construct()

	/**
	 * The messages on one request ticket, in register order (portaliq sorts).
	 *
	 * @param string $requestId The request ticket id.
	 *
	 * @return array<int, array<string, mixed>> The message entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	public function messages(string $requestId): array {
		$request = $this->tickets->find(schemaKey: self::SCHEMA, id: $requestId);
		if ($request === null || ($request['ticketType'] ?? null) !== 'request') {
			return [];
		}

		$client = $this->text(value: ($request['client'] ?? null));
		if ($client === '') {
			return [];
		}

		$rows = $this->tickets->findAll(
			schemaKey: self::SCHEMA,
			filters: ['parentTicket' => $requestId, 'ticketType' => 'interaction', 'channel' => 'portal']
		);

		$entries = [];
		foreach ($rows as $row) {
			// The filter is a narrowing hint; the client check is the guard.
			if ($this->text(value: ($row['client'] ?? null)) !== $client
				|| $this->text(value: ($row['parentTicket'] ?? null)) !== $requestId
			) {
				continue;
			}

			$entries[] = $this->entry(row: $row);
		}

		return $entries;
	}//end messages()

	/**
	 * The status timeline of one request ticket, oldest first (board
	 * conduction/PtTicket 'Tijdlijn').
	 *
	 * Read from the ticket's own `statusChanges` (TicketStatusChangesListener),
	 * which holds a status and a moment only, so nothing about who changed it
	 * reaches the client. The entries are portaliq's timeline shape, like the
	 * question timeline: id, occurredAt, message.
	 *
	 * @param string                $requestId The request ticket id, already proven to be the subject's.
	 * @param array<string, string> $labels    Status value to the words the client reads.
	 *
	 * @return array<int, array{id: string, occurredAt: string, message: string}>
	 *
	 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function timeline(string $requestId, array $labels): array {
		$request = $this->tickets->find(schemaKey: self::SCHEMA, id: $requestId);
		if ($request === null || ($request['ticketType'] ?? null) !== 'request'
			|| is_array($request['statusChanges'] ?? null) === false
		) {
			return [];
		}

		$entries = [];
		foreach (array_values($request['statusChanges']) as $index => $change) {
			if (is_array($change) === false) {
				continue;
			}

			$status = $this->text(value: ($change['status'] ?? null));
			if ($status === '') {
				continue;
			}

			$entries[] = [
				'id'         => 'status-'.$index,
				'occurredAt' => $this->text(value: ($change['at'] ?? null)),
				'message'    => ($labels[$status] ?? $status),
			];
		}

		return $entries;
	}//end timeline()

	/**
	 * One message as portaliq's case message entry.
	 *
	 * @param array<string, mixed> $row The interaction ticket.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(array $row): array {
		$fromClient = ($row['direction'] ?? null) === 'inbound';
		$direction  = self::TO_CLIENT;
		$sender     = $this->text(value: ($row['portalSender'] ?? null));
		$read       = $this->text(value: ($row['portalReadAt'] ?? null)) !== '';
		if ($fromClient === true) {
			$direction = self::FROM_CLIENT;
			$sender    = '';
			$read      = true;
		}

		return [
			'id'         => $this->text(value: ($row['id'] ?? ($row['@self']['id'] ?? null))),
			'subject'    => '',
			'body'       => $this->text(value: ($row['description'] ?? null)),
			'receivedAt' => $this->text(value: ($row['occurredAt'] ?? null)),
			'direction'  => $direction,
			'senderName' => $sender,
			'read'       => $read,
		];
	}//end entry()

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
