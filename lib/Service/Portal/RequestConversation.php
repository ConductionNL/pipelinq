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
	 * The timeline words for a handler the ticket was given (board conduction/PtTicket).
	 *
	 * @var string
	 */
	public const ASSIGNED = 'Toegewezen aan %s';

	/**
	 * The conversation's system line for a moment the ticket started waiting on the client.
	 *
	 * @var string
	 */
	public const WAITS_ON_CLIENT = 'Wacht op jou.';

	/**
	 * Added to that line when the ticket runs under an agreed term, which pauses while it waits.
	 *
	 * @var string
	 */
	public const CLOCK_STOPPED = 'De afspraakklok staat stil.';

	/**
	 * The status a ticket has while it waits on the client.
	 *
	 * @var string
	 */
	private const AWAITING_CLIENT = 'awaiting_customer';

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

		$entries = $this->ownEntries(request: $request, requestId: $requestId);
		foreach ($rows as $row) {
			// The filter is a narrowing hint; the client check is the guard.
			if ($this->text(value: ($row['client'] ?? null)) !== $client
				|| $this->text(value: ($row['parentTicket'] ?? null)) !== $requestId
			) {
				continue;
			}

			$entries[] = $this->entry(row: $row);
		}

		return array_merge($entries, $this->systemEntries(request: $request, requestId: $requestId));
	}//end messages()

	/**
	 * What happened on the request, as system lines between the messages (board
	 * conduction/PtTicket 'Gesprek'): every handler it was given ('Toegewezen
	 * aan <name>', from `assignments`) and every moment it started waiting on
	 * the client ('Wacht op jou.', from `statusChanges`, tone attention), with
	 * 'De afspraakklok staat stil.' when an agreed term runs on it. Portaliq
	 * draws an entry of kind system as a line, not as a message.
	 *
	 * @param array<string, mixed> $request   The request ticket.
	 * @param string               $requestId The request ticket id.
	 *
	 * @return array<int, array<string, mixed>> The system entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-conversation-on-an-organisation-ticket-shows-what-happened-as-system-lines
	 */
	private function systemEntries(array $request, string $requestId): array {
		$waiting = self::WAITS_ON_CLIENT;
		if (is_array($request['agreement'] ?? null) === true && $this->text(value: ($request['agreement']['kind'] ?? null)) !== '') {
			$waiting .= ' '.self::CLOCK_STOPPED;
		}

		$assigned = static fn (string $name): string => sprintf(self::ASSIGNED, $name);
		$entries  = [];
		foreach ($this->moments(history: ($request['assignments'] ?? null), key: 'name', idPrefix: $requestId.'-assigned-', words: $assigned) as $moment) {
			$entries[] = $this->systemEntry(moment: $moment, tone: '');
		}

		$waits = static fn (string $status): string => $status;
		foreach ($this->moments(history: ($request['statusChanges'] ?? null), key: 'status', idPrefix: $requestId.'-status-', words: $waits) as $moment) {
			if ($moment['message'] === self::AWAITING_CLIENT) {
				$entries[] = $this->systemEntry(moment: (['message' => $waiting] + $moment), tone: 'attention');
			}
		}

		return $entries;
	}//end systemEntries()

	/**
	 * One moment as a case message entry of kind system.
	 *
	 * @param array{id: string, occurredAt: string, message: string} $moment The moment.
	 * @param string                                                 $tone   'attention' for a line that waits on the client, else ''.
	 *
	 * @return array<string, mixed>
	 */
	private function systemEntry(array $moment, string $tone): array {
		return [
			'id'         => $moment['id'],
			'subject'    => '',
			'body'       => $moment['message'],
			'receivedAt' => $moment['occurredAt'],
			'direction'  => self::TO_CLIENT,
			'senderName' => '',
			'read'       => true,
			'kind'       => 'system',
			'tone'       => $tone,
		];
	}//end systemEntry()

	/**
	 * The status timeline of one request ticket, oldest first (board
	 * conduction/PtTicket 'Tijdlijn').
	 *
	 * Read from the ticket's own `statusChanges` (TicketStatusChangesListener),
	 * which holds a status and a moment only, so nothing about who changed it
	 * reaches the client, merged with its `assignments`
	 * (TicketAssignmentsListener), each read as 'Toegewezen aan <name>'. The entries are portaliq's timeline shape, like the
	 * question timeline: id, occurredAt, message.
	 *
	 * @param string                $requestId The request ticket id, already proven to be the subject's.
	 * @param array<string, string> $labels    Status value to the words the client reads.
	 *
	 * @return array<int, array{id: string, occurredAt: string, message: string}>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function timeline(string $requestId, array $labels): array {
		$request = $this->tickets->find(schemaKey: self::SCHEMA, id: $requestId);
		if ($request === null || ($request['ticketType'] ?? null) !== 'request'
			|| is_array($request['statusChanges'] ?? null) === false
		) {
			return [];
		}

		$statusWords   = static fn (string $status): string => ($labels[$status] ?? $status);
		$assignedWords = static fn (string $name): string => sprintf(self::ASSIGNED, $name);
		$entries       = array_merge(
			$this->moments(history: $request['statusChanges'], key: 'status', idPrefix: 'status-', words: $statusWords),
			$this->moments(history: ($request['assignments'] ?? null), key: 'name', idPrefix: 'assigned-', words: $assignedWords)
		);

		// Oldest first; entries of one moment keep their order (status before assignment).
		$order = array_keys($entries);
		array_multisort(array_column($entries, 'occurredAt'), SORT_STRING, $order, SORT_NUMERIC, $entries);

		return $entries;
	}//end timeline()

	/**
	 * Timeline entries from one `{<key>, at}` history on the ticket.
	 *
	 * @param mixed    $history  The stored history.
	 * @param string   $key      The entry field that holds what happened.
	 * @param string   $idPrefix The entry id prefix, before the history index.
	 * @param callable $words    Turns what happened into the words the client reads.
	 *
	 * @return array<int, array{id: string, occurredAt: string, message: string}>
	 */
	private function moments(mixed $history, string $key, string $idPrefix, callable $words): array {
		if (is_array($history) === false) {
			return [];
		}

		$entries = [];
		foreach (array_values($history) as $index => $change) {
			$what = '';
			if (is_array($change) === true) {
				$what = $this->text(value: ($change[$key] ?? null));
			}

			if ($what === '') {
				continue;
			}

			$entries[] = [
				'id'         => $idPrefix.$index,
				'occurredAt' => $this->text(value: ($change['at'] ?? null)),
				'message'    => $words($what),
			];
		}

		return $entries;
	}//end moments()

	/**
	 * What the request itself says, as the conversation's first entries (board
	 * conduction/PtTicket): the client's own description as the opening
	 * message, then every answer the handler sent on the ticket
	 * (`portalAnswers`, else the latest `customerMessage`). These live on the
	 * request, not as interactions, so without them a ticket with answers
	 * reads 'no messages yet'.
	 *
	 * @param array<string, mixed> $request   The request ticket.
	 * @param string               $requestId The request ticket id.
	 *
	 * @return array<int, array<string, mixed>> The message entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	private function ownEntries(array $request, string $requestId): array {
		$entries = [];
		$opening = $this->text(value: ($request['description'] ?? null));
		if ($opening !== '') {
			$entries[] = [
				'id'         => $requestId.'-opening',
				'subject'    => '',
				'body'       => $opening,
				'receivedAt' => $this->text(value: ($request['occurredAt'] ?? ($request['@self']['created'] ?? null))),
				'direction'  => self::FROM_CLIENT,
				'senderName' => $this->text(value: ($request['reporterName'] ?? null)),
				'senderOrganisation' => $this->text(value: ($request['reporterOrganisation'] ?? null)),
				'read'       => true,
			];
		}

		return array_merge($entries, $this->answerEntries(request: $request, requestId: $requestId));
	}//end ownEntries()

	/**
	 * The handler's answers kept on the request: every `portalAnswers` entry
	 * with a message, then the latest `customerMessage` unless it is one of them.
	 *
	 * @param array<string, mixed> $request   The request ticket.
	 * @param string               $requestId The request ticket id.
	 *
	 * @return array<int, array<string, mixed>> The answer entries.
	 */
	private function answerEntries(array $request, string $requestId): array {
		$entries = $this->datedAnswers(request: $request, requestId: $requestId);
		$latest  = $this->text(value: ($request['customerMessage'] ?? null));
		if ($latest !== '' && in_array($latest, array_column($entries, 'body'), true) === false) {
			$said      = ['message' => $latest, 'sentAt' => $this->text(value: ($request['@self']['updated'] ?? null))];
			$entries[] = $this->answer(id: $requestId.'-answer-latest', said: ($said + $this->senderOf(request: $request)));
		}

		return $entries;
	}//end answerEntries()

	/**
	 * The `portalAnswers` of a request that carry a message, as case message entries.
	 *
	 * @param array<string, mixed> $request   The request ticket.
	 * @param string               $requestId The request ticket id.
	 *
	 * @return array<int, array<string, mixed>> The answer entries.
	 */
	private function datedAnswers(array $request, string $requestId): array {
		$answers = ($request['portalAnswers'] ?? null);
		if (is_array($answers) === false) {
			return [];
		}

		$entries = [];
		foreach (array_filter(array_values($answers), 'is_array') as $index => $answer) {
			$message = $this->text(value: ($answer['message'] ?? null));
			if ($message !== '') {
				$said      = ['message' => $message, 'sentAt' => $this->text(value: ($answer['createdAt'] ?? null))];
				$entries[] = $this->answer(id: $requestId.'-answer-'.$index, said: ($said + $this->senderOf(request: $request)));
			}
		}

		return $entries;
	}//end datedAnswers()

	/**
	 * Who the portal names as the sender of the handler's answers on a request.
	 *
	 * @param array<string, mixed> $request The request ticket.
	 *
	 * @return array<string, string> The `sender` ('' lets the portal choose).
	 */
	private function senderOf(array $request): array {
		// Who answered: the portal sender the handler chose, else the
		// handler's first name (TicketHandlerNameListener), never a user id.
		$sender = $this->text(value: ($request['portalSender'] ?? null));
		if ($sender === '') {
			$sender = $this->text(value: ($request['handlerName'] ?? null));
		}

		return ['sender' => $sender];
	}//end senderOf()

	/**
	 * One handler answer kept on the request, as a case message entry.
	 *
	 * @param string                $id   The entry id.
	 * @param array<string, string> $said The answer: `message`, `sentAt` and `sender` ('' lets the portal choose).
	 *
	 * @return array<string, mixed>
	 */
	private function answer(string $id, array $said): array {
		return [
			'id'         => $id,
			'subject'    => '',
			'body'       => $said['message'],
			'receivedAt' => $said['sentAt'],
			'direction'  => self::TO_CLIENT,
			'senderName' => $said['sender'],
			'read'       => true,
		];
	}//end answer()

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
