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
	 * The assignment words in each other language the portal can read, keyed by language.
	 *
	 * @var array<string, string>
	 */
	public const ASSIGNED_IN = ['en' => 'Assigned to %s'];

	/**
	 * The timeline entry id prefix per history field: a status or an assignment.
	 *
	 * @var array<string, string>
	 */
	private const MOMENT_IDS = ['status' => 'status-', 'name' => 'assigned-'];

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $tickets Reads the request and its messages.
	 * @param TicketFileNames    $files   Names the files a post came with.
	 */
	public function __construct(
		private readonly MainRegisterReader $tickets,
		private readonly TicketFileNames $files,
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
		$request = $this->requestWithClient(requestId: $requestId);
		if ($request === null) {
			return [];
		}

		$client = $this->text(value: $request['client']);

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

			$entries[] = $this->post(row: $row);
		}

		return $entries;
	}//end messages()

	/**
	 * The request ticket, when it is a request and names a client.
	 *
	 * @param string $requestId The request ticket id.
	 *
	 * @return array<string, mixed>|null The ticket, or null.
	 */
	private function requestWithClient(string $requestId): ?array {
		$request = $this->tickets->find(schemaKey: self::SCHEMA, id: $requestId);
		if ($request === null || ($request['ticketType'] ?? null) !== 'request') {
			return null;
		}

		if ($this->text(value: ($request['client'] ?? null)) === '') {
			return null;
		}

		return $request;
	}//end requestWithClient()

	/**
	 * The status timeline of one request ticket, oldest first (board
	 * conduction/PtTicket 'Tijdlijn').
	 *
	 * Read from the ticket's own `statusChanges` (TicketStatusChangesListener),
	 * which holds a status and a moment only, so nothing about who changed it
	 * reaches the client, merged with its `assignments`
	 * (TicketAssignmentsListener), each read as 'Toegewezen aan <name>'. The
	 * entries are portaliq's timeline shape, like the
	 * question timeline: id, occurredAt, message.
	 *
	 * Each entry also carries `messages`, its words per other language (the
	 * portal picks the page language's, as it does a block's `labels`), for
	 * every language in $labels besides Dutch: the status words from that
	 * language's labels, the assignment from ASSIGNED_IN.
	 *
	 * @param string                               $requestId The request ticket id, already proven to be the subject's.
	 * @param array<string, array<string, string>> $labels    Per language (`nl` is `message`), status value to its words.
	 *
	 * @return array<int, array<string, mixed>>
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

		$entries = array_merge(
			$this->statusEntries(history: $request['statusChanges'], labels: $labels),
			$this->assignmentEntries(history: ($request['assignments'] ?? null), languages: array_keys($labels))
		);

		// Oldest first; entries of one moment keep their order (status before assignment).
		$order = array_keys($entries);
		array_multisort(array_column($entries, 'occurredAt'), SORT_STRING, $order, SORT_NUMERIC, $entries);

		return $entries;
	}//end timeline()

	/**
	 * The status entries, each worded in every language of $labels; a status
	 * a language has no words for reads as its value.
	 *
	 * @param mixed                                $history The stored `statusChanges`.
	 * @param array<string, array<string, string>> $labels  Per language, status value to its words.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statusEntries(mixed $history, array $labels): array {
		return array_map(
			static fn (array $entry): array => self::worded(
				entry: $entry,
				words: array_map(static fn (array $words): string => ($words[$entry['message']] ?? $entry['message']), $labels)
			),
			$this->moments(history: $history, key: 'status')
		);
	}//end statusEntries()

	/**
	 * The assignment entries, 'Toegewezen aan <name>' and the same in each
	 * asked language that has assignment words (ASSIGNED_IN).
	 *
	 * @param mixed              $history   The stored `assignments`.
	 * @param array<int, string> $languages The languages asked.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function assignmentEntries(mixed $history, array $languages): array {
		$templates = ['nl' => self::ASSIGNED] + array_intersect_key(self::ASSIGNED_IN, array_flip($languages));

		return array_map(
			static fn (array $entry): array => self::worded(
				entry: $entry,
				words: array_map(static fn (string $template): string => sprintf($template, $entry['message']), $templates)
			),
			$this->moments(history: $history, key: 'name')
		);
	}//end assignmentEntries()

	/**
	 * One timeline entry with its Dutch words as `message` and the words of
	 * any other language in `messages`.
	 *
	 * @param array{id: string, occurredAt: string, message: string} $entry The entry with what happened as its message.
	 * @param array<string, string>                                  $words The entry's words per language.
	 *
	 * @return array<string, mixed> The worded entry.
	 */
	private static function worded(array $entry, array $words): array {
		$worded = array_merge($entry, ['message' => ($words['nl'] ?? $entry['message'])]);
		$others = array_diff_key($words, ['nl' => true]);
		if ($others !== []) {
			$worded['messages'] = $others;
		}

		return $worded;
	}//end worded()

	/**
	 * Timeline entries from one `{<key>, at}` history on the ticket, with what
	 * happened as the message; the id is the key's prefix (MOMENT_IDS) and the
	 * entry's index in the history.
	 *
	 * @param mixed  $history The stored history.
	 * @param string $key     The entry field that holds what happened: status or name.
	 *
	 * @return array<int, array{id: string, occurredAt: string, message: string}>
	 */
	private function moments(mixed $history, string $key): array {
		$entries = [];
		foreach (array_values((array) $history) as $index => $change) {
			$what = $this->fieldOf(entry: $change, key: $key);
			if ($what !== '') {
				$entries[] = [
					'id'         => self::MOMENT_IDS[$key].$index,
					'occurredAt' => $this->fieldOf(entry: $change, key: 'at'),
					'message'    => $what,
				];
			}
		}

		return $entries;
	}//end moments()

	/**
	 * One text field of a history entry, '' when the entry is no map.
	 *
	 * @param mixed  $entry The history entry.
	 * @param string $key   The field.
	 *
	 * @return string The text.
	 */
	private function fieldOf(mixed $entry, string $key): string {
		if (is_array($entry) === false) {
			return '';
		}

		return $this->text(value: ($entry[$key] ?? null));
	}//end fieldOf()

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
			] + $this->filesOf(ticketId: $requestId, ids: ($request['attachmentIds'] ?? null));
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
		// handler's full display name, else the first name; never a user id.
		$sender = $this->text(value: ($request['portalSender'] ?? null));
		if ($sender === '') {
			$sender = $this->handlerFullName(request: $request);
		}

		return ['sender' => $sender];
	}//end senderOf()

	/**
	 * The current handler's full display name: the latest assignment
	 * (TicketAssignmentsListener) when its first word is the ticket's
	 * `handlerName`, else `handlerName` itself.
	 *
	 * @param array<string, mixed> $request The request ticket.
	 *
	 * @return string The handler's name ('' when the ticket has none).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-conversation-names-the-handler-in-full
	 */
	private function handlerFullName(array $request): string {
		$first = $this->text(value: ($request['handlerName'] ?? null));
		$name  = $this->latestAssignmentName(assignments: ($request['assignments'] ?? null));
		if ($first === '' || strtok(string: $name, token: " \t\n") !== $first) {
			return $first;
		}

		return $name;
	}//end handlerFullName()

	/**
	 * The display name of the latest assignment (TicketAssignmentsListener), or ''.
	 *
	 * @param mixed $assignments The ticket's `assignments`.
	 *
	 * @return string The name ('' when there is none).
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-conversation-names-the-handler-in-full
	 */
	private function latestAssignmentName(mixed $assignments): string {
		if (is_array($assignments) === false || $assignments === []) {
			return '';
		}

		$last = end($assignments);
		if (is_array($last) === false) {
			return '';
		}

		return $this->text(value: ($last['name'] ?? null));
	}//end latestAssignmentName()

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
	 * One message with the names of the files it came with.
	 *
	 * @param array<string, mixed> $row The interaction ticket.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	private function post(array $row): array {
		$entry = $this->entry(row: $row);

		return ($entry + $this->filesOf(ticketId: $entry['id'], ids: ($row['attachmentIds'] ?? null)));
	}//end post()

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
	 * The names of the files a post came with, as the entry's `files`; [] without any.
	 *
	 * The files are stored on the ticket that holds the post (the request for
	 * its opening, the interaction for a reply), so only that ticket's own
	 * files can be named.
	 *
	 * @param string $ticketId The ticket the post is.
	 * @param mixed  $ids      Its `attachmentIds`.
	 *
	 * @return array{files?: list<string>} The field, or [] when the post has no files.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	private function filesOf(string $ticketId, mixed $ids): array {
		$names = $this->files->names(ticketId: $ticketId, ids: $ids);
		if ($names === []) {
			return [];
		}

		return ['files' => $names];
	}//end filesOf()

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
