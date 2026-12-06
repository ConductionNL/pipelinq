<?php

/**
 * Tests for the BookBillingLinesInHumaniq repair step.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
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

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\BookBillingLinesInHumaniq;
use OCA\Pipelinq\Service\Time\BillingLineBookingBackfill;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the booking repair step's report.
 */
class BookBillingLinesInHumaniqTest extends TestCase {

	/**
	 * The step over a backfill that answers the given result.
	 *
	 * @param array<string, mixed> $result The backfill result.
	 *
	 * @return BookBillingLinesInHumaniq The step.
	 */
	private function step(array $result): BookBillingLinesInHumaniq {
		$backfill = $this->createMock(originalClassName: BillingLineBookingBackfill::class);
		$backfill->method('run')->willReturn($result);

		return new BookBillingLinesInHumaniq(backfill: $backfill);
	}//end step()

	/**
	 * The counts are reported, and a refused line asks for another run.
	 *
	 * @return void
	 */
	public function testTheCountsAreReportedAndARefusalWarns(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')
			->with($this->stringContains(string: '2 line(s) booked in humaniq, 1 already named a booking, 1 refused'));
		$output->expects($this->once())->method('warning');

		$this->step(result: ['status' => 'done', 'booked' => 2, 'skipped' => 1, 'refused' => 1, 'failed' => 0])->run($output);
	}//end testTheCountsAreReportedAndARefusalWarns()

	/**
	 * Without humaniq the step says there is nothing to do and does not warn.
	 *
	 * @return void
	 */
	public function testWithoutHumaniqThereIsNothingToDo(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'nothing to do (no-humaniq)'));
		$output->expects($this->never())->method('warning');

		$step = $this->step(result: ['status' => 'no-humaniq', 'booked' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0]);
		$step->run($output);

		self::assertSame(expected: 'Book the hours of billing lines in humaniq', actual: $step->getName());
	}//end testWithoutHumaniqThereIsNothingToDo()
}//end class
