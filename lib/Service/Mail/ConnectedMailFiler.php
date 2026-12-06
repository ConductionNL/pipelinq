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

use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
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
	 * @return array{filed: bool, reason: string, files: array<int, string>}
	 *
	 * @throws Throwable When Mail or OpenRegister fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalRequestAttachments::freeName is a pure stateless helper.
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

		$files = $this->container->get(self::FILE_SERVICE);
		$taken = self::names(files: $files->getFiles($objectId));
		$items = array_merge(
			[['name' => self::emlName(subject: $message['subject'], messageId: $messageId), 'content' => $message['source']]],
			$message['attachments']
		);

		$stored = [];
		foreach ($items as $index => $item) {
			$name = $item['name'];
			if ($name === '') {
				$name = 'attachment-'.$index;
			}

			$name = PortalRequestAttachments::freeName(name: $name, taken: $taken);
			$files->addFile(
				objectEntity: $objectId,
				registerId: $register,
				fileName: $name,
				content: $item['content'],
				share: false,
				tags: []
			);
			$taken[]  = $name;
			$stored[] = $name;
		}

		return ['filed' => true, 'reason' => '', 'files' => $stored];
	}//end file()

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
