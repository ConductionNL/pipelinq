<?php

/**
 * Unit tests for OutboundMessage.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\OutboundMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An outbound message keeps the values it was given, and an unknown client and agent are empty.
 */
#[CoversClass(OutboundMessage::class)]
final class OutboundMessageTest extends TestCase {
	/**
	 * Every value comes back as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheValuesItWasGiven(): void {
		$message = new OutboundMessage(
			channel: 'chat',
			subject: 'Outbound WhatsApp',
			summary: 'Hello',
			channelMetadata: ['platform' => 'whatsapp', 'messageId' => 'm-1'],
			clientId: 'cl-1',
			agent: 'ann',
		);

		$this->assertSame(
			['chat', 'Outbound WhatsApp', 'Hello', ['platform' => 'whatsapp', 'messageId' => 'm-1'], 'cl-1', 'ann'],
			[$message->channel, $message->subject, $message->summary, $message->channelMetadata, $message->clientId, $message->agent]
		);
	}//end testItKeepsTheValuesItWasGiven()

	/**
	 * Without a client or an agent both are empty, so the ticket gets neither field.
	 *
	 * @return void
	 */
	public function testClientAndAgentDefaultToEmpty(): void {
		$message = new OutboundMessage(channel: 'sms', subject: 'Outbound SMS', summary: 'Body', channelMetadata: []);

		$this->assertSame(['', ''], [$message->clientId, $message->agent]);
	}//end testClientAndAgentDefaultToEmpty()
}//end class
