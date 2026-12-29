<?php

/**
 * A client replies to one of their messages in the customer portal.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Portal\PortalMessages;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Writes a client's reply to one of their portal messages (board
 * zuidwaard/PtMessages) as a new inbound portal interaction on the same
 * client, linked to the conversation, with the files they added.
 *
 * THE CLIENT IS CHECKED HERE, AGAIN. Portaliq proved the message is the
 * client's through the `myMessages` scope before it forwarded, and signs
 * the client's reference into the assertion; this service reads the message
 * unscoped (a portal request has no Nextcloud user) and refuses any message
 * that is not a portal interaction on that client.
 *
 * Every file is checked before anything is written, so a refused file never
 * leaves a reply without it.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
class PortalMessageReply {

	/**
	 * The schema a message lives in.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ticket';

	/**
	 * The longest reply text, in characters.
	 *
	 * @var int
	 */
	public const MAX_TEXT = 5000;

	/**
	 * The longest title, in characters (the ticket schema's limit).
	 *
	 * @var int
	 */
	private const MAX_TITLE = 255;

	/**
	 * Who the client reads as the writer of their own message.
	 *
	 * @var string
	 */
	public const OWN_SENDER = 'Jij';

	/**
	 * The fields a reply takes over from the message it answers: the lead and
	 * the staff member it is about, and what the portal shows beside it.
	 *
	 * @var array<int, string>
	 */
	private const CARRIED = ['lead', 'assignee', 'category', 'portalAbout', 'portalAboutLink', 'portalTab'];

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader       $reader      The main-register reader/writer.
	 * @param PortalRequestAttachments $attachments Checks and stores the files.
	 * @param ITimeFactory             $time        The clock.
	 */
	public function __construct(
		private readonly MainRegisterReader $reader,
		private readonly PortalRequestAttachments $attachments,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Reply to the client's own portal message.
	 *
	 * @param string                           $clientRef The client reference signed into the assertion.
	 * @param string                           $messageId The message replied to.
	 * @param string                           $text      The reply.
	 * @param array<int, array<string, mixed>> $uploads   PHP's upload descriptors.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *         `sent`, `not_found` (not the client's portal message), `incomplete` (no text, or too long)
	 *         or `too_many_files`.
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function reply(string $clientRef, string $messageId, string $text, array $uploads): array {
		$message = $this->ownMessage(clientRef: $clientRef, messageId: $messageId);
		if ($message === null) {
			return ['status' => 'not_found'];
		}

		return $this->sendChecked(message: $message, answer: new PortalAnswer(target: $messageId, text: $text, uploads: $uploads));
	}//end reply()

	/**
	 * A client's answer, with files, on one of its organisation's own requests
	 * (board commonground/PtTickets "Bestand toevoegen"): an inbound portal
	 * interaction under the request, so it joins the request's conversation.
	 *
	 * The request must be a `request` ticket of the caller's client; anything
	 * else reads as not found, so a foreign id reveals nothing. A closed
	 * request still takes the answer: reopening is the handler's call.
	 *
	 * @param string       $clientRef The client reference signed into the assertion.
	 * @param PortalAnswer $answer    The request answered (`target`), the text and the uploads.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *         `sent`, `not_found` (not the client's request), `incomplete` or `too_many_files`.
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function replyToRequest(string $clientRef, PortalAnswer $answer): array {
		$request = $this->ownRequest(clientRef: $clientRef, requestId: $answer->target);
		if ($request === null) {
			return ['status' => 'not_found'];
		}

		// The request opens its own conversation, whatever it hangs under.
		$request['parentTicket'] = '';
		return $this->sendChecked(message: $request, answer: $answer);
	}//end replyToRequest()

	/**
	 * Refuse an empty or too long answer and one with too many files, else
	 * check the files and send the answer under `$message`.
	 *
	 * @param array<string, mixed> $message The ticket answered.
	 * @param PortalAnswer         $answer  The answer as posted.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	private function sendChecked(array $message, PortalAnswer $answer): array {
		$text    = trim($answer->text);
		$refusal = self::refusal(text: $text, uploads: $answer->uploads);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$files = array_values(array_map(fn (array $upload) => $this->attachments->checkedFile(upload: $upload), $answer->uploads));
		return $this->send(message: $message, reply: ['messageId' => $answer->target, 'text' => $text, 'files' => $files]);
	}//end sendChecked()

	/**
	 * The caller's own request ticket, or null.
	 *
	 * @param string $clientRef The caller's client reference.
	 * @param string $requestId The request id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	private function ownRequest(string $clientRef, string $requestId): ?array {
		if ($clientRef === '' || $requestId === '') {
			return null;
		}

		$request = $this->reader->find(self::SCHEMA, $requestId);
		if ($this->isClientRequest(ticket: $request, clientRef: $clientRef) === false) {
			return null;
		}

		return $request;
	}//end ownRequest()

	/**
	 * Whether a ticket is a request of this client.
	 *
	 * @param array<string, mixed>|null $ticket    The ticket, if found.
	 * @param string                    $clientRef The caller's client reference.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	private function isClientRequest(?array $ticket, string $clientRef): bool {
		return $ticket !== null
			&& ($ticket['ticketType'] ?? null) === 'request'
			&& $this->stringOf(value: ($ticket['client'] ?? null)) === $clientRef;
	}//end isClientRequest()

	/**
	 * Save the reply in the message's organisation and store its checked files on it.
	 *
	 * @param array<string, mixed>                                         $message The message replied to.
	 * @param array{messageId: string, text: string, files: array<int, mixed>} $reply   The reply and its checked files.
	 *
	 * @return array{status: string, id: string, attachmentCount: int}
	 */
	private function send(array $message, array $reply): array {
		$body = $this->replyTo(message: $message, messageId: $reply['messageId'], text: $reply['text']);
		return $this->saveWithFiles(draft: ['body' => $body, 'organisation' => $this->organisationOf(message: $message)], files: $reply['files']);
	}//end send()

	/**
	 * Save a portal message in an organisation and store its checked files on it.
	 * Shared with PortalMessageStart, which writes a message that opens a conversation.
	 *
	 * @param array{body: array<string, mixed>, organisation: string|null} $draft The message to save and its organisation.
	 * @param array<int, array{0: string, 1: string}>                       $files The checked names and contents.
	 *
	 * @return array{status: string, id: string, attachmentCount: int}
	 *
	 * @throws PortalException When a file cannot be stored.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	public function saveWithFiles(array $draft, array $files): array {
		$saved = $this->reader->save(self::SCHEMA, $draft['body'], null, $draft['organisation']);
		$id    = $this->idOf(object: $saved);
		if ($files !== [] && $id !== '') {
			$this->storeFiles(reply: $saved, replyId: $id, files: $files);
		}

		return ['status' => 'sent', 'id' => $id, 'attachmentCount' => count($files)];
	}//end saveWithFiles()

	/**
	 * Why a reply cannot be sent: no text or too long, or too many files; null when it can.
	 *
	 * @param string                           $text    The trimmed reply.
	 * @param array<int, array<string, mixed>> $uploads PHP's upload descriptors.
	 *
	 * @return string|null `incomplete`, `too_many_files` or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public static function refusal(string $text, array $uploads): string|null {
		if ($text === '' || mb_strlen($text) > self::MAX_TEXT) {
			return 'incomplete';
		}

		if (count($uploads) > PortalMessages::REPLY_MAX_FILES) {
			return 'too_many_files';
		}

		return null;
	}//end refusal()

	/**
	 * The organisation the message belongs to, so the reply lands there too; null without one.
	 *
	 * @param array<string, mixed> $message The message.
	 *
	 * @return string|null The organisation.
	 */
	private function organisationOf(array $message): string|null {
		$organisation = $this->stringOf(value: ($message['@self']['organisation'] ?? null));
		if ($organisation === '') {
			return null;
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * The message, when it is a portal interaction on the client.
	 *
	 * @param string $clientRef The client reference.
	 * @param string $messageId The message id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ownMessage(string $clientRef, string $messageId): ?array {
		if (in_array('', [$clientRef, $messageId], true) === true) {
			return null;
		}

		$message = $this->reader->find(self::SCHEMA, $messageId);
		if ($message !== null && $this->isPortalInteraction(message: $message, clientRef: $clientRef) === true) {
			return $message;
		}

		return null;
	}//end ownMessage()

	/**
	 * Whether the message is a portal interaction of the client.
	 *
	 * @param array<string, mixed> $message   The message.
	 * @param string               $clientRef The client reference.
	 *
	 * @return bool
	 */
	private function isPortalInteraction(array $message, string $clientRef): bool {
		return $this->stringOf(value: ($message['client'] ?? null)) === $clientRef
			&& ($message['ticketType'] ?? null) === 'interaction'
			&& ($message['channel'] ?? null) === 'portal';
	}//end isPortalInteraction()

	/**
	 * The reply: an inbound portal interaction on the same client, in the
	 * same conversation, open for the staff member it reaches.
	 *
	 * @param array<string, mixed> $message   The message replied to.
	 * @param string               $messageId Its id.
	 * @param string               $text      The reply text.
	 *
	 * @return array<string, mixed>
	 */
	private function replyTo(array $message, string $messageId, string $text): array {
		$now = $this->time->getDateTime()->format(DATE_ATOM);
		// The conversation: the message's own parent, or the message itself
		// when it opens the conversation.
		$conversation = $this->stringOf(value: ($message['parentTicket'] ?? null));
		if ($conversation === '') {
			$conversation = $messageId;
		}

		$reply = [
			'ticketType'   => 'interaction',
			'channel'      => 'portal',
			'direction'    => 'inbound',
			'status'       => 'new',
			'client'       => $this->stringOf(value: ($message['client'] ?? null)),
			'parentTicket' => $conversation,
			'title'        => mb_substr('Re: '.$this->stringOf(value: ($message['title'] ?? null)), 0, self::MAX_TITLE),
			'description'  => $text,
			'occurredAt'   => $now,
			'portalSender' => self::OWN_SENDER,
			// The client wrote it, so it is never new to them.
			'portalReadAt' => $now,
		];
		return $reply + $this->carriedFields(message: $message);
	}//end replyTo()

	/**
	 * The non-empty fields of the message that its reply carries along.
	 *
	 * @param array<string, mixed> $message The message replied to.
	 *
	 * @return array<string, string> The carried fields.
	 */
	private function carriedFields(array $message): array {
		$carried = [];
		foreach (self::CARRIED as $field) {
			$value = $this->stringOf(value: ($message[$field] ?? null));
			if ($value !== '') {
				$carried[$field] = $value;
			}
		}

		return $carried;
	}//end carriedFields()

	/**
	 * Store the checked files on the reply and name them on it.
	 *
	 * @param array<string, mixed>                    $reply   The saved reply.
	 * @param string                                  $replyId Its id.
	 * @param array<int, array{0: string, 1: string}> $files   The checked names and contents.
	 *
	 * @return void
	 *
	 * @throws PortalException When a file cannot be stored.
	 */
	private function storeFiles(array $reply, string $replyId, array $files): void {
		$register = $this->stringOf(value: ($reply['@self']['register'] ?? null));
		$ids      = [];
		foreach ($files as [$name, $content]) {
			[$fileId] = $this->attachments->storeOn(ticketId: $replyId, register: $register, name: $name, content: $content);
			$ids[]    = $fileId;
		}

		$reply['attachmentIds'] = $ids;
		$this->reader->save(self::SCHEMA, $reply, $replyId);
	}//end storeFiles()

	/**
	 * An object's id: `id`, `uuid` or `@self.id`, or '' when it has none.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string
	 */
	private function idOf(array $object): string {
		foreach ([($object['id'] ?? null), ($object['uuid'] ?? null), ($object['@self']['id'] ?? null)] as $candidate) {
			$id = $this->stringOf(value: $candidate);
			if ($id !== '') {
				return $id;
			}
		}

		return '';
	}//end idOf()

	/**
	 * A scalar as a trimmed string, '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function stringOf(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end stringOf()
}//end class
