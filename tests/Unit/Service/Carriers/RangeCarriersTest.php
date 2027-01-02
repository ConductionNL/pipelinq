<?php

/**
 * Tests for the remaining-minutes, day-span, field-match, category-override and slug-move carriers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude value carriers, no spec surface of their own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Carriers;

use DateTimeImmutable;
use OCA\Pipelinq\Repair\Support\SlugMove;
use OCA\Pipelinq\Service\DaySpan;
use OCA\Pipelinq\Service\FieldMatch;
use OCA\Pipelinq\Service\Forecast\CategoryOverride;
use OCA\Pipelinq\Service\RemainingMinutes;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude value carriers, no spec surface of their own.
 */
class RangeCarriersTest extends TestCase {

	/**
	 * Remaining minutes keep the instant they count from and the minute count.
	 *
	 * @return void
	 */
	public function testRemainingMinutesKeepsStartAndCount(): void {
		$from      = new DateTimeImmutable(datetime: '2026-12-27 08:00:00');
		$remaining = new RemainingMinutes(from: $from, minutes: 90);

		$this->assertSame(expected: $from, actual: $remaining->from);
		$this->assertSame(expected: 90, actual: $remaining->minutes);
	}//end testRemainingMinutesKeepsStartAndCount()

	/**
	 * A day span keeps its start and the end stamp.
	 *
	 * @return void
	 */
	public function testDaySpanKeepsStartAndUntilStamp(): void {
		$from = new DateTimeImmutable(datetime: '2026-12-27 00:00:00');
		$span = new DaySpan(from: $from, untilStamp: 1798329600);

		$this->assertSame(expected: $from, actual: $span->from);
		$this->assertSame(expected: 1798329600, actual: $span->untilStamp);
	}//end testDaySpanKeepsStartAndUntilStamp()

	/**
	 * A field match keeps the field name and the value it matched.
	 *
	 * @return void
	 */
	public function testFieldMatchKeepsFieldAndValue(): void {
		$match = new FieldMatch(field: 'email', value: 'a@example.com');

		$this->assertSame(expected: 'email', actual: $match->field);
		$this->assertSame(expected: 'a@example.com', actual: $match->value);
	}//end testFieldMatchKeepsFieldAndValue()

	/**
	 * A category override keeps its category, with or without a stored row.
	 *
	 * @return void
	 */
	public function testCategoryOverrideKeepsCategoryAndOptionalRow(): void {
		$with = new CategoryOverride(category: 'commit', row: ['id' => 'o-1']);
		$this->assertSame(expected: 'commit', actual: $with->category);
		$this->assertSame(expected: ['id' => 'o-1'], actual: $with->row);

		$without = new CategoryOverride(category: 'pipeline', row: null);
		$this->assertSame(expected: 'pipeline', actual: $without->category);
		$this->assertNull(actual: $without->row);
	}//end testCategoryOverrideKeepsCategoryAndOptionalRow()

	/**
	 * A slug move keeps the old and the new slug apart.
	 *
	 * @return void
	 */
	public function testSlugMoveKeepsFromAndTo(): void {
		$move = new SlugMove(from: 'old-slug', to: 'new-slug');

		$this->assertSame(expected: 'old-slug', actual: $move->from);
		$this->assertSame(expected: 'new-slug', actual: $move->to);
	}//end testSlugMoveKeepsFromAndTo()
}//end class
