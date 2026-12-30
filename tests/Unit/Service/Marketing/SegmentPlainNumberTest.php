<?php

/**
 * Unit tests for SegmentPlainNumber.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\SegmentPlainNumber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule value read as the int or float it spells.
 */
#[CoversClass(SegmentPlainNumber::class)]
class SegmentPlainNumberTest extends TestCase {

	/**
	 * Numbers pass through unchanged.
	 *
	 * @return void
	 */
	public function testANumberIsKeptAsItIs(): void {
		$number = new SegmentPlainNumber();

		$this->assertSame(expected: 4, actual: $number->fromValue(value: 4));
		$this->assertSame(expected: 2.5, actual: $number->fromValue(value: 2.5));
	}//end testANumberIsKeptAsItIs()

	/**
	 * An integer spelling becomes an int; a fraction, an exponent or an integer past PHP_INT_MAX a float.
	 *
	 * @return void
	 */
	public function testANumericStringBecomesTheNumberItSpells(): void {
		$number = new SegmentPlainNumber();

		$this->assertSame(expected: 10, actual: $number->fromValue(value: '10'));
		$this->assertSame(expected: 7, actual: $number->fromValue(value: '007'));
		$this->assertSame(expected: -3, actual: $number->fromValue(value: '-3'));
		$this->assertSame(expected: 1.5, actual: $number->fromValue(value: '1.5'));
		$this->assertSame(expected: 1000.0, actual: $number->fromValue(value: '1e3'));
		$this->assertSame(expected: 1.0E20, actual: $number->fromValue(value: '99999999999999999999'));
	}//end testANumericStringBecomesTheNumberItSpells()

	/**
	 * Padded strings, words and other types are no plain number.
	 *
	 * @return void
	 */
	public function testAnythingElseIsNoPlainNumber(): void {
		$number = new SegmentPlainNumber();

		$this->assertNull(actual: $number->fromValue(value: ' 10'));
		$this->assertNull(actual: $number->fromValue(value: '10 '));
		$this->assertNull(actual: $number->fromValue(value: 'ten'));
		$this->assertNull(actual: $number->fromValue(value: ''));
		$this->assertNull(actual: $number->fromValue(value: null));
		$this->assertNull(actual: $number->fromValue(value: true));
		$this->assertNull(actual: $number->fromValue(value: [10]));
	}//end testAnythingElseIsNoPlainNumber()
}//end class
