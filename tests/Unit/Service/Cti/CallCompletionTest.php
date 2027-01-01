<?php

/**
 * The outcome a finished call is filed under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Service\Cti\CallCompletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The disposition outcome of a completed call.
 */
#[CoversClass(\OCA\Pipelinq\Service\Cti\CallCompletion::class)]
class CallCompletionTest extends TestCase {

	/**
	 * A call with an outcome is filed under it.
	 *
	 * @return void
	 */
	public function testACallIsFiledUnderItsOutcome(): void {
		$call = new CallCompletion(durationSeconds: 120, outcome: 'callback', subject: 'Invoice', notes: 'Call back tomorrow');

		$this->assertSame(expected: 'callback', actual: $call->dispositionOutcome());
	}//end testACallIsFiledUnderItsOutcome()

	/**
	 * A call with no outcome is filed as resolved.
	 *
	 * @return void
	 */
	public function testACallWithoutAnOutcomeIsResolved(): void {
		$call = new CallCompletion(durationSeconds: 30, outcome: '', subject: '', notes: '');

		$this->assertSame(expected: 'resolved', actual: $call->dispositionOutcome());
	}//end testACallWithoutAnOutcomeIsResolved()
}//end class
