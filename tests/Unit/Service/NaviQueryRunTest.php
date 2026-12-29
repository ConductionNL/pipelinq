<?php

/**
 * Behavioural tests for the NaviQueryRun parameter object.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\NaviQueryRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The run trims what was asked and starts with an unknown intent and no history.
 */
#[CoversClass(\OCA\Pipelinq\Service\NaviQueryRun::class)]
class NaviQueryRunTest extends TestCase {

	/**
	 * @return void
	 */
	public function testQueryIsTheTrimmedQuestion(): void {
		$run = new NaviQueryRun(asked: "  open tickets \n", userId: 'alice');

		$this->assertSame('open tickets', $run->query);
		$this->assertSame("  open tickets \n", $run->asked);
		$this->assertSame('alice', $run->userId);
	}//end testQueryIsTheTrimmedQuestion()

	/**
	 * @return void
	 */
	public function testStartsWithNoConversationHistoryOrIntent(): void {
		$run = new NaviQueryRun(asked: 'x', userId: 'bob');

		$this->assertNull($run->conversationId);
		$this->assertSame([], $run->history);
		$this->assertSame('unknown', $run->intent);
	}//end testStartsWithNoConversationHistoryOrIntent()
}//end class
