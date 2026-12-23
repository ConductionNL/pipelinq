<?php

/**
 * A client starts a new conversation in the customer portal.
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
 * @spec openspec/changes/portal-message-start/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Portal\PortalMessages;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Writes a client's new message (board conduction/PtMessages "Nieuw bericht")
 * as an inbound portal interaction on the client, in the client's own
 * organisation, opening a conversation of its own, with the files they added.
 *
 * THE CLIENT IS CHECKED HERE, AGAIN. Portaliq signs the client's reference
 * into the assertion; this service reads that client unscoped (a portal
 * request has no Nextcloud user) and refuses a reference that names no client.
 *
 * Every file is checked before anything is written, so a refused file never
 * leaves a message without it.
 *
 * @spec openspec/changes/portal-message-start/tasks.md#task-1
 */
class PortalMessageStart {

	/**
	 * The schema a message lives in.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ticket';

	/**
	 * The longest subject, in characters (the ticket schema's limit).
	 *
	 * @var int
	 */
	public const MAX_SUBJECT = 255;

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
	 * Start a conversation for the client signed into the assertion.
	 *
	 * @param string                           $clientRef The client reference signed into the assertion.
	 * @param string                           $subject   The subject.
	 * @param string                           $text      The message.
	 * @param array<int, array<string, mixed>> $uploads   PHP's upload descriptors.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *         `sent`, `not_found` (no such client), `incomplete` (no subject or text, or too long)
	 *         or `too_many_files`.
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	public function start(string $clientRef, string $subject, string $text, array $uploads): array {
		$client = $this->client(clientRef: $clientRef);
		if ($client === null) {
			return ['status' => 'not_found'];
		}

		$subject = trim($subject);
		$text    = trim($text);
		$refusal = self::refusal(subject: $subject, text: $text, uploads: $uploads);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$files   = array_values(array_map(fn (array $upload) => $this->attachments->checkedFile(upload: $upload), $uploads));
		$now     = $this->time->getDateTime()->format(DATE_ATOM);
		$message = [
			'ticketType'   => 'interaction',
			'channel'      => 'portal',
			'direction'    => 'inbound',
			'status'       => 'new',
			'client'       => $clientRef,
			'title'        => $subject,
			'description'  => $text,
			'occurredAt'   => $now,
			'portalSender' => PortalMessageReply::OWN_SENDER,
			// The client wrote it, so it is never new to them.
			'portalReadAt' => $now,
		];

		$saved = $this->reader->save(self::SCHEMA, $message, null, $this->organisationOf(object: $client));
		$id    = $this->idOf(object: $saved);
		if ($files !== [] && $id !== '') {
			$this->storeFiles(message: $saved, messageId: $id, files: $files);
		}

		return ['status' => 'sent', 'id' => $id, 'attachmentCount' => count($files)];
	}//end start()

	/**
	 * Why a message cannot be sent; null when it can.
	 *
	 * @param string                           $subject The trimmed subject.
	 * @param string                           $text    The trimmed message.
	 * @param array<int, array<string, mixed>> $uploads PHP's upload descriptors.
	 *
	 * @return string|null `incomplete`, `too_many_files` or null.
	 */
	private static function refusal(string $subject, string $text, array $uploads): string|null {
		if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
			return 'incomplete';
		}

		if ($text === '' || mb_strlen($text) > PortalMessageReply::MAX_TEXT) {
			return 'incomplete';
		}

		if (count($uploads) > PortalMessages::REPLY_MAX_FILES) {
			return 'too_many_files';
		}

		return null;
	}//end refusal()

	/**
	 * The client the reference names, or null.
	 *
	 * @param string $clientRef The client reference.
	 *
	 * @return array<string, mixed>|null
	 */
	private function client(string $clientRef): ?array {
		if (trim($clientRef) === '') {
			return null;
		}

		return $this->reader->find('client', $clientRef);
	}//end client()

	/**
	 * The organisation an object belongs to; null without one.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string|null The organisation.
	 */
	private function organisationOf(array $object): string|null {
		$organisation = $this->stringOf(value: ($object['@self']['organisation'] ?? null));
		if ($organisation === '') {
			return null;
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * Store the checked files on the message and name them on it.
	 *
	 * @param array<string, mixed>                    $message   The saved message.
	 * @param string                                  $messageId Its id.
	 * @param array<int, array{0: string, 1: string}> $files     The checked names and contents.
	 *
	 * @return void
	 *
	 * @throws PortalException When a file cannot be stored.
	 */
	private function storeFiles(array $message, string $messageId, array $files): void {
		$register = $this->stringOf(value: ($message['@self']['register'] ?? null));
		$ids      = [];
		foreach ($files as [$name, $content]) {
			[$fileId] = $this->attachments->storeOn(ticketId: $messageId, register: $register, name: $name, content: $content);
			$ids[]    = $fileId;
		}

		$message['attachmentIds'] = $ids;
		$this->reader->save(self::SCHEMA, $message, $messageId);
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
