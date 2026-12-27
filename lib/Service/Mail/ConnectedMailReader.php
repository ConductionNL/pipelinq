<?php

/**
 * Reads a mail someone connected to a ticket or lead from Nextcloud Mail, as that person.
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

use Psr\Container\ContainerInterface;
use ReflectionMethod;
use Throwable;

/**
 * One message from Nextcloud Mail: its subject, its source and its attachments.
 *
 * Mail's services are resolved by name, so pipelinq runs without Mail. Every
 * read checks ownership: the account must be the person's own
 * (`AccountService::find`), Mail's own lookup only finds the person's messages,
 * and the message's folder must belong to that account.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */
class ConnectedMailReader {

	private const ACCOUNT_SERVICE = 'OCA\\Mail\\Service\\AccountService';
	private const MAIL_MANAGER    = 'OCA\\Mail\\Service\\MailManager';
	private const CLIENT_FACTORY  = 'OCA\\Mail\\IMAP\\IMAPClientFactory';

	/**
	 * @param ContainerInterface $container The server container.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The message, or null when Mail is absent or the message is not the person's.
	 *
	 * @param string $userId    The person who connected it.
	 * @param int    $accountId The Mail account.
	 * @param int    $messageId Mail's own message id.
	 *
	 * @return array{subject: string, source: string, attachments: array<int, array{name: string, mimeType: string, content: string}>}|null
	 *
	 * @throws Throwable When Mail cannot find or read the message.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function read(string $userId, int $accountId, int $messageId): ?array {
		if ($userId === '' || class_exists(self::MAIL_MANAGER) === false) {
			return null;
		}

		$account = $this->container->get(self::ACCOUNT_SERVICE)->find($userId, $accountId);
		$manager = $this->container->get(self::MAIL_MANAGER);
		$message = $manager->getMessage($userId, $messageId);
		$mailbox = $manager->getMailbox($userId, (int)$message->getMailboxId());
		if ((int)$mailbox->getAccountId() !== $accountId) {
			return null;
		}

		$source = $this->source(manager: $manager, account: $account, mailbox: (string)$mailbox->getName(), uid: (int)$message->getUid());

		return [
			'subject' => self::subject(source: $source),
			'source' => $source,
			'attachments' => self::attachments(found: $manager->getMailAttachments($account, $mailbox, $message)),
		];
	}//end read()

	/**
	 * The raw message: Mail 5 asks for an IMAP client, Mail 4 does not.
	 *
	 * @param object $manager Mail's manager.
	 * @param object $account The Mail account.
	 * @param string $mailbox The folder name.
	 * @param int    $uid     The message's IMAP uid.
	 *
	 * @return string The source, '' when Mail has none.
	 */
	private function source(object $manager, object $account, string $mailbox, int $uid): string {
		$first = ((new ReflectionMethod($manager, 'getSource'))->getParameters()[0] ?? null);
		if ($first === null || $first->getName() !== 'client') {
			return (string)$manager->getSource($account, $mailbox, $uid);
		}

		$client = $this->container->get(self::CLIENT_FACTORY)->getClient($account);
		try {
			return (string)$manager->getSource($client, $account, $mailbox, $uid);
		} finally {
			if (method_exists($client, 'logout') === true) {
				$client->logout();
			}
		}
	}//end source()

	/**
	 * The decoded subject of a raw message.
	 *
	 * @param string $source The raw message.
	 *
	 * @return string The subject, '' when it has none.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public static function subject(string $source): string {
		$block   = (preg_split('/\r?\n\r?\n/', $source, 2)[0] ?? '');
		$decoded = iconv_mime_decode_headers($block, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
		if (is_array($decoded) === false) {
			return '';
		}

		$subject = (array_change_key_case($decoded, CASE_LOWER)['subject'] ?? '');
		if (is_array($subject) === true) {
			$subject = (string)($subject[0] ?? '');
		}

		return trim((string)$subject);
	}//end subject()

	/**
	 * When a raw message was sent, from its Date header.
	 *
	 * @param string $source The raw message.
	 *
	 * @return string The moment as ATOM, '' when it has no readable date.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
	 */
	public static function sentAt(string $source): string {
		$block   = (preg_split('/\r?\n\r?\n/', $source, 2)[0] ?? '');
		$decoded = iconv_mime_decode_headers($block, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
		if (is_array($decoded) === false) {
			return '';
		}

		$date = (array_change_key_case($decoded, CASE_LOWER)['date'] ?? '');
		if (is_array($date) === true) {
			$date = (string)($date[0] ?? '');
		}

		$time = strtotime(trim((string)$date));
		if ($time === false) {
			return '';
		}

		return gmdate(DATE_ATOM, $time);
	}//end sentAt()

	/**
	 * Mail's attachments as name, type and content; empty ones are left out.
	 *
	 * @param mixed $found What Mail's getMailAttachments returned.
	 *
	 * @return array<int, array{name: string, mimeType: string, content: string}>
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public static function attachments(mixed $found): array {
		$files = [];
		foreach ((array)$found as $attachment) {
			if (is_object($attachment) === false || method_exists($attachment, 'getContent') === false) {
				continue;
			}

			$content = (string)$attachment->getContent();
			if ($content === '') {
				continue;
			}

			$files[] = [
				'name'     => self::optionalString(attachment: $attachment, getter: 'getName'),
				'mimeType' => self::optionalString(attachment: $attachment, getter: 'getType'),
				'content'  => $content,
			];
		}

		return $files;
	}//end attachments()

	/**
	 * What an attachment's getter returns as a string, or '' when it has no such getter.
	 *
	 * @param object $attachment The attachment.
	 * @param string $getter     The getter: getName or getType.
	 *
	 * @return string
	 */
	private static function optionalString(object $attachment, string $getter): string {
		if (method_exists($attachment, $getter) === false) {
			return '';
		}

		return (string)$attachment->$getter();
	}//end optionalString()
}//end class
