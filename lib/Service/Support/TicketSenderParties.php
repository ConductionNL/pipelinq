<?php

/**
 * The contact and client a support ticket's sender already is.
 *
 * Ruben, 18 December 2026: a client follows its tickets in its portal, and a
 * portal shows a client only the tickets linked to that client. A ticket from
 * the website support form or from mail to a ticket mailbox therefore names
 * the contact whose e-mail address the sender used, and that contact's client.
 *
 * Only an exact address links (case-insensitive). Two contacts with one
 * address link nothing: guessing would show a ticket to the wrong client. An
 * unknown sender links nothing either; a support request never creates a
 * contact or a client, staff link it later.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a ticket sender's address to one contact and its client.
 *
 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
 */
class TicketSenderParties {

	/**
	 * The contact schema slug.
	 *
	 * @var string
	 */
	public const CONTACT_SCHEMA_SLUG = 'contact';

	/**
	 * Constructor.
	 *
	 * @param SystemObjectStoreInterface $store  Register-scoped object access as the system account.
	 * @param LoggerInterface            $logger PSR logger, for an address two contacts share.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly SystemObjectStoreInterface $store,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The parties a new ticket from a web form gets: the reporter's contact
	 * and client, leaving out a value the ticket already names.
	 *
	 * Never throws: a ticket must be stored whatever the lookup does.
	 *
	 * @param array<string, mixed> $ticket The ticket as it is about to be stored.
	 *
	 * @return array<string, string> `contact` and/or `client` to set; empty when there is nothing to add.
	 *
	 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
	 */
	public function patchFor(array $ticket): array {
		$email = trim((string)($ticket['reporterEmail'] ?? ''));
		if ($email === '') {
			return [];
		}

		try {
			$parties = $this->partiesFor(address: $email);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: a submitted ticket could not get its contact or client', ['reason' => $e->getMessage()]);
			return [];
		}

		return array_filter(
			$parties,
			static fn (string $value, string $key): bool => trim((string)($ticket[$key] ?? '')) === '',
			ARRAY_FILTER_USE_BOTH
		);

	}//end patchFor()

	/**
	 * The `contact` and `client` of the one contact with this address.
	 *
	 * The address is looked up lower-cased and as given, because OpenRegister's
	 * filter has no case-insensitive equality; a row only counts when its
	 * address equals the sender's, ignoring case.
	 *
	 * @param string $address The sender's e-mail address.
	 *
	 * @return array<string, string> `contact` and, when the contact has one, `client`; empty for an unknown or shared address.
	 *
	 * @spec openspec/changes/ticket-links-known-sender/specs/inbound-ticket-intake/spec.md#requirement-a-ticket-from-a-known-sender-names-its-contact-and-client
	 */
	public function partiesFor(string $address): array {
		$email = strtolower(trim($address));
		if (str_contains($email, '@') === false) {
			return [];
		}

		$contacts = $this->contactsWith(email: $email, candidates: array_unique([$email, trim($address)]));
		if (count($contacts) > 1) {
			$this->logger->warning(
				'Pipelinq: a ticket sender matches more than one contact, the ticket is not linked',
				['contacts' => array_keys($contacts)]
			);
		}

		if (count($contacts) !== 1) {
			return [];
		}

		return $this->partiesOf(contactId: (string)array_key_first($contacts), contact: reset($contacts));

	}//end partiesFor()

	/**
	 * The contact and, when it has one, its client.
	 *
	 * @param string               $contactId The contact's id.
	 * @param array<string, mixed> $contact   The contact.
	 *
	 * @return array<string, string>
	 */
	private function partiesOf(string $contactId, array $contact): array {
		$client = trim((string)($contact['client'] ?? ''));
		if ($client === '') {
			return ['contact' => $contactId];
		}

		return ['contact' => $contactId, 'client' => $client];

	}//end partiesOf()

	/**
	 * The contacts whose address equals the sender's, by id.
	 *
	 * @param string             $email      The address, lower-cased.
	 * @param array<int, string> $candidates The spellings to look up.
	 *
	 * @return array<string, array<string, mixed>> The matching contacts, keyed by id.
	 */
	private function contactsWith(string $email, array $candidates): array {
		$found = [];
		foreach ($candidates as $candidate) {
			foreach ($this->rowsWith(email: $candidate) as $row) {
				$id = $this->store->idOf(payload: $row);
				if ($id !== '' && strtolower(trim((string)($row['email'] ?? ''))) === $email) {
					$found[$id] = $row;
				}
			}
		}

		return $found;

	}//end contactsWith()

	/**
	 * The contact rows the store returns for one address; a failed lookup is logged and finds none.
	 *
	 * @param string $email The address as looked up.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsWith(string $email): array {
		try {
			return $this->store->findAll(schemaSlug: self::CONTACT_SCHEMA_SLUG, filters: ['email' => $email]);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: the contact of a ticket sender could not be looked up', ['reason' => $e->getMessage()]);
			return [];
		}

	}//end rowsWith()
}//end class
