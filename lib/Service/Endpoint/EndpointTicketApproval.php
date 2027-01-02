<?php

/**
 * The client portal's approval of an organisation's own request that waits for it.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Endpoint;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalTicketApprove;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Approves one of the organisation's own requests that waits for it: the
 * approval lands in the ticket's conversation as the client's own portal
 * message, and the ticket resumes (awaiting_customer to in_progress), back
 * with its handler.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
final class EndpointTicketApproval {

	/**
	 * The schema key of a ticket.
	 *
	 * @var string
	 */
	private const TICKET = 'ticket';

	private const CONTACT = 'contact';

	/**
	 * The longest title a ticket keeps.
	 *
	 * @var integer
	 */
	private const MAX_TITLE = 255;

	/**
	 * The signed-in portal account's subject reference, '' when unknown.
	 *
	 * @var string
	 */
	private string $subjectRef = '';

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $tickets The main register.
	 * @param TransitionEngine   $engine  OpenRegister's lifecycle engine.
	 * @param ITimeFactory       $time    The clock.
	 */
	public function __construct(
		private readonly MainRegisterReader $tickets,
		private readonly TransitionEngine $engine,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * This approval for the signed-in portal account: its subject reference
	 * names who agreed when a contact person of the client carries it.
	 *
	 * @param string $subjectRef The verified portal subject reference, or '' when the assertion carries none.
	 *
	 * @return self A copy for that account.
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	public function withSubject(string $subjectRef): self {
		$copy             = clone $this;
		$copy->subjectRef = $subjectRef;

		return $copy;
	}//end withSubject()

	/**
	 * Approve the request when it is the caller's organisation's and waits for it.
	 *
	 * @param string $clientId  The caller's client id (portal claim).
	 * @param string $requestId The request.
	 *
	 * @return array{status: string, id?: string, approvedAt?: string} approved, not_found or not_open.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function approve(string $clientId, string $requestId): array {
		$ticket = $this->ownRequest(clientId: $clientId, requestId: $requestId);
		if ($ticket === null) {
			return ['status' => 'not_found'];
		}

		if (in_array((string)($ticket['status'] ?? ''), PortalTicketApprove::WAITING, true) === false) {
			return ['status' => 'not_open'];
		}

		$approvedAt = $this->recordApproval(ticket: $ticket, requestId: $requestId);
		$this->engine->transitionAsSystem(objectId: $requestId, action: 'resume', app: 'pipelinq');

		return ['status' => 'approved', 'id' => $requestId, 'approvedAt' => $approvedAt];
	}//end approve()

	/**
	 * Store the client's approval as an inbound portal message under the request.
	 *
	 * @param array<string, mixed> $ticket    The request.
	 * @param string               $requestId Its id.
	 *
	 * @return string The moment of approval (ISO 8601)
	 */
	private function recordApproval(array $ticket, string $requestId): string {
		$approvedAt = $this->time->getDateTime()->format(DATE_ATOM);
		$this->tickets->save(
			schemaKey: self::TICKET,
			data: ['parentTicket' => $requestId] + $this->approvalMessage(ticket: $ticket, approvedAt: $approvedAt),
			id: null,
			organisation: $this->organisationOf(ticket: $ticket)
		);

		return $approvedAt;
	}//end recordApproval()

	/**
	 * The organisation's own request with this id, or null when it is not theirs.
	 *
	 * @param string $clientId  The asserted organisation (client id).
	 * @param string $requestId The request's id.
	 *
	 * @return array<string, mixed>|null The request ticket
	 */
	private function ownRequest(string $clientId, string $requestId): ?array {
		if ($clientId === '' || $requestId === '') {
			return null;
		}

		$ticket = $this->tickets->find(schemaKey: self::TICKET, id: $requestId);
		if ($ticket === null || $this->isClientsRequest(ticket: $ticket, clientId: $clientId) === false) {
			return null;
		}

		return $ticket;
	}//end ownRequest()

	/**
	 * Whether the ticket is a request of this organisation.
	 *
	 * @param array<string, mixed> $ticket   The ticket.
	 * @param string               $clientId The asserted organisation (client id).
	 *
	 * @return bool
	 */
	private function isClientsRequest(array $ticket, string $clientId): bool {
		return (string)($ticket['ticketType'] ?? '') === 'request' && (string)($ticket['client'] ?? '') === $clientId;
	}//end isClientsRequest()

	/**
	 * The approval as an inbound portal message in the ticket's conversation.
	 *
	 * @param array<string, mixed> $ticket     The request.
	 * @param string               $approvedAt The moment.
	 *
	 * @return array<string, mixed> The message, with `reporterName` when the request names its reporter.
	 */
	private function approvalMessage(array $ticket, string $approvedAt): array {
		return [
			'ticketType'   => 'interaction',
			'channel'      => 'portal',
			'direction'    => 'inbound',
			'status'       => 'new',
			'client'       => (string)$ticket['client'],
			'title'        => mb_substr('Akkoord: '.(string)($ticket['title'] ?? ''), 0, self::MAX_TITLE),
			'description'  => PortalTicketApprove::WORDS,
			'occurredAt'   => $approvedAt,
			'portalSender' => EndpointMessageReply::OWN_SENDER,
			// The client gave it, so it is never new to them.
			'portalReadAt' => $approvedAt,
		] + $this->agreedByField(ticket: $ticket);
	}//end approvalMessage()

	/**
	 * `['reporterName' => …]` naming who agreed, or [] when nobody is known.
	 *
	 * @param array<string, mixed> $ticket The request.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-no-name-is-known
	 */
	private function agreedByField(array $ticket): array {
		$name = $this->agreedBy(ticket: $ticket);
		if ($name === '') {
			return [];
		}

		return ['reporterName' => mb_substr($name, 0, self::MAX_TITLE)];
	}//end agreedByField()

	/**
	 * Who agreed: the client's contact person linked to the portal subject,
	 * else the request's reporter, else nobody ('').
	 *
	 * @param array<string, mixed> $ticket The request.
	 *
	 * @return string The name, or '' when none is known.
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	private function agreedBy(array $ticket): string {
		$name = $this->linkedContactName(clientId: (string)$ticket['client']);
		if ($name !== '') {
			return $name;
		}

		return trim((string)($ticket['reporterName'] ?? ''));
	}//end agreedBy()

	/**
	 * The name of the client's contact person whose portal subject reference
	 * is the caller's, or '' when no contact of that client carries it.
	 *
	 * @param string $clientId The client the request belongs to.
	 *
	 * @return string The contact's name, or ''.
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	private function linkedContactName(string $clientId): string {
		if ($this->subjectRef === '' || $clientId === '') {
			return '';
		}

		$contacts = $this->tickets->findAll(schemaKey: self::CONTACT, filters: ['portalSubject' => $this->subjectRef]);
		foreach ($contacts as $contact) {
			$name = $this->ownContactName(contact: $contact, clientId: $clientId);
			if ($name !== '') {
				return $name;
			}
		}

		return '';
	}//end linkedContactName()

	/**
	 * The contact's name when it belongs to this client and carries the caller's
	 * subject reference, else ''. The lookup filter only narrows; this check
	 * keeps a contact of another client from naming the agreement.
	 *
	 * @param array<string, mixed> $contact  The contact.
	 * @param string               $clientId The client the request belongs to.
	 *
	 * @return string
	 */
	private function ownContactName(array $contact, string $clientId): string {
		if ((string)($contact['client'] ?? '') !== $clientId || (string)($contact['portalSubject'] ?? '') !== $this->subjectRef) {
			return '';
		}

		return trim((string)($contact['name'] ?? ''));
	}//end ownContactName()

	/**
	 * The organisation the request belongs to, so the approval lands there too; null without one.
	 *
	 * @param array<string, mixed> $ticket The request.
	 *
	 * @return string|null The organisation.
	 */
	private function organisationOf(array $ticket): ?string {
		$organisation = $ticket['@self']['organisation'] ?? null;
		if (is_string($organisation) === false || $organisation === '') {
			return null;
		}

		return $organisation;
	}//end organisationOf()
}//end class
