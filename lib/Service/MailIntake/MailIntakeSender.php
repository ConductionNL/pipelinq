<?php

/**
 * Who a ticket mail comes from, and the link from the mail to its ticket.
 *
 * The one contact with exactly the sender's address names the contact and
 * that contact's client (ticket-links-known-sender); a client's own address,
 * or else its corporate domain, names the client otherwise (REQ-ITQ-003).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\MailIntake
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\MailIntake;

use OCA\Pipelinq\Service\EmailMatchService;
use OCA\Pipelinq\Service\MailMessageKey;
use OCA\Pipelinq\Service\Support\TicketSenderParties;

/**
 * Resolves a ticket mail's sender and links the mail to its ticket.
 *
 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
 */
class MailIntakeSender {

	/**
	 * Constructor.
	 *
	 * @param EmailMatchService        $matcher Matches addresses and domains, and links mail.
	 * @param TicketSenderParties|null $senders The one contact with the sender's address, and its client.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly EmailMatchService $matcher,
		private readonly ?TicketSenderParties $senders=null,
	) {

	}//end __construct()

	/**
	 * The client and contact the sender's address, or else its domain, names.
	 *
	 * The one contact with exactly this address (case-insensitive) names the
	 * contact and that contact's client (ticket-links-known-sender). An address
	 * two contacts share links no contact. Without a client from the contact,
	 * a client whose own address is the sender's, or else whose domain is the
	 * sender's corporate domain, names the client (REQ-ITQ-003).
	 *
	 * @param string $sender The sender's address.
	 * @param string $domain The sender's domain.
	 *
	 * @return array<string, string> `client` and/or `contact`; empty when nothing matched.
	 *
	 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
	 */
	public function partiesOf(string $sender, string $domain): array {
		$party = [];
		if ($this->senders !== null) {
			$party = $this->senders->partiesFor(address: $sender);
		}

		$matches = $this->matcher->matchEmailToEntities(address: $sender);
		foreach ($matches as $match) {
			$type = $match['entityType'];
			$own  = ($type === 'client' || ($type === 'contact' && $this->senders === null));
			if ($own === true && isset($party[$type]) === false) {
				$party[$type] = (string) $match['entityId'];
			}
		}

		if (isset($party['client']) === false && $domain !== '') {
			$organisation = $this->matcher->matchDomainToOrganization(domain: $domain);
			if ($organisation !== null) {
				$party['client'] = (string) $organisation['entityId'];
			}
		}

		return $party;
	}//end partiesOf()

	/**
	 * Link a Mail message to the ticket it landed on.
	 *
	 * @param MailMessageKey $message The message.
	 * @param string         $uid     The message's IMAP uid.
	 * @param string         $ticket  The ticket id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-ticket-intake/spec.md#requirement-an-administrator-names-the-ticket-mailboxes-req-itq-003
	 */
	public function linkToTicket(MailMessageKey $message, string $uid, string $ticket): void {
		$this->matcher->linkMessageTo(message: $message, uid: $uid, objectId: $ticket, schemaKey: 'ticket_schema');

	}//end linkToTicket()
}//end class
