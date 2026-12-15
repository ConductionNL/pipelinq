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
 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The organisation's "Zet op opgelost" on one of its own open requests
 * (board conduction/PtTicket). pipelinq checks the request is the caller's
 * and open, then moves it along the ticket lifecycle; the client writes no
 * field of the ticket itself.
 *
 * @spec openspec/changes/client-request-resolve/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
 */
final class PortalTicketResolve {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'resolveRequest';

	/**
	 * The statuses a client may resolve from.
	 *
	 * @var list<string>
	 */
	public const OPEN = ['in_progress', 'awaiting_customer'];

	/**
	 * The action declaration.
	 *
	 * @var array<string, mixed>
	 */
	public const ACTION = [
		'id'             => self::ID,
		'label'          => 'Zet op opgelost',
		'endpoint'       => '/index.php/apps/pipelinq/api/portal/requests/resolve',
		'method'         => 'POST',
		'attachTo'       => ['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => 'clientRequests'],
		'rowField'       => 'request',
		// Only a request that is being handled; portaliq refuses it elsewhere, and so does pipelinq.
		'rowWhen'        => ['field' => 'status', 'in' => self::OPEN],
		'scopeClaim'     => 'clientId',
		'fields'         => ['request'],
		'requiredFields' => ['request'],
		'fieldConfigs'   => ['request' => ['visible' => false, 'required' => true]],
		'submitLabel'    => 'Zet op opgelost',
		'successMessage' => 'Je ticket staat op opgelost. Komt het terug? Reageer dan op het ticket.',
	];
}//end class
