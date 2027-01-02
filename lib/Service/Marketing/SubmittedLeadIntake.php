<?php

/**
 * What a lead that arrived through a form still needs: its people and its touchpoint.
 *
 * Decision 179: a form submit creates the lead itself. The lead then carries
 * what the visitor typed (`submitterName`, `submitterEmail`,
 * `submitterOrganisation`) and what the page knew (`nonce`, `submittedAt`,
 * `pageId`, the touch blocks). This class turns that into the records sales
 * works with: the contact with that email address, matched or made; the
 * client with that organisation name, matched or made; and one `submit`
 * touchpoint.
 *
 * It works for any lead that carries those properties, whichever form made
 * it. It knows no campaign type and no page.
 *
 * The nonce is the page's own id for one submission. A lead whose nonce
 * already has a touchpoint is a redelivery, and gets neither a second
 * touchpoint nor new people.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Kernel\Contracts\SubmittedLeadIntakeInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\TouchpointServiceInterface;
use Override;

/**
 * Contact, client and touchpoint for a lead a form submitted.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class SubmittedLeadIntake implements SubmittedLeadIntakeInterface {

	/**
	 * The contact schema slug.
	 *
	 * @var string
	 */
	public const CONTACT_SCHEMA_SLUG = 'contact';

	/**
	 * The client schema slug.
	 *
	 * @var string
	 */
	public const CLIENT_SCHEMA_SLUG = 'client';

	/**
	 * Constructor.
	 *
	 * @param SystemObjectStoreInterface $store Register-scoped object access as the system account, access checks on.
	 * @param TouchpointServiceInterface $touchpoints The touchpoint log and its nonce guard.
	 * @param SubmitterIdentity|null $identity Gives a created contact or client its Nextcloud contact.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function __construct(
		private readonly SystemObjectStoreInterface $store,
		private readonly TouchpointServiceInterface $touchpoints,
		private readonly ?SubmitterIdentity $identity=null,
	) {
	}//end __construct()

	/**
	 * The contact, client and title a new lead gets before it is stored.
	 *
	 * Nothing for a lead no form submitted (no submitter email), and nothing
	 * for a redelivered submission. A value the lead already has is kept.
	 *
	 * @param array<string, mixed> $lead The lead as it is about to be stored.
	 *
	 * @return array<string, string> The properties to set; empty when there is nothing to add.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	#[Override]
	public function partiesFor(array $lead): array {
		$email = strtolower(trim((string)($lead['submitterEmail'] ?? '')));
		if ($email === '' || $this->alreadyRecorded(lead: $lead) === true) {
			return [];
		}

		$name = trim((string)($lead['submitterName'] ?? ''));
		$patch = $this->contactPatch(
			lead: $lead,
			submitter: ['email' => $email, 'name' => $name, 'phone' => trim((string)($lead['submitterPhone'] ?? ''))]
		);
		$patch = array_merge($patch, $this->clientPatch(lead: $lead));

		return array_merge($patch, $this->titleFor(lead: $lead, name: $name));
	}//end partiesFor()

	/**
	 * The contact a lead without one gets, matched or created from the submitter.
	 *
	 * @param array<string, mixed>                              $lead      The lead as it is about to be stored.
	 * @param array{email: string, name: string, phone: string} $submitter The submitter's email, lower-cased, name and phone.
	 *
	 * @return array<string, string> `contact`, or nothing.
	 */
	private function contactPatch(array $lead, array $submitter): array {
		if (trim((string)($lead['contact'] ?? '')) === '') {
			$contactId = $this->matchOrCreateContact(
				submitter: $submitter + [
					'submitted' => trim((string)$lead['submitterEmail']),
					'source' => (string)($lead['source'] ?? ''),
				]
			);
			if ($contactId !== '') {
				return ['contact' => $contactId];
			}
		}

		return [];
	}//end contactPatch()

	/**
	 * The client a lead without one gets, matched or created from the submitter's organisation.
	 *
	 * @param array<string, mixed> $lead The lead as it is about to be stored.
	 *
	 * @return array<string, string> `client`, or nothing.
	 */
	private function clientPatch(array $lead): array {
		$organisation = trim((string)($lead['submitterOrganisation'] ?? ''));
		if ($organisation !== '' && trim((string)($lead['client'] ?? '')) === '') {
			$clientId = $this->matchOrCreateClient(organisation: $organisation);
			if ($clientId !== '') {
				return ['client' => $clientId];
			}
		}

		return [];
	}//end clientPatch()

	/**
	 * The lead's title with the visitor's name, so two leads of one campaign can be told apart.
	 *
	 * @param array<string, mixed> $lead The lead.
	 * @param string               $name The submitted name, may be empty.
	 *
	 * The lead's title is translatable, so OpenRegister can hand it over as a map
	 * of language to text; each language then gets the name, and the map stays
	 * a map (cast to a string it read "Array: <name>").
	 *
	 * @return array<string, string|array<string, string>> `title`, or nothing when there is no name or the title already holds it.
	 */
	private function titleFor(array $lead, string $name): array {
		$title = ($lead['title'] ?? '');
		if ($name === '') {
			return [];
		}

		if (is_array($title) === true) {
			$named = array_map(fn (mixed $text): string => $this->namedTitle(title: trim((string)$text), name: $name), $title);
			if ($named === array_map(static fn (mixed $text): string => trim((string)$text), $title)) {
				return [];
			}

			return ['title' => $named];
		}

		$title = trim((string)$title);
		if (str_contains($title, $name) === true) {
			return [];
		}

		return ['title' => $this->namedTitle(title: $title, name: $name)];
	}//end titleFor()

	/**
	 * One title with the visitor's name added, unless it already holds it.
	 *
	 * @param string $title The title.
	 * @param string $name  The submitted name.
	 *
	 * @return string
	 */
	private function namedTitle(string $title, string $name): string {
		if (str_contains($title, $name) === true) {
			return $title;
		}

		return ltrim($title . ': ' . $name, ': ');
	}//end namedTitle()

	/**
	 * Append the `submit` touchpoint of a stored lead, once per nonce.
	 *
	 * @param string               $leadId The stored lead's id.
	 * @param array<string, mixed> $lead   The stored lead.
	 *
	 * @return bool True when a touchpoint was written.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	#[Override]
	public function recordTouchpoint(string $leadId, array $lead): bool {
		$nonce = trim((string)($lead['nonce'] ?? ''));
		if ($leadId === '' || $nonce === '' || $this->touchpoints->existsForNonce(nonce: $nonce) === true) {
			return false;
		}

		$utm = $this->utmBlock(utm: ($lead['lastTouch'] ?? []));
		$saved = $this->touchpoints->append(
			touchpoint: [
				'campaignId' => trim((string)($lead['campaignId'] ?? '')),
				'contactId' => trim((string)($lead['contact'] ?? '')),
				'leadId' => $leadId,
				'kind' => 'submit',
				'channel' => $this->touchpoints->channelForMedium(medium: $utm['medium']),
				'utm' => $utm,
				'sourceRef' => trim((string)($lead['pageId'] ?? '')),
				'occurredAt' => trim((string)($lead['submittedAt'] ?? '')),
				'nonce' => $nonce,
			]
		);

		return ($saved !== null);
	}//end recordTouchpoint()

	/**
	 * Whether this submission was recorded before.
	 *
	 * @param array<string, mixed> $lead The lead.
	 *
	 * @return bool True when its nonce already has a touchpoint.
	 */
	private function alreadyRecorded(array $lead): bool {
		$nonce = trim((string)($lead['nonce'] ?? ''));

		return ($nonce !== '' && $this->touchpoints->existsForNonce(nonce: $nonce) === true);
	}//end alreadyRecorded()

	/**
	 * Find the contact with this email address, or create one.
	 *
	 * The address is matched lowercased and then as submitted, because
	 * OpenRegister's filter has no case-insensitive equality and a contact
	 * stored with capitals would otherwise be duplicated. A contact stored
	 * in a third casing is still missed; that is the price of a bounded
	 * query, and a duplicate contact is a smaller harm than a scan of every
	 * contact on the instance.
	 *
	 * The submitter carries `email` (the submitted address, lowercased),
	 * `submitted` (the address as submitted), `name` (may be empty) and
	 * `source` (the lead's origin, recorded on a new contact) and `phone` (kept on a new contact, may be empty).
	 *
	 * @param array{email: string, submitted: string, name: string, source: string, phone: string} $submitter The submitter.
	 *
	 * @return string The contact id, or an empty string when the write failed.
	 */
	private function matchOrCreateContact(array $submitter): string {
		$email = $submitter['email'];
		$name = $submitter['name'];
		if ($name === '') {
			$name = $email;
		}

		$newContact = [
			'name' => $name,
			'email' => $email,
			'source' => $submitter['source'],
			'marketingConsent' => false,
		];
		if ($submitter['phone'] !== '') {
			$newContact['phone'] = $submitter['phone'];
		}

		return $this->parties()->contactId(candidates: array_unique([$email, $submitter['submitted']]), newContact: $newContact);
	}//end matchOrCreateContact()

	/**
	 * Find the client with this organisation name, or create one.
	 *
	 * Only called when the visitor named an organisation. Inventing a client
	 * from a personal address would put a record in the account list that
	 * nobody asked for.
	 *
	 * @param string $organisation The organisation the visitor named.
	 *
	 * @return string The client id, or an empty string when the write failed.
	 */
	private function matchOrCreateClient(string $organisation): string {
		return $this->parties()->clientId(organisation: $organisation, notes: 'Created from a form submission.');
	}//end matchOrCreateClient()

	/**
	 * A touch block as the five keys the schemas declare.
	 *
	 * @param mixed $utm Whatever the lead holds.
	 *
	 * @return array{campaign: string, source: string, medium: string, term: string, content: string} The block, absent keys empty.
	 */
	private function utmBlock(mixed $utm): array {
		if (is_array($utm) === false) {
			$utm = [];
		}

		return $this->parties()->utmBlock(utm: $utm);
	}//end utmBlock()

	/**
	 * The submitter's contact and client records.
	 *
	 * @return SubmitterParties
	 */
	private function parties(): SubmitterParties {
		return new SubmitterParties(store: $this->store, identity: $this->identity);
	}//end parties()
}//end class
