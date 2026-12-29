<?php

/**
 * The client portal's answer, with files, on an organisation's own request.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The `answerRequest` endpoint action on `clientRequests` (board
 * commonground/PtTickets: the answer field under an open ticket, with
 * "Bestand toevoegen"). The create action `replyToRequest` stays for the
 * answer without files; only endpoint actions carry files in the portal.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
 */
final class PortalTicketAnswer {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'answerRequest';

	/**
	 * The statuses in which the answer is offered on a row: an open request.
	 *
	 * @var array<int, string>
	 */
	public const OPEN = ['new', 'in_progress', 'awaiting_customer'];

	/**
	 * The action, as the portal reads it.
	 *
	 * @var array<string, mixed>
	 */
	public const ACTION = [
		'id'             => self::ID,
		'label'          => 'Reageren',
		'endpoint'       => '/index.php/apps/pipelinq/api/portal/requests/reply',
		'method'         => 'POST',
		'attachTo'       => ['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => 'clientRequests'],
		'rowField'       => 'request',
		'rowWhen'        => ['field' => 'status', 'in' => self::OPEN],
		'scopeClaim'     => 'clientId',
		'fields'         => ['request', 'description'],
		'requiredFields' => ['request', 'description'],
		'fieldConfigs'   => [
			'request'     => ['visible' => false, 'required' => true],
			'description' => ['label' => 'Je antwoord', 'required' => true, 'size' => 'full'],
		],
		'files'          => [
			'field' => 'files',
			'max'   => PortalMessages::REPLY_MAX_FILES,
			'label' => 'Bestand toevoegen',
		],
		'submitLabel'    => 'Verstuur antwoord',
		'successMessage' => 'Je antwoord is verstuurd.',
	];
}//end class
