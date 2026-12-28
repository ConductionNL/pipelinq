<?php

/**
 * Unit tests for the date window of the kassakoppeling audit filter.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\KassakoppelingAuditFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The from/to window keeps whole days for date-only values and stays exact for timestamps.
 */
#[CoversClass(KassakoppelingAuditFilter::class)]
class KassakoppelingAuditFilterTest extends TestCase {
	/**
	 * Keep the timestamps of the entries the filter lets through.
	 *
	 * @param array<string, string> $filters The list filters.
	 * @param array<int, string> $timestamps The entry timestamps.
	 *
	 * @return array<int, string>
	 */
	private function kept(array $filters, array $timestamps): array {
		$entries = array_map(static fn (string $timestamp): array => ['timestamp' => $timestamp], $timestamps);
		$kept = (new KassakoppelingAuditFilter(filters: $filters))->keep(entries: $entries);

		return array_map(static fn (array $entry): string => $entry['timestamp'], $kept);
	}//end kept()

	/**
	 * A date-only end keeps the whole day and drops the next day.
	 *
	 * @return void
	 */
	public function testDateOnlyEndKeepsTheWholeDay(): void {
		$this->assertSame(
			expected: ['2026-12-03T09:00:00Z'],
			actual: $this->kept(filters: ['to' => '2026-12-03'], timestamps: ['2026-12-03T09:00:00Z', '2026-12-04T00:00:00Z'])
		);
	}//end testDateOnlyEndKeepsTheWholeDay()

	/**
	 * A full timestamp end stays exact.
	 *
	 * @return void
	 */
	public function testTimestampEndStaysExact(): void {
		$this->assertSame(
			expected: [],
			actual: $this->kept(filters: ['to' => '2026-12-03T08:59:59Z'], timestamps: ['2026-12-03T09:00:00Z'])
		);
	}//end testTimestampEndStaysExact()

	/**
	 * A date-only start keeps the entries of that day.
	 *
	 * @return void
	 */
	public function testDateOnlyStartKeepsItsDay(): void {
		$this->assertSame(
			expected: ['2026-12-03T00:00:01Z'],
			actual: $this->kept(filters: ['from' => '2026-12-03'], timestamps: ['2026-12-02T23:59:59Z', '2026-12-03T00:00:01Z'])
		);
	}//end testDateOnlyStartKeepsItsDay()
}//end class
