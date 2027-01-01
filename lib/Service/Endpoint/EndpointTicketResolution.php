<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Pipelinq
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Endpoint;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalTicketResolve;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;

/**
 * Resolves one of the organisation's own requests through the ticket lifecycle.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
final class EndpointTicketResolution {

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $tickets The main register.
	 * @param TransitionEngine   $engine  OpenRegister's lifecycle engine.
	 */
	public function __construct(
		private readonly MainRegisterReader $tickets,
		private readonly TransitionEngine $engine,
	) {
	}//end __construct()

	/**
	 * Resolve the request when it is the caller's organisation's and open.
	 *
	 * A request waiting for the customer first resumes (awaiting_customer to
	 * in_progress), because the lifecycle resolves only from in_progress.
	 *
	 * @param string $clientId  The caller's client id (portal claim).
	 * @param string $requestId The request.
	 *
	 * @return array{status: string, id?: string} resolved, not_found or not_open.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	public function resolve(string $clientId, string $requestId): array {
		$ticket = $this->ownRequest(clientId: $clientId, requestId: $requestId);
		if ($ticket === null) {
			return ['status' => 'not_found'];
		}

		$status = (string)($ticket['status'] ?? '');
		if (in_array($status, PortalTicketResolve::OPEN, true) === false) {
			return ['status' => 'not_open'];
		}

		if ($status === 'awaiting_customer') {
			$this->engine->transitionAsSystem(objectId: $requestId, action: 'resume', app: 'pipelinq');
		}

		$this->engine->transitionAsSystem(objectId: $requestId, action: 'resolve', app: 'pipelinq');

		return ['status' => 'resolved', 'id' => $requestId];
	}//end resolve()

	/**
	 * The client's own request ticket.
	 *
	 * @param string $clientId  The caller's client id (portal claim).
	 * @param string $requestId The request's id.
	 *
	 * @return array<string, mixed>|null The ticket, or null when an id is empty or it is not this client's request.
	 */
	private function ownRequest(string $clientId, string $requestId): ?array {
		if ($clientId === '' || $requestId === '') {
			return null;
		}

		$ticket = $this->tickets->find(schemaKey: 'ticket', id: $requestId);
		if ($ticket === null || $this->isClientsRequest(ticket: $ticket, clientId: $clientId) === false) {
			return null;
		}

		return $ticket;
	}//end ownRequest()

	/**
	 * Whether a ticket is a request of this client.
	 *
	 * @param array<string, mixed> $ticket   The ticket.
	 * @param string               $clientId The caller's client id (portal claim).
	 *
	 * @return bool True for the client's own request.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	private function isClientsRequest(array $ticket, string $clientId): bool {
		return (string)($ticket['ticketType'] ?? '') === 'request' && (string)($ticket['client'] ?? '') === $clientId;
	}//end isClientsRequest()
}//end class
