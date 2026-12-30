<?php

/**
 * Tests for the portal login, web form and SMS/WhatsApp carriers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude value carriers, no spec surface of their own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Carriers;

use OCA\Pipelinq\Service\Portal\PortalClient;
use OCA\Pipelinq\Service\Portal\PortalLoginRun;
use OCA\Pipelinq\Service\Provider\SmsInbound;
use OCA\Pipelinq\Service\Provider\SmsMessage;
use OCA\Pipelinq\Service\Provider\SmsSendFailure;
use OCA\Pipelinq\Service\Provider\WhatsAppInbound;
use OCA\Pipelinq\Service\WebForm\WriteCheck;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude value carriers, no spec surface of their own.
 */
class InboundCarriersTest extends TestCase {

	/**
	 * A login run starts with no account and keeps its tenant and client.
	 *
	 * @return void
	 */
	public function testPortalLoginRunStartsEmptyAndKeepsItsClient(): void {
		$client = new PortalClient(ipHash: 'ip', userAgentHash: 'ua');
		$run    = new PortalLoginRun(tenantId: 't-1', client: $client);

		$this->assertSame(expected: 't-1', actual: $run->tenantId);
		$this->assertSame(expected: $client, actual: $run->client);
		$this->assertSame(expected: [], actual: $run->account);
		$this->assertSame(expected: '', actual: $run->accountId);

		$run->account   = ['name' => 'Acme'];
		$run->accountId = 'a-7';
		$this->assertSame(expected: 'a-7', actual: $run->accountId);
		$this->assertSame(expected: ['name' => 'Acme'], actual: $run->account);
	}//end testPortalLoginRunStartsEmptyAndKeepsItsClient()

	/**
	 * A write check keeps its questions, including null, and the named flag.
	 *
	 * @return void
	 */
	public function testWriteCheckKeepsQuestionsAndNamedFlag(): void {
		$check = new WriteCheck(questions: [['id' => 'q1']], named: true);
		$this->assertSame(expected: [['id' => 'q1']], actual: $check->questions);
		$this->assertTrue(condition: $check->named);

		$none = new WriteCheck(questions: null, named: false);
		$this->assertNull(actual: $none->questions);
		$this->assertFalse(condition: $none->named);
	}//end testWriteCheckKeepsQuestionsAndNamedFlag()

	/**
	 * An inbound SMS keeps its provider, contact, sender and body.
	 *
	 * @return void
	 */
	public function testSmsInboundKeepsItsFields(): void {
		$sms = new SmsInbound(providerId: 'p-1', contactId: 'c-1', from: '+31611111111', body: 'STOP');

		$this->assertSame(expected: 'p-1', actual: $sms->providerId);
		$this->assertSame(expected: 'c-1', actual: $sms->contactId);
		$this->assertSame(expected: '+31611111111', actual: $sms->from);
		$this->assertSame(expected: 'STOP', actual: $sms->body);
	}//end testSmsInboundKeepsItsFields()

	/**
	 * An inbound WhatsApp message keeps its fields and the provider row it came on.
	 *
	 * @return void
	 */
	public function testWhatsAppInboundKeepsItsFields(): void {
		$msg = new WhatsAppInbound(contactId: 'c-2', from: '+31622222222', body: 'Hallo', providerRow: ['id' => 'row-1']);

		$this->assertSame(expected: 'c-2', actual: $msg->contactId);
		$this->assertSame(expected: '+31622222222', actual: $msg->from);
		$this->assertSame(expected: 'Hallo', actual: $msg->body);
		$this->assertSame(expected: ['id' => 'row-1'], actual: $msg->providerRow);
	}//end testWhatsAppInboundKeepsItsFields()

	/**
	 * A send failure keeps the message that failed, its provider and the error.
	 *
	 * @return void
	 */
	public function testSmsSendFailureKeepsMessageProviderAndError(): void {
		$message = new SmsMessage(contactId: 'c-3', toNumber: '+31633333333', body: 'Hi', context: ['campaign' => 'x']);
		$failure = new SmsSendFailure(message: $message, providerId: 'p-2', error: 'carrier rejected');

		$this->assertSame(expected: $message, actual: $failure->message);
		$this->assertSame(expected: 'p-2', actual: $failure->providerId);
		$this->assertSame(expected: 'carrier rejected', actual: $failure->error);
		$this->assertSame(expected: ['campaign' => 'x'], actual: $failure->message->context);
	}//end testSmsSendFailureKeepsMessageProviderAndError()
}//end class
