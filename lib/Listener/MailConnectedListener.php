<?php

/**
 * A mail connected to a ticket or lead from Nextcloud Mail is filed on it.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Mail\ConnectedMailContactmoment;
use OCA\Pipelinq\Service\Mail\ConnectedMailFiler;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Files every mail a save added to a ticket's or lead's mail links.
 *
 * OpenRegister's Mail panel connects a mail through `_linked/mail`, which saves
 * the object and dispatches ObjectUpdatedEvent with the stored object as the
 * old one, so the added links are exactly the new ones. On a request or
 * complaint each added mail is also recorded as its inbound e-mail
 * contactmoment. A failure is logged and never undoes the connection.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */
class MailConnectedListener implements IEventListener {

	/**
	 * @param ConnectedMailFiler         $filer        Files the mail.
	 * @param IAppConfig                 $appConfig    Pipelinq's schema ids.
	 * @param IUserSession               $userSession  The person who connected the mail.
	 * @param LoggerInterface            $logger       The logger.
	 * @param ConnectedMailContactmoment $contactmoment Records the mail as the ticket's contactmoment.
	 */
	public function __construct(
		private readonly ConnectedMailFiler $filer,
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ConnectedMailContactmoment $contactmoment,
	) {
	}//end __construct()

	/**
	 * File the mails the save added.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectedMailFiler::addedLinks is a pure stateless helper.
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$new    = $event->getNewObject();
		$added  = ConnectedMailFiler::addedLinks(old: $event->getOldObject(), new: $new);
		$userId = $this->fileAs(new: $new, added: $added);
		if ($userId === null) {
			return;
		}

		foreach ($added as $link) {
			$this->fileOne(target: ['object' => $new, 'userId' => $userId], link: $link);
		}
	}//end handle()

	/**
	 * Who the added mails are filed as: the signed-in user, when mails were
	 * added to a pipelinq ticket or lead; else null and nothing is filed.
	 *
	 * @param object             $new   The saved object.
	 * @param array<int, string> $added The mail links added by this save.
	 *
	 * @return string|null The user id.
	 */
	private function fileAs(object $new, array $added): string|null {
		$user = $this->userSession->getUser();
		if ($added === [] || $user === null || $this->isTicketOrLead(schema: (string)$new->getSchema()) === false) {
			return null;
		}

		return $user->getUID();
	}//end fileAs()

	/**
	 * File one connected mail on the record; a failure is logged, never thrown,
	 * because the connection itself is already saved.
	 *
	 * @param array{object: object, userId: string} $target The ticket or lead, and who connected the mail.
	 * @param string                                $link   The mail link, `<accountId>/<messageId>`.
	 *
	 * @return void
	 */
	private function fileOne(array $target, string $link): void {
		$new = $target['object'];
		try {
			$outcome = $this->filer->file(objectId: (string)$new->getUuid(), register: (string)$new->getRegister(), link: $link, userId: $target['userId']);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: filing a connected mail failed; the connection itself is saved',
				['object' => $new->getUuid(), 'mail' => $link, 'error' => $e->getMessage()]
			);
			$outcome = ['filed' => false, 'reason' => $e->getMessage()];
		}

		if ($outcome['filed'] === false) {
			$this->logger->info('Pipelinq: a connected mail was not filed', ['object' => $new->getUuid(), 'mail' => $link, 'reason' => $outcome['reason']]);
		}

		$this->recordContactmoment(object: $new, link: $link, mail: $outcome);
	}//end fileOne()

	/**
	 * Record the mail as the ticket's contactmoment; a failure is logged, never
	 * thrown, because the connection itself is already saved.
	 *
	 * @param object               $object The ticket.
	 * @param string               $link   The mail link.
	 * @param array<string, mixed> $mail   The filing outcome, with the mail's subject and date when it was read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
	 */
	private function recordContactmoment(object $object, string $link, array $mail): void {
		try {
			$this->contactmoment->record(
				ticket: ['id' => (string)$object->getUuid(), 'data' => (array)$object->getObject()],
				link: $link,
				mail: ['subject' => (string)($mail['subject'] ?? ''), 'sentAt' => (string)($mail['sentAt'] ?? '')]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: a connected mail could not be recorded as a contactmoment',
				['object' => $object->getUuid(), 'mail' => $link, 'error' => $e->getMessage()]
			);
		}
	}//end recordContactmoment()

	/**
	 * Whether a schema id is pipelinq's ticket or lead schema.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return bool
	 */
	private function isTicketOrLead(string $schema): bool {
		if ($schema === '') {
			return false;
		}

		foreach (['ticket_schema', 'lead_schema'] as $key) {
			if ($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') === $schema) {
				return true;
			}
		}

		return false;
	}//end isTicketOrLead()
}//end class
