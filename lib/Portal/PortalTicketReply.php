<?php

/**
 * The client's reply on one of their organisation's tickets.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Board conduction/PtTicket: the reply form on one opened ticket.
 *
 * A create action with a `recordField`: the form opens on the opened ticket
 * and presets `parentTicket` to it. Kind, channel, direction, status and title
 * are stamped server-side, and the owner stamp writes the subject's own
 * `clientId` into `client`, so a reply is always the caller's; it is read back
 * with the organisation's contactmomenten (a portal interaction is one). The
 * optional `attachmentIds` file field lets the client add one file to the reply. A
 * `parentTicket` naming another organisation's ticket only files a message in
 * the caller's own scope: the ticket's conversation is read from that
 * ticket's own client only (RequestConversation).
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */
final class PortalTicketReply {

	/**
	 * The action id.
	 *
	 * @var string
	 */
	public const ID = 'replyToRequest';

	/**
	 * The largest file a reply takes, in MB: a full log file fits (board
	 * conduction/PtTicket, REQ-CSP-002 of portaliq's client-support-contract).
	 * A new request keeps PortalRequestSteps::MAX_SIZE_MB.
	 *
	 * @var int
	 *
	 * @spec openspec/changes/ticket-reply-50mb/specs/portal-contribution/spec.md#requirement-a-ticket-reply-takes-one-file-of-up-to-50-mb
	 */
	public const MAX_SIZE_MB = 50;

	/**
	 * The action declaration.
	 *
	 * @var array<string, mixed>
	 */
	public const ACTION = [
		'id'             => self::ID,
		'type'           => 'create',
		'label'          => 'Reageren',
		'register'       => 'pipelinq',
		'schema'         => 'ticket',
		'defaults'       => [
			'ticketType' => 'interaction',
			'channel'    => 'portal',
			'direction'  => 'inbound',
			'status'     => 'new',
			'title'      => 'Reactie op ticket',
		],
		'scopeField'     => 'client',
		'scopeClaim'     => 'clientId',
		'recordField'    => 'parentTicket',
		'fields'         => ['parentTicket', 'description', 'attachmentIds'],
		'requiredFields' => ['parentTicket', 'description'],
		'fieldConfigs'   => [
			'parentTicket'  => ['visible' => false, 'required' => true],
			'description'   => ['label' => 'Je antwoord', 'required' => true, 'size' => 'full'],
			'attachmentIds' => [
				'label'     => 'Bijlage',
				'help'      => 'Een schermafbeelding of document helpt ons het snelst. Niet verplicht.',
				'type'      => 'file',
				'multiple'  => false,
				'maxSizeMb' => self::MAX_SIZE_MB,
			],
		],
		'submitLabel'    => 'Verstuur antwoord',
		'successMessage' => 'Je antwoord is verstuurd.',
	];
}//end class
