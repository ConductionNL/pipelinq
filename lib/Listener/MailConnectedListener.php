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
 * old one, so the added links are exactly the new ones. A failure is logged and
 * never undoes the connection.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */
class MailConnectedListener implements IEventListener {

	/**
	 * @param ConnectedMailFiler $filer       Files the mail.
	 * @param IAppConfig         $appConfig   Pipelinq's schema ids.
	 * @param IUserSession       $userSession The person who connected the mail.
	 * @param LoggerInterface    $logger      The logger.
	 */
	public function __construct(
		private readonly ConnectedMailFiler $filer,
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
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

		$new   = $event->getNewObject();
		$added = ConnectedMailFiler::addedLinks(old: $event->getOldObject(), new: $new);
		$user  = $this->userSession->getUser();
		if ($added === [] || $user === null || $this->isTicketOrLead(schema: (string)$new->getSchema()) === false) {
			return;
		}

		foreach ($added as $link) {
			try {
				$outcome = $this->filer->file(
					objectId: (string)$new->getUuid(),
					register: (string)$new->getRegister(),
					link: $link,
					userId: $user->getUID()
				);
			} catch (Throwable $e) {
				$this->logger->warning(
					'Pipelinq: filing a connected mail failed; the connection itself is saved',
					['object' => $new->getUuid(), 'mail' => $link, 'error' => $e->getMessage()]
				);
				continue;
			}

			if ($outcome['filed'] === false) {
				$this->logger->info(
					'Pipelinq: a connected mail was not filed',
					['object' => $new->getUuid(), 'mail' => $link, 'reason' => $outcome['reason']]
				);
			}
		}//end foreach
	}//end handle()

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
