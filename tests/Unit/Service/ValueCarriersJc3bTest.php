<?php

/**
 * The carriers AccountPublishRun, LetterRun, ConsentWithdrawal and ClockSkewException hold what they are given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude test of infrastructure value objects; the behaviour is specified on their callers
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Controller\LetterRun;
use OCA\Pipelinq\Service\AccountPublishRun;
use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use OCA\Pipelinq\Service\PublishingAccount;
use OCA\Pipelinq\Service\Zgw\ClockSkewException;
use OCA\Pipelinq\Service\Zgw\ZgwException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\AccountPublishRun::class)]
#[CoversClass(\OCA\Pipelinq\Controller\LetterRun::class)]
#[CoversClass(\OCA\Pipelinq\Service\Consent\ConsentWithdrawal::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\ClockSkewException::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentRecordKey::class)]
#[UsesClass(\OCA\Pipelinq\Service\PublishingAccount::class)]
class ValueCarriersJc3bTest extends TestCase {

	/**
	 * A publish run keeps its post and account, starts with no publication, and lets the publication be filled in.
	 */
	public function testAPublishRunStartsEmptyAndTakesAPublication(): void {
		$account = new PublishingAccount(id: 'a-1', row: null);
		$run     = new AccountPublishRun(post: ['id' => 'p-1'], account: $account);

		$this->assertSame(['id' => 'p-1'], $run->post);
		$this->assertSame($account, $run->account);
		$this->assertSame([], $run->publication);

		$run->publication = ['url' => 'https://example.nl/p-1'];
		$this->assertSame(['url' => 'https://example.nl/p-1'], $run->publication);
	}//end testAPublishRunStartsEmptyAndTakesAPublication()

	/**
	 * A publish run cannot be pointed at another post.
	 */
	public function testAPublishRunKeepsItsPost(): void {
		$run = new AccountPublishRun(post: [], account: new PublishingAccount(id: 'a-1', row: null));

		$this->expectException(Error::class);
		$run->post = ['id' => 'other'];
	}//end testAPublishRunKeepsItsPost()

	/**
	 * A letter run keeps its client and template ids, and starts with nothing merged.
	 */
	public function testALetterRunStartsEmptyAndKeepsItsIds(): void {
		$run = new LetterRun(clientId: 'c-1', templateId: 't-1');

		$this->assertSame('c-1', $run->clientId);
		$this->assertSame('t-1', $run->templateId);
		$this->assertSame([], $run->records);
		$this->assertSame([], $run->template);
		$this->assertSame('', $run->filename);

		$this->expectException(Error::class);
		$run->clientId = 'c-2';
	}//end testALetterRunStartsEmptyAndKeepsItsIds()

	/**
	 * A consent withdrawal keeps the record key, reason, optional blast and time, and cannot be changed.
	 */
	public function testAConsentWithdrawalCarriesItsFields(): void {
		$key        = new ConsentRecordKey(contactId: 'k-1', channel: 'email', listId: null);
		$withdrawal = new ConsentWithdrawal(key: $key, reason: 'unsubscribed', sourceBlastId: null, withdrawnAt: '2026-12-01T10:00:00+00:00');

		$this->assertSame($key, $withdrawal->key);
		$this->assertSame('unsubscribed', $withdrawal->reason);
		$this->assertNull($withdrawal->sourceBlastId);
		$this->assertSame('2026-12-01T10:00:00+00:00', $withdrawal->withdrawnAt);

		$this->expectException(Error::class);
		$withdrawal->reason = 'other';
	}//end testAConsentWithdrawalCarriesItsFields()

	/**
	 * A clock-skew error is a ZGW error that says what the server saw, and defaults the server time to zero.
	 */
	public function testAClockSkewErrorCarriesTheObservedTimes(): void {
		$withServer = new ClockSkewException('clock skew', 1000, 1900);
		$without    = new ClockSkewException('clock skew', 1000);

		$this->assertInstanceOf(ZgwException::class, $withServer);
		$this->assertSame('clock skew', $withServer->getMessage());
		$this->assertSame(1000, $withServer->observedTime);
		$this->assertSame(1900, $withServer->serverTime);
		$this->assertSame(0, $without->serverTime);
	}//end testAClockSkewErrorCarriesTheObservedTimes()
}//end class
