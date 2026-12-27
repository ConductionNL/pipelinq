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

namespace OCA\Pipelinq\Service\Portal;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalTicketApprove;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Approves one of the organisation's own requests that waits for it: the
 * approval lands in the ticket's conversation as the client's own portal
 * message, and the ticket resumes (awaiting_customer to in_progress), back
 * with its handler.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
final class PortalTicketApproval {

	/**
	 * The schema key of a ticket.
	 *
	 * @var string
	 */
	private const TICKET = 'ticket';

	/**
	 * The longest title a ticket keeps.
	 *
	 * @var integer
	 */
	private const MAX_TITLE = 255;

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
		$message = [
			'ticketType'   => 'interaction',
			'channel'      => 'portal',
			'direction'    => 'inbound',
			'status'       => 'new',
			'client'       => (string)$ticket['client'],
			'title'        => mb_substr('Akkoord: '.(string)($ticket['title'] ?? ''), 0, self::MAX_TITLE),
			'description'  => PortalTicketApprove::WORDS,
			'occurredAt'   => $approvedAt,
			'portalSender' => PortalMessageReply::OWN_SENDER,
			// The client gave it, so it is never new to them.
			'portalReadAt' => $approvedAt,
		];

		// The person who agreed is named by the request's reporter; with none known the approval stays nameless.
		$name = trim((string)($ticket['reporterName'] ?? ''));
		if ($name !== '') {
			$message['reporterName'] = mb_substr($name, 0, self::MAX_TITLE);
		}

		return $message;
	}//end approvalMessage()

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
