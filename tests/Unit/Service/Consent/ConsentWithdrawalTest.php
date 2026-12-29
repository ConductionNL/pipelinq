<?php

/**
 * Unit tests for ConsentWithdrawal.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Consent
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Consent;

use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConsentWithdrawal.
 *
 * @covers \OCA\Pipelinq\Service\Consent\ConsentWithdrawal
 * @uses \OCA\Pipelinq\Service\Consent\ConsentRecordKey
 */
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentRecordKey::class)]
class ConsentWithdrawalTest extends TestCase {

	/**
	 * A withdrawal keeps the consent key, the reason, the blast it came from and the time.
	 *
	 * @return void
	 */
	public function testWithdrawalKeepsEveryPart(): void {
		$key = new ConsentRecordKey(contactId: 'c1', channel: 'email', listId: 'news');
		$withdrawal = new ConsentWithdrawal(
			key: $key,
			reason: 'unsubscribe link',
			sourceBlastId: 'b7',
			withdrawnAt: '2026-12-27T07:00:00+00:00'
		);

		$this->assertSame($key, $withdrawal->key);
		$this->assertSame('unsubscribe link', $withdrawal->reason);
		$this->assertSame('b7', $withdrawal->sourceBlastId);
		$this->assertSame('2026-12-27T07:00:00+00:00', $withdrawal->withdrawnAt);
	}//end testWithdrawalKeepsEveryPart()

	/**
	 * A withdrawal that did not come from a blast has no source blast.
	 *
	 * @return void
	 */
	public function testWithdrawalWithoutBlastHasNoSource(): void {
		$key = new ConsentRecordKey(contactId: 'c1', channel: 'sms', listId: null);
		$withdrawal = new ConsentWithdrawal(key: $key, reason: 'asked by phone', sourceBlastId: null, withdrawnAt: 'now');

		$this->assertNull($withdrawal->sourceBlastId);
		$this->assertNull($withdrawal->key->listId);
	}//end testWithdrawalWithoutBlastHasNoSource()
}//end class
