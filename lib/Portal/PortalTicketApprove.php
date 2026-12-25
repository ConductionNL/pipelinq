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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The organisation's "Akkoord geven" on one of its own requests that waits
 * for it (board commonground/PtTickets). pipelinq checks the request is the
 * caller's and waits for the customer, files the approval in the ticket's
 * conversation and hands the ticket back to its handler; the client writes
 * no field of the ticket itself.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
final class PortalTicketApprove {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'approveRequest';

	/**
	 * The status a client may approve from.
	 *
	 * @var list<string>
	 */
	public const WAITING = ['awaiting_customer'];

	/**
	 * The approval as it reads in the conversation.
	 *
	 * @var string
	 */
	public const WORDS = 'Akkoord gegeven.';

	/**
	 * The action declaration.
	 *
	 * @var array<string, mixed>
	 */
	public const ACTION = [
		'id'             => self::ID,
		'label'          => 'Akkoord geven',
		'endpoint'       => '/index.php/apps/pipelinq/api/portal/requests/approve',
		'method'         => 'POST',
		'attachTo'       => ['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => 'clientRequests'],
		'rowField'       => 'request',
		// Only a request that waits for the client; portaliq refuses it elsewhere, and so does pipelinq.
		'rowWhen'        => ['field' => 'status', 'in' => self::WAITING],
		'scopeClaim'     => 'clientId',
		'fields'         => ['request'],
		'requiredFields' => ['request'],
		'fieldConfigs'   => ['request' => ['visible' => false, 'required' => true]],
		'submitLabel'    => 'Akkoord geven',
		'successMessage' => 'Je akkoord staat in het ticket. We gaan verder.',
	];
}//end class
