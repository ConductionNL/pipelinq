<?php

/**
 * Files a mail connected to a ticket or lead on it: the message as .eml and every attachment.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Mail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Mail;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Pipelinq\Service\Ticket\TicketUploads;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Puts a connected mail in the record's files through OpenRegister's FileService.
 *
 * OpenRegister's Mail panel connects a mail by adding `<accountId>/<messageId>`
 * to the object's `mail` links, for an existing ticket or lead and for one it
 * just created from the mail, so this one step files both.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */
class ConnectedMailFiler {

	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * @param ConnectedMailReader $reader    Reads the message from Mail.
	 * @param ContainerInterface  $container The server container.
	 */
	public function __construct(
		private readonly ConnectedMailReader $reader,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The mail links a save added: those on the new object that were not on the old one.
	 *
	 * @param object|null $old The object before the save.
	 * @param object      $new The object after the save.
	 *
	 * @return array<int, string> The added `<accountId>/<messageId>` links.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public static function addedLinks(?object $old, object $new): array {
		return array_values(array_diff(self::links(entity: $new), self::links(entity: $old)));
	}//end addedLinks()

	/**
	 * The mail links on an object.
	 *
	 * @param object|null $entity The object.
	 *
	 * @return array<int, string>
	 */
	private static function links(?object $entity): array {
		if ($entity === null || is_callable([$entity, 'getMail']) === false) {
			return [];
		}

		$links = $entity->getMail();
		if (is_array($links) === false) {
			return [];
		}

		return array_values(array_unique(array_map('strval', array_filter($links, 'is_scalar'))));
	}//end links()

	/**
	 * The account and message a link names, or null for anything else.
	 *
	 * @param string $link The link, `<accountId>/<messageId>`.
	 *
	 * @return array{0: int, 1: int}|null
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public static function parseLink(string $link): ?array {
		if (preg_match('/^(\d+)\/(\d+)$/', trim($link), $match) !== 1) {
			return null;
		}

		return [(int)$match[1], (int)$match[2]];
	}//end parseLink()

	/**
	 * The name the message gets: its subject made safe for a file name, with `.eml`.
	 *
	 * @param string $subject   The subject.
	 * @param int    $messageId Mail's id, for a mail without subject.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public static function emlName(string $subject, int $messageId): string {
		$safe = (string)preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', ' ', $subject);
		$safe = trim(mb_substr(trim((string)preg_replace('/\s+/', ' ', $safe)), 0, 120));
		if ($safe === '') {
			$safe = 'mail-'.$messageId;
		}

		return $safe.'.eml';
	}//end emlName()

	/**
	 * File one connected mail on the record.
	 *
	 * @param string $objectId The ticket or lead.
	 * @param string $register The register it lives in.
	 * @param string $link     The mail link, `<accountId>/<messageId>`.
	 * @param string $userId   The person who connected it.
	 *
	 * @return array{filed: bool, reason: string, files: array<int, string>, subject?: string, sentAt?: string}
	 *         With the mail's subject and sending moment when it was read.
	 *
	 * @throws Throwable When Mail or OpenRegister fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectedMailReader::sentAt is a pure stateless header reader.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function file(string $objectId, string $register, string $link, string $userId): array {
		$ids = self::parseLink(link: $link);
		if ($ids === null) {
			return ['filed' => false, 'reason' => 'not a Mail link', 'files' => []];
		}

		[$accountId, $messageId] = $ids;
		$message = $this->reader->read(userId: $userId, accountId: $accountId, messageId: $messageId);
		if ($message === null || $message['source'] === '') {
			return ['filed' => false, 'reason' => 'the mail is not readable for this user', 'files' => []];
		}

		$items  = self::itemsOf(message: $message, messageId: $messageId);
		$stored = $this->store(record: ['id' => $objectId, 'register' => $register], items: $items);
		return [
			'filed'   => true,
			'reason'  => '',
			'files'   => $stored,
			'subject' => $message['subject'],
			'sentAt'  => ConnectedMailReader::sentAt(source: $message['source']),
		];
	}//end file()

	/**
	 * What a mail files: the whole mail as an .eml first, then its attachments.
	 *
	 * @param array{subject: string, source: string, attachments: array<int, array{name: string, content: string}>} $message   The mail as Mail reads it.
	 * @param int                                                                                                 $messageId The mail's id.
	 *
	 * @return array<int, array{name: string, content: string}>
	 */
	private static function itemsOf(array $message, int $messageId): array {
		return array_merge(
			[['name' => self::emlName(subject: $message['subject'], messageId: $messageId), 'content' => $message['source']]],
			$message['attachments']
		);
	}//end itemsOf()

	/**
	 * Add the mail's files to the record, each under a name that is free there.
	 *
	 * @param array{id: string, register: string}                 $record The ticket or lead and its register.
	 * @param array<int, array{name: string, content: string}> $items  The .eml and the attachments.
	 *
	 * @return array<int, string> The names the files were stored under.
	 *
	 * @throws Throwable When OpenRegister fails.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	private function store(array $record, array $items): array {
		$files = $this->container->get(self::FILE_SERVICE);
		$names = self::freeNames(items: $items, taken: self::names(files: $files->getFiles($record['id'])));
		foreach ($items as $index => $item) {
			$files->addFile(
				target: new FileTarget(object: $record['id'], registerId: $record['register']),
				upload: new FileUpload(fileName: $names[$index], content: $item['content'], share: false)
			);
		}

		return $names;
	}//end store()

	/**
	 * A free name for every item, in order: its own name (or `attachment-<n>`
	 * when it has none), made unique against the record and the items before it.
	 *
	 * @param array<int, array{name: string, content: string}> $items The items.
	 * @param array<int, string>                               $taken The names already on the record.
	 *
	 * @return array<int|string, string> The names, keyed like the items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TicketUploads::freeName is a pure stateless helper.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	private static function freeNames(array $items, array $taken): array {
		$names = [];
		foreach ($items as $index => $item) {
			$name = $item['name'];
			if ($name === '') {
				$name = 'attachment-'.$index;
			}

			$name          = TicketUploads::freeName(name: $name, taken: $taken);
			$taken[]       = $name;
			$names[$index] = $name;
		}

		return $names;
	}//end freeNames()

	/**
	 * The names of the files already on the record.
	 *
	 * @param mixed $files What FileService::getFiles returned.
	 *
	 * @return array<int, string>
	 */
	private static function names(mixed $files): array {
		$names = [];
		foreach ((array)$files as $file) {
			if (is_object($file) === true && method_exists($file, 'getName') === true) {
				$names[] = (string)$file->getName();
			}
		}

		return $names;
	}//end names()
}//end class
