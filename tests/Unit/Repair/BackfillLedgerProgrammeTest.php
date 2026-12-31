<?php

/**
 * Unit tests for BackfillLedgerProgramme.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\BackfillLedgerProgramme;
use OCA\Pipelinq\Service\LedgerProgrammeBackfillService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The repair step reports what the programme backfill did.
 */
#[CoversClass(\OCA\Pipelinq\Repair\BackfillLedgerProgramme::class)]
class BackfillLedgerProgrammeTest extends TestCase {

	/**
	 * Run the step over a backfill answering the given result, recording the output.
	 *
	 * @param array<string, mixed> $result The backfill result.
	 *
	 * @return array<int, array{0: string, 1: string}> The output lines as [level, text].
	 */
	private function runStep(array $result): array {
		$service = $this->createMock(LedgerProgrammeBackfillService::class);
		$service->expects($this->once())->method('backfill')->willReturn($result);
		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = ['info', $message];
			}
		);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = ['warning', $message];
			}
		);

		(new BackfillLedgerProgramme(service: $service))->run($output);

		return $lines;
	}//end runStep()

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new BackfillLedgerProgramme(service: $this->createMock(LedgerProgrammeBackfillService::class));

		$this->assertSame('Give existing ledger entries their account\'s programme, without notifying anyone', $step->getName());
	}//end testName()

	/**
	 * A completed run reports its counts.
	 *
	 * @return void
	 */
	public function testACompletedRunReportsItsCounts(): void {
		$this->assertSame(
			[['info', 'BackfillLedgerProgramme: 3 ledger entry(s) given their account\'s programme, 2 left as they were, 1 could not be saved.']],
			$this->runStep(result: ['status' => 'done', 'filled' => 3, 'skipped' => 2, 'failed' => 1])
		);
	}//end testACompletedRunReportsItsCounts()

	/**
	 * A stop before anything was filled warns with its reason only.
	 *
	 * @return void
	 */
	public function testAStopBeforeAnyFillWarnsWithTheReason(): void {
		$reasons = [
			'not-configured' => 'the account or ledger entry schema is not configured yet',
			'no-silent-path' => 'this OpenRegister cannot save without notifying anyone',
			'scope-inactive' => 'OpenRegister\'s system scope was not active at the write',
			'read-failed' => 'the accounts or ledger entries could not be read',
		];
		foreach ($reasons as $status => $reason) {
			$this->assertSame(
				[['warning', 'BackfillLedgerProgramme: no ledger entry filled in, because '.$reason.'.']],
				$this->runStep(result: ['status' => $status, 'filled' => 0, 'skipped' => 0, 'failed' => 0]),
				$status
			);
		}
	}//end testAStopBeforeAnyFillWarnsWithTheReason()

	/**
	 * A stop after some fills reports the counts, then warns it stopped early.
	 *
	 * @return void
	 */
	public function testAStopAfterSomeFillsReportsAndWarns(): void {
		$this->assertSame(
			[
				['info', 'BackfillLedgerProgramme: 4 ledger entry(s) given their account\'s programme, 0 left as they were, 0 could not be saved.'],
				['warning', 'BackfillLedgerProgramme: stopped early, because OpenRegister\'s system scope was not active at the write.'],
			],
			$this->runStep(result: ['status' => 'scope-inactive', 'filled' => 4, 'skipped' => 0, 'failed' => 0])
		);
	}//end testAStopAfterSomeFillsReportsAndWarns()
}//end class
