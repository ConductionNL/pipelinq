<?php

/**
 * The client's messages in the customer portal.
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
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Board zuidwaard/PtMessages: the messages staff wrote to a client in the
 * customer portal, and the client's own, read in the portal's inbox. A
 * message is a portal interaction (`ticketType` interaction, `channel`
 * portal) on the client's record; the portal reads only those, scoped by the
 * client the portal account names (`clientRef`). Who wrote it, what it is
 * about (with a link to that page) and the filter chip it falls under come
 * from the interaction's own portal fields; `portalReadAt` marks it read, so
 * an empty one counts as new in the portal's badge.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
 */
final class PortalMessages {

	/**
	 * The collection id.
	 *
	 * @var string
	 */
	public const COLLECTION = 'myMessages';

	/**
	 * The interaction fields the client reads. Assignee, notes, call internals
	 * and every other internal field stay out.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = [
		'title',
		'description',
		'occurredAt',
		'direction',
		'portalSender',
		'portalAbout',
		'portalAboutLink',
		'portalTab',
		'portalReadAt',
	];

	/**
	 * The client's messages, as a portal inbox collection.
	 *
	 * @return array<string, mixed> The collection declaration.
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
	 */
	public static function collection(): array {
		return [
			'id'               => self::COLLECTION,
			'kind'             => 'inbox',
			'register'         => 'pipelinq',
			'schema'           => 'ticket',
			'scopeField'       => 'client',
			'scopeClaim'       => 'clientRef',
			// Only the portal's own messages: never a phone call, a visit or an
			// e-mail note, which are internal contact moments.
			'filter'           => ['ticketType' => 'interaction', 'channel' => 'portal'],
			'label'            => 'Berichten',
			'fields'           => self::FIELDS,
			'messageFields'    => [
				'subject'    => 'title',
				'body'       => 'description',
				'receivedAt' => 'occurredAt',
				'readAt'     => 'portalReadAt',
			],
			'senderRoleField'  => 'portalSender',
			'aboutField'       => 'portalAbout',
			'aboutLinkField'   => 'portalAboutLink',
			'tabField'         => 'portalTab',
			'defaultSort'      => ['field' => 'occurredAt', 'direction' => 'desc'],
		];
	}//end collection()
}//end class
