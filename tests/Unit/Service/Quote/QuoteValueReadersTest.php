<?php

/**
 * Unit tests for the QuoteValueReaders trait: the quote number a reminder names, the day part of
 * a date, an id read from a string or a relation, and the data of a found row.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Value readers of QuoteSender, the quote specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteValueReaders;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Exposes the trait's private static readers.
 */
final class QuoteValueReadersHost {
	use QuoteValueReaders {
		reminderNumber as private traitReminderNumber;
		day as private traitDay;
		idOf as private traitIdOf;
		rowData as private traitRowData;
	}

	public static function number(array $quote): string {
		return self::traitReminderNumber(quote: $quote);
	}

	public static function dayOf(mixed $value): string {
		return self::traitDay(value: $value);
	}

	public static function id(mixed $value): ?string {
		return self::traitIdOf(value: $value);
	}

	public static function data(mixed $row): array {
		return self::traitRowData(row: $row);
	}
}

/**
 * The quote value readers.
 */
class QuoteValueReadersTest extends TestCase {

	/**
	 * The reminder names the trimmed number, else the trimmed title, else nothing.
	 *
	 * @return void
	 */
	public function testTheReminderNamesTheNumberThenTheTitle(): void {
		$this->assertSame('Q-2026-001', QuoteValueReadersHost::number(quote: ['number' => ' Q-2026-001 ', 'title' => 'Roof']));
		$this->assertSame('Roof', QuoteValueReadersHost::number(quote: ['number' => '   ', 'title' => ' Roof ']));
		$this->assertSame('Roof', QuoteValueReadersHost::number(quote: ['title' => 'Roof']));
		$this->assertSame('', QuoteValueReadersHost::number(quote: []));
	}

	/**
	 * A day is the first ten characters of a trimmed string; anything else is empty.
	 *
	 * @return void
	 */
	public function testADayIsTheDatePartOfAString(): void {
		$this->assertSame('2026-12-29', QuoteValueReadersHost::dayOf(value: ' 2026-12-29T19:00:00+00:00'));
		$this->assertSame('2026-12', QuoteValueReadersHost::dayOf(value: '2026-12'));
		$this->assertSame('', QuoteValueReadersHost::dayOf(value: null));
		$this->assertSame('', QuoteValueReadersHost::dayOf(value: 20261229));
	}

	/**
	 * An id comes from a string or a relation's id, trimmed; blanks and other types are null.
	 *
	 * @return void
	 */
	public function testAnIdComesFromAStringOrARelation(): void {
		$this->assertSame('abc', QuoteValueReadersHost::id(value: ' abc '));
		$this->assertSame('rel-1', QuoteValueReadersHost::id(value: ['id' => 'rel-1', 'name' => 'x']));
		$this->assertNull(QuoteValueReadersHost::id(value: ['name' => 'no id']));
		$this->assertNull(QuoteValueReadersHost::id(value: ['id' => 7]));
		$this->assertNull(QuoteValueReadersHost::id(value: '  '));
		$this->assertNull(QuoteValueReadersHost::id(value: 12));
		$this->assertNull(QuoteValueReadersHost::id(value: null));
	}

	/**
	 * A row is its own array, an entity's getObject() data, or empty.
	 *
	 * @return void
	 */
	public function testARowIsAnArrayOrAnEntitysObject(): void {
		$entity = new class () {
			public function getObject(): array {
				return ['id' => 'q-1', 'number' => 'Q-1'];
			}
		};

		$this->assertSame(['a' => 1], QuoteValueReadersHost::data(row: ['a' => 1]));
		$this->assertSame(['id' => 'q-1', 'number' => 'Q-1'], QuoteValueReadersHost::data(row: $entity));
		$this->assertSame([], QuoteValueReadersHost::data(row: new stdClass()));
		$this->assertSame([], QuoteValueReadersHost::data(row: 'q-1'));
	}
}
