<?php

/**
 * Unit tests for the TicketSanitize trait: date-times are repaired before a ticket write.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Shared plumbing of the classes that use it, the ticket write spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\TicketSanitize;
use PHPUnit\Framework\TestCase;

/**
 * What a ticket payload looks like after it is sanitised for save.
 */
class TicketSanitizeTest extends TestCase {

	/**
	 * A host of the trait with the date-time field list the trait expects.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class () {
			use TicketSanitize;

			public const DATE_TIME_FIELDS = ['occurredAt', 'dueAt'];
		};
	}//end host()

	/**
	 * OpenRegister's space-separated read form becomes ISO 8601 with a T.
	 *
	 * @return void
	 */
	public function testSpaceSeparatedDateTimeBecomesIso(): void {
		$result = $this->host()->sanitizeForSave(['occurredAt' => '2026-12-01 10:30:00', 'title' => 'x']);

		self::assertStringContainsString('T10:30:00', $result['occurredAt']);
		self::assertStringStartsWith('2026-12-01T', $result['occurredAt']);
		self::assertSame('x', $result['title']);
	}//end testSpaceSeparatedDateTimeBecomesIso()

	/**
	 * A value that is not an instant is left alone, so validation still rejects it.
	 *
	 * @return void
	 */
	public function testInvalidValueIsPassedThrough(): void {
		$result = $this->host()->sanitizeForSave(['occurredAt' => 'not a date', 'dueAt' => '']);

		self::assertSame('not a date', $result['occurredAt']);
		self::assertSame('', $result['dueAt']);
	}//end testInvalidValueIsPassedThrough()

	/**
	 * Only the listed fields are reshaped, and missing or non-string ones are skipped.
	 *
	 * @return void
	 */
	public function testOnlyListedStringFieldsAreReshaped(): void {
		$result = $this->host()->sanitizeForSave(['createdAt' => '2026-12-01 10:30:00', 'dueAt' => 5]);

		self::assertSame('2026-12-01 10:30:00', $result['createdAt']);
		self::assertSame(5, $result['dueAt']);
		self::assertArrayNotHasKey('occurredAt', $result);
	}//end testOnlyListedStringFieldsAreReshaped()
}//end class
