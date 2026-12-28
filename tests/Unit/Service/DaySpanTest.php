<?php

/**
 * Unit tests for DaySpan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\Service\DaySpan;
use PHPUnit\Framework\TestCase;

/**
 * A day span keeps its start moment and its end stamp.
 */
class DaySpanTest extends TestCase {

	/**
	 * The span keeps the very start it was given and the end stamp.
	 *
	 * @return void
	 */
	public function testKeepsTheStartAndTheEndStamp(): void {
		$from = new DateTimeImmutable(datetime: '2026-12-27 00:00:00');
		$span = new DaySpan(from: $from, untilStamp: 1798416000);

		$this->assertSame(expected: $from, actual: $span->from);
		$this->assertSame(expected: 1798416000, actual: $span->untilStamp);
	}//end testKeepsTheStartAndTheEndStamp()

	/**
	 * The end of a span cannot be moved.
	 *
	 * @return void
	 */
	public function testTheEndCannotBeMoved(): void {
		$span = new DaySpan(from: new DateTimeImmutable(datetime: '2026-12-27'), untilStamp: 1798416000);

		$this->expectException(exception: Error::class);
		$span->untilStamp = 0;
	}//end testTheEndCannotBeMoved()
}//end class
