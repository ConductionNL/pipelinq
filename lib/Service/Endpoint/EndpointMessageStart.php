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

namespace OCA\Pipelinq\Service\Endpoint;

use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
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
class EndpointMessageStart {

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
	 * @param EndpointMessageReply       $replies     Saves a portal message with its files.
	 * @param ITimeFactory             $time        The clock.
	 */
	public function __construct(
		private readonly MainRegisterReader $reader,
		private readonly PortalRequestAttachments $attachments,
		private readonly EndpointMessageReply $replies,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Start a conversation for the client signed into the assertion.
	 *
	 * @param string                                                                           $clientRef The client reference.
	 * @param array{subject: string, text: string, uploads: array<int, array<string, mixed>>} $message   Subject, text, uploads.
	 *
	 * @return array{status: string, id?: string, attachmentCount?: int}
	 *         `sent`, `not_found` (no such client), `incomplete` (no subject or text, or too long)
	 *         or `too_many_files`.
	 *
	 * @throws PortalException When a file is refused or cannot be stored.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	public function start(string $clientRef, array $message): array {
		$client = $this->client(clientRef: $clientRef);
		if ($client === null) {
			return ['status' => 'not_found'];
		}

		$refusal = self::refusal(message: $message);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$files = array_values(array_map(fn (array $upload) => $this->attachments->checkedFile(upload: $upload), $message['uploads']));
		$draft = ['body' => $this->opening(clientRef: $clientRef, message: $message), 'organisation' => self::organisationOf(client: $client)];
		return $this->replies->saveWithFiles(draft: $draft, files: $files);
	}//end start()

	/**
	 * The client the reference names, or null.
	 *
	 * @param string $clientRef The client reference.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	private function client(string $clientRef): ?array {
		if (trim($clientRef) === '') {
			return null;
		}

		return $this->reader->find('client', $clientRef);
	}//end client()

	/**
	 * Why a new message cannot be sent: no subject or a too long one, then the
	 * reply's rule for the text and the files; null when it can.
	 *
	 * @param array{subject: string, text: string, uploads: array<int, array<string, mixed>>} $message The message.
	 *
	 * @return string|null `incomplete`, `too_many_files` or null.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EndpointMessageReply::refusal is a pure rule shared by both writers.
	 */
	private static function refusal(array $message): ?string {
		$subject = trim($message['subject']);
		if ($subject === '' || mb_strlen($subject) > self::MAX_SUBJECT) {
			return 'incomplete';
		}

		return EndpointMessageReply::refusal(text: trim($message['text']), uploads: $message['uploads']);
	}//end refusal()

	/**
	 * The client's organisation, so the message lands where its other interactions live; null without one.
	 *
	 * @param array<string, mixed> $client The client.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	private static function organisationOf(array $client): ?string {
		$organisation = ($client['@self']['organisation'] ?? null);
		if (is_string($organisation) === false || $organisation === '') {
			return null;
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * The message: an inbound portal interaction on the client that opens a
	 * conversation of its own, read by its writer.
	 *
	 * @param string                                $clientRef The client reference.
	 * @param array{subject: string, text: string} $message   The subject and the message.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	private function opening(string $clientRef, array $message): array {
		$now = $this->time->getDateTime()->format(DATE_ATOM);
		return [
			'ticketType'   => 'interaction',
			'channel'      => 'portal',
			'direction'    => 'inbound',
			'status'       => 'new',
			'client'       => $clientRef,
			'title'        => trim($message['subject']),
			'description'  => trim($message['text']),
			'occurredAt'   => $now,
			'portalSender' => EndpointMessageReply::OWN_SENDER,
			// The client wrote it, so it is never new to them.
			'portalReadAt' => $now,
		];
	}//end opening()
}//end class
