<?php

/**
 * Unit tests for DailySendCounter.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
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

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\DailySendCounter;
use PHPUnit\Framework\TestCase;

/**
 * The daily send count of a transport.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
 */
class DailySendCounterTest extends TestCase {

	/**
	 * No limit means always under; otherwise the count must stay below it.
	 *
	 * @return void
	 */
	public function testIsUnderHonoursTheLimit(): void {
		$counter = new DailySendCounter();

		$this->assertTrue($counter->isUnder(transport: ['dailyLimit' => 0, 'sentToday' => 99]));
		$this->assertTrue($counter->isUnder(transport: ['dailyLimit' => 3, 'sentToday' => 2]));
		$this->assertFalse($counter->isUnder(transport: ['dailyLimit' => 3, 'sentToday' => 3]));
	}//end testIsUnderHonoursTheLimit()

	/**
	 * A count from an earlier day goes back to 0; today's count stays.
	 *
	 * @return void
	 */
	public function testRolledResetsOnlyOnANewDay(): void {
		$counter = new DailySendCounter();

		$old = $counter->rolled(transport: ['sentToday' => 5, 'dailyLimitResetAt' => '2026-12-22T08:00:00Z'], today: '2026-12-23', now: '2026-12-23T09:00:00Z');
		$this->assertSame(0, $old['sentToday']);
		$this->assertSame('2026-12-23T09:00:00Z', $old['dailyLimitResetAt']);

		$same = ['sentToday' => 5, 'dailyLimitResetAt' => '2026-12-23T01:00:00Z'];
		$this->assertSame($same, $counter->rolled(transport: $same, today: '2026-12-23', now: '2026-12-23T09:00:00Z'));
	}//end testRolledResetsOnlyOnANewDay()

	/**
	 * A send raises the count by one, also from nothing.
	 *
	 * @return void
	 */
	public function testAdvancedAddsOne(): void {
		$counter = new DailySendCounter();

		$this->assertSame(4, $counter->advanced(transport: ['sentToday' => 3])['sentToday']);
		$this->assertSame(1, $counter->advanced(transport: [])['sentToday']);
	}//end testAdvancedAddsOne()
}//end class
