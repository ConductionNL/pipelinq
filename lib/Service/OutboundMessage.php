<?php

/**
 * Pipelinq OutboundMessage: one sent SMS or WhatsApp message, as the contact moment audit records it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/omnichannel-registratie/spec.md#requirement-outbound-messages-registered-as-contactmomenten
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The values ContactmomentService::recordOutboundMessage writes onto the contact moment ticket.
 *
 * @spec openspec/specs/omnichannel-registratie/spec.md#requirement-outbound-messages-registered-as-contactmomenten
 */
final class OutboundMessage {
	/**
	 * Constructor.
	 *
	 * @param string               $channel         `sms` or `chat` (WhatsApp).
	 * @param string               $subject         Human-readable subject line, stored as the ticket title.
	 * @param string               $summary         Message body or summary, stored as the ticket description.
	 * @param array<string, mixed> $channelMetadata Metadata envelope (platform, direction, messageId, conversationId, contactId).
	 * @param string               $clientId        Linked client UUID, or empty.
	 * @param string               $agent           Acting agent id (`system:sla-engine` for SLA escalations), or empty.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $channel,
		public readonly string $subject,
		public readonly string $summary,
		public readonly array $channelMetadata,
		public readonly string $clientId = '',
		public readonly string $agent = '',
	) {
	}//end __construct()
}//end class
