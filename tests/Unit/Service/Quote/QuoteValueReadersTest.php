<?php

/**
 * Tests for the QuoteValueReaders trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteValueReaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The small readers of stored quote values the quote sender relies on.
 */
#[CoversClass(QuoteValueReaders::class)]
class QuoteValueReadersTest extends TestCase {

	/**
	 * A reminder names the quote number, else the title, else nothing.
	 *
	 * @return void
	 */
	public function testAReminderNamesTheNumberElseTheTitle(): void {
		$this->assertSame(expected: 'Q-7', actual: $this->read(method: 'reminderNumber', value: ['number' => ' Q-7 ', 'title' => 'Roof']));
		$this->assertSame(expected: 'Roof', actual: $this->read(method: 'reminderNumber', value: ['number' => '  ', 'title' => ' Roof ']));
		$this->assertSame(expected: 'Roof', actual: $this->read(method: 'reminderNumber', value: ['title' => 'Roof']));
		$this->assertSame(expected: '', actual: $this->read(method: 'reminderNumber', value: []));
	}//end testAReminderNamesTheNumberElseTheTitle()

	/**
	 * A stored date or date-time is cut to its day; anything that is not a string has none.
	 *
	 * @return void
	 */
	public function testADayIsTheFirstTenCharactersOfAStoredString(): void {
		$this->assertSame(expected: '2026-12-29', actual: $this->read(method: 'day', value: '2026-12-29T09:30:00+00:00'));
		$this->assertSame(expected: '2026-12-29', actual: $this->read(method: 'day', value: ' 2026-12-29 '));
		$this->assertSame(expected: '', actual: $this->read(method: 'day', value: ''));
		$this->assertSame(expected: '', actual: $this->read(method: 'day', value: null));
		$this->assertSame(expected: '', actual: $this->read(method: 'day', value: 20261229));
	}//end testADayIsTheFirstTenCharactersOfAStoredString()

	/**
	 * A reference is a uuid string or an object with an id; a blank or missing one gives null.
	 *
	 * @return void
	 */
	public function testAnIdComesFromAStringOrAnObjectWithAnId(): void {
		$this->assertSame(expected: 'abc-1', actual: $this->read(method: 'idOf', value: ' abc-1 '));
		$this->assertSame(expected: 'abc-1', actual: $this->read(method: 'idOf', value: ['id' => 'abc-1']));
		$this->assertNull(actual: $this->read(method: 'idOf', value: ['id' => '  ']));
		$this->assertNull(actual: $this->read(method: 'idOf', value: ['name' => 'no id']));
		$this->assertNull(actual: $this->read(method: 'idOf', value: ['id' => 5]));
		$this->assertNull(actual: $this->read(method: 'idOf', value: ''));
		$this->assertNull(actual: $this->read(method: 'idOf', value: null));
	}//end testAnIdComesFromAStringOrAnObjectWithAnId()

	/**
	 * Row data is the array itself, or what an entity's getObject() returns, else empty.
	 *
	 * @return void
	 */
	public function testRowDataComesFromAnArrayOrAnEntity(): void {
		$entity = new class () {
			/**
			 * The stored object of the entity.
			 *
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['title' => 'From entity'];
			}
		};

		$this->assertSame(expected: ['title' => 'Plain'], actual: $this->read(method: 'rowData', value: ['title' => 'Plain']));
		$this->assertSame(expected: ['title' => 'From entity'], actual: $this->read(method: 'rowData', value: $entity));
		$this->assertSame(expected: [], actual: $this->read(method: 'rowData', value: new \stdClass()));
		$this->assertSame(expected: [], actual: $this->read(method: 'rowData', value: 'text'));
	}//end testRowDataComesFromAnArrayOrAnEntity()

	/**
	 * Call one of the trait's static readers through a class that uses it.
	 *
	 * @param string $method The reader.
	 * @param mixed  $value  Its argument.
	 *
	 * @return mixed
	 */
	private function read(string $method, mixed $value): mixed {
		$host = new class () {
			use QuoteValueReaders;

			/**
			 * Call a reader by name.
			 *
			 * @param string $method The reader.
			 * @param mixed  $value  Its argument.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed $value): mixed {
				return self::$method($value);
			}
		};

		return $host->call(method: $method, value: $value);
	}//end read()
}//end class
