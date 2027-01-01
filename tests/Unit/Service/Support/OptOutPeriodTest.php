<?php

/**
 * Unit tests for the period rules of the opt-out flag.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\OptOutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * A flag counts from its effective date until its end date.
 */
#[CoversClass(OptOutPeriod::class)]
#[UsesClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class OptOutPeriodTest extends TestCase {
	/**
	 * Today is a UTC date.
	 *
	 * @return void
	 */
	public function testTodayIsAUtcDate(): void {
		$this->assertSame(expected: gmdate('Y-m-d'), actual: (new OptOutPeriod())->today());
	}//end testTodayIsAUtcDate()

	/**
	 * Only a row that has started and not ended is active; the first such row is returned.
	 *
	 * @return void
	 */
	public function testTheFirstActiveRowIsReturned(): void {
		$rows = [
			['id' => 'future', 'effectiveDate' => gmdate('Y-m-d', time() + 172800)],
			['id' => 'ended', 'effectiveDate' => '2020-01-01', 'endDate' => '2020-12-31'],
			['id' => 'no start', 'effectiveDate' => ''],
			['id' => 'bad start', 'effectiveDate' => 'not a date'],
			['id' => 'open', 'effectiveDate' => '2020-01-01', 'endDate' => ''],
			['id' => 'later', 'effectiveDate' => '2020-01-01'],
		];

		$this->assertSame(expected: 'open', actual: (new OptOutPeriod())->firstActive(results: $rows)['id']);
	}//end testTheFirstActiveRowIsReturned()

	/**
	 * An unreadable end date does not end the flag, and no rows give null.
	 *
	 * @return void
	 */
	public function testAnUnreadableEndDateKeepsTheFlagAndNoRowsGiveNull(): void {
		$rows = [['id' => 'odd end', 'effectiveDate' => '2020-01-01', 'endDate' => 'garbage']];

		$this->assertSame(expected: 'odd end', actual: (new OptOutPeriod())->firstActive(results: $rows)['id']);
		$this->assertNull(actual: (new OptOutPeriod())->firstActive(results: null));
		$this->assertNull(actual: (new OptOutPeriod())->firstActive(results: []));
	}//end testAnUnreadableEndDateKeepsTheFlagAndNoRowsGiveNull()
	/**
	 * Only the rows active today give their restrictions, each once; no rows give none.
	 *
	 * @return void
	 */
	public function testActiveRestrictionsComeFromActiveRowsOnly(): void {
		$rows = [
			['effectiveDate' => '2020-01-01', 'limited' => ['commerciele-derden', 'kerken']],
			['effectiveDate' => '2020-01-01', 'endDate' => '', 'limited' => ['commerciele-derden']],
			['effectiveDate' => '2020-01-01', 'endDate' => '2020-12-31', 'limited' => ['verstrekking-aan-derden']],
			['effectiveDate' => gmdate('Y-m-d', time() + 172800), 'limited' => ['vrije-derden']],
		];

		$this->assertSame(
			expected: ['commerciele-derden', 'kerken'],
			actual: (new OptOutPeriod())->activeRestrictions(results: $rows)
		);
		$this->assertSame(expected: [], actual: (new OptOutPeriod())->activeRestrictions(results: null));
	}//end testActiveRestrictionsComeFromActiveRowsOnly()

	/**
	 * A flag still holds on its own end date and has ended the day after.
	 *
	 * @return void
	 */
	public function testAFlagHoldsOnItsEndDateAndEndsTheDayAfter(): void {
		$rows = [
			['effectiveDate' => '2020-01-01', 'endDate' => gmdate('Y-m-d'), 'limited' => ['commerciele-derden']],
			['effectiveDate' => '2020-01-01', 'endDate' => gmdate('Y-m-d', time() - 86400), 'limited' => ['kerken']],
		];

		$this->assertSame(
			expected: ['commerciele-derden'],
			actual: (new OptOutPeriod())->activeRestrictions(results: $rows)
		);
	}//end testAFlagHoldsOnItsEndDateAndEndsTheDayAfter()
}//end class
