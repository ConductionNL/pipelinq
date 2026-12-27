<?php

/**
 * Tests for TaskDeadline.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ScheduledTask
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ScheduledTask;

use DateTimeImmutable;
use OCA\Pipelinq\Service\ScheduledTask\TaskDeadline;
use PHPUnit\Framework\TestCase;

/**
 * A scheduled task's deadline, and the from/to window on it.
 */
class TaskDeadlineTest extends TestCase {

	/**
	 * A task's deadline is read as a moment; none or one that does not parse is null.
	 *
	 * @return void
	 */
	public function testReadsTheDeadlineOrNull(): void {
		$deadline = new TaskDeadline();

		self::assertEquals(new DateTimeImmutable('2026-03-01T10:00:00+00:00'), $deadline->read(task: ['deadline' => '2026-03-01T10:00:00+00:00']));
		self::assertNull($deadline->read(task: []));
		self::assertNull($deadline->read(task: ['deadline' => '']));
		self::assertNull($deadline->read(task: ['deadline' => 'not a date']));
	}//end testReadsTheDeadlineOrNull()

	/**
	 * Without a from or to the filters stay as they are.
	 *
	 * @return void
	 */
	public function testNoWindowLeavesTheFilters(): void {
		$filters = ['status' => 'open'];

		self::assertSame($filters, (new TaskDeadline())->applyWindow(filters: $filters, params: []));
		self::assertSame($filters, (new TaskDeadline())->applyWindow(filters: $filters, params: ['from' => '', 'to' => '']));
	}//end testNoWindowLeavesTheFilters()

	/**
	 * Both bounds make one deadline filter, lower bound first.
	 *
	 * @return void
	 */
	public function testFromAndToMakeOneRange(): void {
		$result = (new TaskDeadline())->applyWindow(filters: [], params: ['from' => '2026-01-01', 'to' => '2026-01-31']);

		self::assertSame(['deadline' => ['>=' => '2026-01-01', '<=' => '2026-01-31']], $result);
	}//end testFromAndToMakeOneRange()

	/**
	 * A from replaces whatever deadline filter there was.
	 *
	 * @return void
	 */
	public function testFromReplacesAnEarlierDeadlineFilter(): void {
		$result = (new TaskDeadline())->applyWindow(filters: ['deadline' => ['<=' => 'x']], params: ['from' => '2026-02-01']);

		self::assertSame(['deadline' => ['>=' => '2026-02-01']], $result);
	}//end testFromReplacesAnEarlierDeadlineFilter()

	/**
	 * A to adds to an array deadline filter, and starts a fresh one over anything else.
	 *
	 * @return void
	 */
	public function testToAddsToAnArrayFilterAndReplacesAScalarOne(): void {
		$kept = (new TaskDeadline())->applyWindow(filters: ['deadline' => ['>=' => 'a']], params: ['to' => 'b']);
		$fresh = (new TaskDeadline())->applyWindow(filters: ['deadline' => 'plain'], params: ['to' => 'b']);

		self::assertSame(['deadline' => ['>=' => 'a', '<=' => 'b']], $kept);
		self::assertSame(['deadline' => ['<=' => 'b']], $fresh);
	}//end testToAddsToAnArrayFilterAndReplacesAScalarOne()
}//end class
