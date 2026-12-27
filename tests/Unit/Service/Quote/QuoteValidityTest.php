<?php

/**
 * Tests for QuoteValidity.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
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

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Quote\QuoteValidity;
use PHPUnit\Framework\TestCase;

/**
 * The last day a quote holds.
 */
class QuoteValidityTest extends TestCase {

	/**
	 * Without a date the quote holds the given number of days from today.
	 *
	 * @return void
	 */
	public function testWithoutADateItHoldsTheGivenDays(): void {
		$today = new DateTimeImmutable('2026-11-17');

		self::assertSame('2026-12-17', (new QuoteValidity())->until(value: '  ', today: $today, days: 30));
		self::assertSame('2026-12-01', (new QuoteValidity())->until(value: '', today: $today, days: 14));
	}//end testWithoutADateItHoldsTheGivenDays()

	/**
	 * A real date of today or later is kept; a past, impossible or other-format date is refused.
	 *
	 * @return void
	 */
	public function testADateMustBeRealAndNotPast(): void {
		$today    = new DateTimeImmutable('2026-11-17');
		$validity = new QuoteValidity();

		self::assertSame('2026-11-17', $validity->until(value: '2026-11-17', today: $today, days: 30));
		self::assertSame('2027-01-05', $validity->until(value: ' 2027-01-05 ', today: $today, days: 30));
		self::assertNull($validity->until(value: '2026-11-16', today: $today, days: 30));
		self::assertNull($validity->until(value: '2026-02-30', today: $today, days: 30));
		self::assertNull($validity->until(value: '17-11-2026', today: $today, days: 30));
	}//end testADateMustBeRealAndNotPast()
}//end class
