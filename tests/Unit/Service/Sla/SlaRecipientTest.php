<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaRecipient;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the marker an escalation step records for a customer it notified.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */
class SlaRecipientTest extends TestCase {

	/**
	 * A sent message is marked with the contact, or `customer` when there is no contact id.
	 *
	 * @return void
	 */
	public function testASentMessageIsMarkedWithTheContact(): void {
		$known   = new SlaRecipient(contact: ['name' => 'Anna'], contactId: 'contact-1', context: []);
		$unknown = new SlaRecipient(contact: [], contactId: '', context: []);

		$this->assertSame(expected: ['contact-1'], actual: $known->marker(channel: 'email', outcome: ['status' => 'sent']));
		$this->assertSame(expected: ['customer'], actual: $unknown->marker(channel: 'email', outcome: ['status' => 'sent']));
	}//end testASentMessageIsMarkedWithTheContact()

	/**
	 * Missing consent, an expired session window and any other failure are marked per channel.
	 *
	 * @return void
	 */
	public function testAFailureIsMarkedWithItsReasonAndChannel(): void {
		$recipient = new SlaRecipient(contact: [], contactId: 'contact-1', context: ['ticket' => 't-1']);

		$this->assertSame(expected: ['consent-missing:sms'], actual: $recipient->marker(channel: 'sms', outcome: ['status' => 'consentMissing']));
		$this->assertSame(
			expected: ['template-missing:whatsapp'],
			actual: $recipient->marker(channel: 'whatsapp', outcome: ['status' => 'sessionWindowExpired'])
		);
		$this->assertSame(expected: ['failed:email:bounced'], actual: $recipient->marker(channel: 'email', outcome: ['status' => 'bounced']));
		$this->assertSame(expected: ['failed:email:'], actual: $recipient->marker(channel: 'email', outcome: []));
		$this->assertSame(expected: ['t-1'], actual: array_values($recipient->context));
	}//end testAFailureIsMarkedWithItsReasonAndChannel()
}//end class
