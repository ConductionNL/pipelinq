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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * Board zuidwaard/PtMessages: the messages staff wrote to a client in the
 * customer portal, and the client's own, read in the portal's inbox. A
 * message is a portal interaction (`ticketType` interaction, `channel`
 * portal) on the client's record; the portal reads only those, scoped by the
 * client the portal account names (`clientId`, the claim portaliq's client link
 * writes and every pipelinq portal collection scopes on). Who wrote it, what it is
 * about (with a link to that page) and the filter chip it falls under come
 * from the interaction's own portal fields; `portalReadAt` marks it read, so
 * an empty one counts as new in the portal's badge.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-conversation-reads-as-one-thread-in-the-customer-portal-req-cmp-004
 */
final class PortalMessages {

	/**
	 * The collection id.
	 *
	 * @var string
	 */
	public const COLLECTION = 'myMessages';

	/**
	 * The claim the client is read from: pipelinq's one client claim, the
	 * one portaliq's client link writes (`claims.pipelinq.clientId`).
	 *
	 * @var string
	 */
	public const CLIENT_CLAIM = 'clientId';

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
		'portalArchived',
		'parentTicket',
	];

	/**
	 * The inbox's named fields: sender, record, tab, the message that opened
	 * the conversation (so the portal lists it once and shows its earlier
	 * messages under the opened one), and who wrote it (inbound for the
	 * client, outbound for the team, so the portal draws the client's own
	 * posts apart; board conduction/PtMessages).
	 *
	 * @var array<string, string>
	 */
	private const NAMED_FIELDS = [
		'senderRoleField' => 'portalSender',
		'aboutField'      => 'portalAbout',
		'aboutLinkField'  => 'portalAboutLink',
		'tabField'        => 'portalTab',
		'threadField'     => 'parentTicket',
		'directionField'  => 'direction',
	];

	/**
	 * The client's messages, as a portal inbox collection.
	 *
	 * @return array<string, mixed> The collection declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-conversation-reads-as-one-thread-in-the-customer-portal-req-cmp-004
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-archives-a-message-in-the-customer-portal-req-cmp-008
	 */
	public static function collection(): array {
		return [
			'id'               => self::COLLECTION,
			'kind'             => 'inbox',
			'register'         => 'pipelinq',
			'schema'           => 'ticket',
			'scopeField'       => 'client',
			'scopeClaim'       => self::CLIENT_CLAIM,
			// Only the portal's own messages: never a phone call, a visit or an
			// e-mail note, which are internal contact moments.
			'filter'           => ['ticketType' => 'interaction', 'channel' => 'portal'],
			'label'            => 'Berichten',
			'fields'           => self::FIELDS,
			'messageFields'    => self::MESSAGE_FIELDS,
		] + self::NAMED_FIELDS + ['defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc']];
	}//end collection()

	/**
	 * The inbox's message fields mapped to the ticket's own.
	 *
	 * The client archives a message (board conduction/PtMessages).
	 */
	public const MESSAGE_FIELDS = [
		'subject'    => 'title',
		'body'       => 'description',
		'receivedAt' => 'occurredAt',
		'readAt'     => 'portalReadAt',
		'archived'   => 'portalArchived',
	];

	/**
	 * The reply action id.
	 *
	 * @var string
	 */
	public const REPLY_ACTION = 'replyToMessage';

	/**
	 * The most files one reply carries.
	 *
	 * @var int
	 */
	public const REPLY_MAX_FILES = 5;

	/**
	 * The client's reply to one of their messages, with files: an endpoint
	 * row action on the inbox. Portaliq proves the message is the client's
	 * through this collection's scope, stamps its id into `message` and
	 * forwards the files multipart under `files`; the receiver checks the
	 * client again.
	 *
	 * @return array<string, mixed> The action declaration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public static function replyAction(): array {
		return [
			'id'             => self::REPLY_ACTION,
			'label'          => 'Reageren',
			'endpoint'       => '/index.php/apps/pipelinq/api/portal/messages/reply',
			'method'         => 'POST',
			'attachTo'       => ['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => self::COLLECTION],
			'rowField'       => 'message',
			'scopeClaim'     => self::CLIENT_CLAIM,
			'fields'         => ['message', 'text'],
			'requiredFields' => ['text'],
			'fieldConfigs'   => [
				'message' => ['visible' => false, 'required' => true],
				'text'    => ['label' => 'Je reactie', 'required' => true, 'size' => 'full'],
			],
			'files'          => self::FILES,
			'submitLabel'    => 'Reactie versturen',
			'successMessage' => 'Je reactie is verstuurd.',
		];
	}//end replyAction()

	/**
	 * The files a reply or a new message carries, sent multipart under `files`.
	 *
	 * @var array<string, mixed>
	 */
	private const FILES = [
		'field' => 'files',
		'max'   => self::REPLY_MAX_FILES,
		'label' => 'Foto of bestand toevoegen',
	];

	/**
	 * How the new-message form shows its two fields.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SEND_FIELD_CONFIGS = [
		'subject' => ['label' => 'Onderwerp', 'required' => true, 'size' => 'large'],
		'text'    => ['label' => 'Je bericht', 'required' => true, 'size' => 'full'],
	];

	/**
	 * The new-message action id.
	 *
	 * @var string
	 */
	public const SEND_ACTION = 'sendMessage';

	/**
	 * The client's new message, with files: an endpoint action on the
	 * messages page (board conduction/PtMessages "Nieuw bericht"). Portaliq
	 * signs the client's reference into the assertion and forwards the files
	 * multipart under `files`; the receiver checks the client again and
	 * writes the message in the client's own organisation.
	 *
	 * @return array<string, mixed> The action declaration.
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	public static function sendAction(): array {
		return [
			'id'             => self::SEND_ACTION,
			'label'          => 'Nieuw bericht',
			'endpoint'       => '/index.php/apps/pipelinq/api/portal/messages',
			'method'         => 'POST',
			'scopeClaim'     => self::CLIENT_CLAIM,
			'fields'         => ['subject', 'text'],
			'requiredFields' => ['subject', 'text'],
			'fieldConfigs'   => self::SEND_FIELD_CONFIGS,
			'files'          => self::FILES,
			'submitLabel'    => 'Bericht versturen',
			'successMessage' => 'Je bericht is verstuurd.',
		];
	}//end sendAction()
}//end class
