<?php

/**
 * Unit tests for the small request and run carriers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\AccountPublishRun;
use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use OCA\Pipelinq\Service\LogiusPost;
use OCA\Pipelinq\Service\Provider\InboundWebhookDelivery;
use OCA\Pipelinq\Service\PublishingAccount;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the value carriers AccountPublishRun, ConsentWithdrawal, LogiusPost and InboundWebhookDelivery.
 */
class RequestCarriersTest extends TestCase {

	/**
	 * A publish run starts without a publication and keeps its post and account; the publication can be filled in.
	 *
	 * @return void
	 */
	public function testAPublishRunStartsEmptyAndTakesAPublication(): void {
		$account = new PublishingAccount(id: 'acc-1', row: ['network' => 'linkedin']);
		$run     = new AccountPublishRun(post: ['text' => 'Hello'], account: $account);

		$this->assertSame(expected: [], actual: $run->publication);
		$this->assertSame(expected: ['text' => 'Hello'], actual: $run->post);
		$this->assertSame(expected: $account, actual: $run->account);

		$run->publication = ['id' => 'p-1'];
		$this->assertSame(expected: ['id' => 'p-1'], actual: $run->publication);
	}//end testAPublishRunStartsEmptyAndTakesAPublication()

	/**
	 * The post and the account of a run cannot be replaced once it exists.
	 *
	 * @return void
	 */
	public function testAPublishRunKeepsItsAccount(): void {
		$run = new AccountPublishRun(post: [], account: new PublishingAccount(id: 'acc-1', row: null));

		$this->expectException(exception: Error::class);
		$run->account = new PublishingAccount(id: 'acc-2', row: null);
	}//end testAPublishRunKeepsItsAccount()

	/**
	 * A withdrawal keeps its record key, reason, source blast and time, and the key still answers for its record.
	 *
	 * @return void
	 */
	public function testAWithdrawalKeepsItsKeyReasonSourceAndTime(): void {
		$key        = new ConsentRecordKey(contactId: 'c-1', channel: 'email', listId: null);
		$withdrawal = new ConsentWithdrawal(key: $key, reason: 'unsubscribe link', sourceBlastId: 'blast-9', withdrawnAt: '2026-12-27T10:00:00+00:00');

		$this->assertSame(expected: $key, actual: $withdrawal->key);
		$this->assertSame(expected: 'unsubscribe link', actual: $withdrawal->reason);
		$this->assertSame(expected: 'blast-9', actual: $withdrawal->sourceBlastId);
		$this->assertSame(expected: '2026-12-27T10:00:00+00:00', actual: $withdrawal->withdrawnAt);
		$this->assertSame(expected: 'c-1', actual: $withdrawal->key->filters(register: 'pipelinq', schema: 'consent')['contactId']);
	}//end testAWithdrawalKeepsItsKeyReasonSourceAndTime()

	/**
	 * A withdrawal without a source blast keeps the absence as null, not an empty string.
	 *
	 * @return void
	 */
	public function testAWithdrawalWithoutABlastHasNullAsSource(): void {
		$key        = new ConsentRecordKey(contactId: 'c-1', channel: 'sms', listId: 'l-1');
		$withdrawal = new ConsentWithdrawal(key: $key, reason: 'asked by phone', sourceBlastId: null, withdrawnAt: '2026-12-27T10:00:00+00:00');

		$this->assertNull(actual: $withdrawal->sourceBlastId);
	}//end testAWithdrawalWithoutABlastHasNullAsSource()

	/**
	 * A Logius post keeps its endpoint and body, and cannot be changed afterwards.
	 *
	 * @return void
	 */
	public function testALogiusPostKeepsItsEndpointAndBody(): void {
		$post = new LogiusPost(endpoint: 'https://logius.example/berichten', body: ['bericht' => 'x']);

		$this->assertSame(expected: 'https://logius.example/berichten', actual: $post->endpoint);
		$this->assertSame(expected: ['bericht' => 'x'], actual: $post->body);

		$this->expectException(exception: Error::class);
		$post->endpoint = 'https://elsewhere.example';
	}//end testALogiusPostKeepsItsEndpointAndBody()

	/**
	 * An inbound webhook delivery keeps the raw body byte for byte, which the signature check needs.
	 *
	 * @return void
	 */
	public function testAWebhookDeliveryKeepsTheRawBodyExactly(): void {
		$raw      = "{\"a\": 1,\n \"b\":  2}";
		$delivery = new InboundWebhookDelivery(rawBody: $raw, signature: 'sha256=abc', providerId: 'mollie');

		$this->assertSame(expected: $raw, actual: $delivery->rawBody);
		$this->assertSame(expected: 'sha256=abc', actual: $delivery->signature);
		$this->assertSame(expected: 'mollie', actual: $delivery->providerId);
	}//end testAWebhookDeliveryKeepsTheRawBodyExactly()
}//end class
