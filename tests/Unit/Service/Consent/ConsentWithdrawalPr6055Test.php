<?php

/**
 * Unit tests for ConsentWithdrawal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Consent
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service\Consent;

use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConsentWithdrawal.
 */
class ConsentWithdrawalPr6055Test extends TestCase {

	/**
	 * A withdrawal keeps the record, the reason, the blast and the time it was given.
	 *
	 * @return void
	 */
	public function testKeepsWhatWasGiven(): void {
		$key = new ConsentRecordKey(contactId: 'c-1', channel: 'email', listId: 'l-9');

		$withdrawal = new ConsentWithdrawal(
			key: $key,
			reason: 'unsubscribe link',
			sourceBlastId: 'b-3',
			withdrawnAt: '2026-12-27T09:00:00Z'
		);

		$this->assertSame($key, $withdrawal->key);
		$this->assertSame('unsubscribe link', $withdrawal->reason);
		$this->assertSame('b-3', $withdrawal->sourceBlastId);
		$this->assertSame('2026-12-27T09:00:00Z', $withdrawal->withdrawnAt);
	}//end testKeepsWhatWasGiven()

	/**
	 * A withdrawal that did not come from a blast has no blast id.
	 *
	 * @return void
	 */
	public function testAWithdrawalWithoutABlastHasNoBlastId(): void {
		$key = new ConsentRecordKey(contactId: 'c-2', channel: 'sms', listId: null);

		$withdrawal = new ConsentWithdrawal(key: $key, reason: 'asked by phone', sourceBlastId: null, withdrawnAt: '2026-12-27T10:00:00Z');

		$this->assertNull($withdrawal->sourceBlastId);
		$this->assertNull($withdrawal->key->listId);
	}//end testAWithdrawalWithoutABlastHasNoBlastId()
}//end class
