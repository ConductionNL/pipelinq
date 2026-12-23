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
	 * The longest subject, in characters (the ticket schema's limit).
	 *
	 * @var int
	 */
	public const MAX_SUBJECT = 255;

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader       $reader      Reads the client.
	 * @param PortalRequestAttachments $attachments Checks the files.
	 * @param PortalMessageReply       $replies     Saves a portal message with its files.
	 * @param ITimeFactory             $time        The clock.
	 */
	public function __construct(
		private readonly MainRegisterReader $reader,
		private readonly PortalRequestAttachments $attachments,
		private readonly PortalMessageReply $replies,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Start a conversation for the client signed into the assertion.
	 *
	 * @param string                           $clientRef The client reference signed into the assertion.
	 * @param array{subject: string, text: string} $message The subject and the message.
	 * @param array<int, array<string, mixed>> $uploads   PHP's upload descriptors.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *         `sent`, `not_found` (no such client), `incomplete` (no subject or text, or too long)
	 *         or `too_many_files`.
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalMessageReply::refusal is a pure rule shared by both writers.
	 */
	public function start(string $clientRef, array $message, array $uploads): array {
		if (trim($clientRef) === '') {
			return ['status' => 'not_found'];
		}

		$client = $this->reader->find('client', $clientRef);
		if ($client === null) {
			return ['status' => 'not_found'];
		}

		$subject = trim($message['subject']);
		$text    = trim($message['text']);
		if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
			return ['status' => 'incomplete'];
		}

		$refusal = PortalMessageReply::refusal(text: $text, uploads: $uploads);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$files        = array_values(array_map(fn (array $upload) => $this->attachments->checkedFile(upload: $upload), $uploads));
		$organisation = null;
		if (is_string($client['@self']['organisation'] ?? null) === true && $client['@self']['organisation'] !== '') {
			$organisation = $client['@self']['organisation'];
		}

		return $this->replies->saveWithFiles(
			body: $this->opening(clientRef: $clientRef, subject: $subject, text: $text),
			organisation: $organisation,
			files: $files
		);
	}//end start()

	/**
	 * The message: an inbound portal interaction on the client that opens a
	 * conversation of its own, read by its writer.
	 *
	 * @param string $clientRef The client reference.
	 * @param string $subject   The trimmed subject.
	 * @param string $text      The trimmed message.
	 *
	 * @return array<string, mixed>
	 */
	private function opening(string $clientRef, string $subject, string $text): array {
		$now = $this->time->getDateTime()->format(DATE_ATOM);
		return [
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
	}//end opening()
}//end class
