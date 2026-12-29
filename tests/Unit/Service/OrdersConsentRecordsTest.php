<?php

/**
 * Unit tests for the OrdersConsentRecords trait: consent records are ordered newest first by
 * instant, also across second and microsecond timestamps, with a stable order for ties and
 * unreadable times.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Ordering helper of ConsentService, the consent specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\OrdersConsentRecords;
use PHPUnit\Framework\TestCase;

/**
 * Exposes the trait's ordering.
 */
final class OrdersConsentRecordsHost {
	use OrdersConsentRecords {
		newestFirst as public;
	}
}

/**
 * The newest-first ordering of consent records.
 */
class OrdersConsentRecordsTest extends TestCase {

	/**
	 * The ids of the records in the order newestFirst() returns them.
	 *
	 * @param list<array<string, mixed>> $records The records.
	 *
	 * @return list<string> The ids.
	 */
	private function order(array $records): array {
		return array_column((new OrdersConsentRecordsHost())->newestFirst(matching: $records), 'id');
	}

	/**
	 * Records are ordered by instant, newest first, whatever their time zone.
	 *
	 * @return void
	 */
	public function testRecordsAreOrderedByInstantNewestFirst(): void {
		$this->assertSame(
			['c', 'b', 'a'],
			$this->order(
				records: [
					['id' => 'a', 'recordedAt' => '2026-12-01T10:00:00Z'],
					['id' => 'c', 'recordedAt' => '2026-12-01T12:30:00+01:00'],
					['id' => 'b', 'recordedAt' => '2026-12-01T11:00:00Z'],
				]
			)
		);
	}

	/**
	 * A microsecond record later in the same second beats the second-resolution one.
	 *
	 * @return void
	 */
	public function testMicrosecondsBreakATieWithinOneSecond(): void {
		$this->assertSame(
			['later', 'earlier'],
			$this->order(
				records: [
					['id' => 'earlier', 'recordedAt' => '2026-12-01T12:00:00Z'],
					['id' => 'later', 'recordedAt' => '2026-12-01T12:00:00.123456Z'],
				]
			)
		);
		$this->assertSame(
			['later', 'earlier'],
			$this->order(
				records: [
					['id' => 'later', 'recordedAt' => '2026-12-01T12:00:00.500000Z'],
					['id' => 'earlier', 'recordedAt' => '2026-12-01T12:00:00.000001Z'],
				]
			)
		);
	}

	/**
	 * The same instant in two spellings, and unreadable times, fall back to the string, descending.
	 *
	 * @return void
	 */
	public function testTiesAndUnreadableTimesFallBackToTheString(): void {
		$this->assertSame(
			['b', 'a'],
			$this->order(
				records: [
					['id' => 'a', 'recordedAt' => '2026-12-01T12:00:00+00:00'],
					['id' => 'b', 'recordedAt' => '2026-12-01T12:00:00Z'],
				]
			)
		);
		$this->assertSame(
			['z', 'm', 'none'],
			$this->order(
				records: [
					['id' => 'm', 'recordedAt' => 'm not a date'],
					['id' => 'none'],
					['id' => 'z', 'recordedAt' => 'z not a date'],
				]
			)
		);
	}
}
