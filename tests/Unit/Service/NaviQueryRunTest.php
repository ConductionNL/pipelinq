<?php

/**
 * Unit tests for NaviQueryRun.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\NaviQueryRun;
use PHPUnit\Framework\TestCase;

/**
 * One question to the assistant: the question as asked, the trimmed query, and an empty start.
 *
 * @spec exclude a value holder of the assistant service, no spec surface of its own.
 */
final class NaviQueryRunTest extends TestCase {

	/**
	 * The query is the question without surrounding white space; the question itself is kept as asked.
	 *
	 * @return void
	 */
	public function testQueryIsTheTrimmedQuestion(): void {
		$run = new NaviQueryRun(asked: "  open tickets van Zuiddrecht?\n", userId: 'fatima');

		$this->assertSame('open tickets van Zuiddrecht?', $run->query);
		$this->assertSame("  open tickets van Zuiddrecht?\n", $run->asked);
		$this->assertSame('fatima', $run->userId);
	}//end testQueryIsTheTrimmedQuestion()

	/**
	 * A run starts with no conversation, no history and an unknown intent.
	 *
	 * @return void
	 */
	public function testStartsEmpty(): void {
		$run = new NaviQueryRun(asked: 'x', userId: 'u');

		$this->assertNull($run->conversationId);
		$this->assertSame([], $run->history);
		$this->assertSame('unknown', $run->intent);
	}//end testStartsEmpty()
}//end class
