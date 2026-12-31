<?php

/**
 * Tests for ClientIdentifierFormat: the format rules of the registry numbers a client carries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/client-management/spec.md#validate-kvk-number-format
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ClientIdentifierFormat;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-management/spec.md#validate-kvk-number-format
 */
class ClientIdentifierFormatTest extends TestCase {

	/**
	 * The format rules, with a translator that returns the English text with its arguments filled in.
	 *
	 * @return ClientIdentifierFormat
	 */
	private function format(): ClientIdentifierFormat {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => vsprintf($text, (array)$parameters)
		);

		return new ClientIdentifierFormat(l10n: $l10n);
	}//end format()

	/**
	 * A KvK number of eight digits passes, with or without separators.
	 *
	 * @return void
	 */
	public function testAKvkNumberOfEightDigitsPasses(): void {
		$this->assertNull(actual: $this->format()->validateFormat(scheme: 'kvk', value: '12345678'));
		$this->assertNull(actual: $this->format()->validateFormat(scheme: 'kvk', value: ' 1234 5678 '));
	}//end testAKvkNumberOfEightDigitsPasses()

	/**
	 * Fewer than eight digits and non-numeric input are refused with the eight-digit message.
	 *
	 * @return void
	 */
	public function testAShortOrNonNumericKvkNumberIsRefused(): void {
		$this->assertSame(expected: 'A KvK number has 8 digits.', actual: $this->format()->validateFormat(scheme: 'kvk', value: '1234'));
		$this->assertSame(expected: 'A KvK number has 8 digits.', actual: $this->format()->validateFormat(scheme: 'kvk', value: 'ABCDEFGH'));
		$this->assertSame(expected: 'A KvK number has 8 digits.', actual: $this->format()->validateFormat(scheme: 'kvk', value: '123456789'));
	}//end testAShortOrNonNumericKvkNumberIsRefused()

	/**
	 * Each digit scheme names its own length in its message.
	 *
	 * @return void
	 */
	public function testEveryDigitSchemeNamesItsLength(): void {
		$format = $this->format();

		$this->assertSame(expected: 'A DUNS number has 9 digits.', actual: $format->validateFormat(scheme: 'duns', value: '12'));
		$this->assertSame(expected: 'An OIN has 20 digits.', actual: $format->validateFormat(scheme: 'oin', value: '12'));
		$this->assertSame(expected: 'An RSIN has 9 digits.', actual: $format->validateFormat(scheme: 'rsin', value: '12'));
		$this->assertNull(actual: $format->validateFormat(scheme: 'oin', value: '00000001234567890000'));
		$this->assertNull(actual: $format->validateFormat(scheme: 'duns', value: '123456789'));
	}//end testEveryDigitSchemeNamesItsLength()

	/**
	 * An RSIN must pass the eleven test as well as having nine digits.
	 *
	 * @return void
	 */
	public function testAnRsinMustPassTheElevenTest(): void {
		$format = $this->format();

		$this->assertNull(actual: $format->validateFormat(scheme: 'rsin', value: '111222333'));
		$this->assertSame(
			expected: 'The RSIN 111222334 is not valid: it fails the eleven test.',
			actual: $format->validateFormat(scheme: 'rsin', value: '111222334')
		);
		$this->assertTrue(condition: $format->passesElevenTest(digits: '111222333'));
		$this->assertFalse(condition: $format->passesElevenTest(digits: '11122233'));
	}//end testAnRsinMustPassTheElevenTest()

	/**
	 * A VAT number is checked against the pattern of its country, after upper-casing and removing separators.
	 *
	 * @return void
	 */
	public function testAVatNumberFollowsItsCountryPattern(): void {
		$format = $this->format();

		$this->assertNull(actual: $format->validateFormat(scheme: 'vat', value: 'nl 123456789 b01'));
		$this->assertSame(
			expected: 'NL12345678B01 is not a valid VAT number for country NL.',
			actual: $format->validateFormat(scheme: 'vat', value: 'NL12345678B01')
		);
		$this->assertSame(
			expected: 'A VAT number starts with the two letters of an EU country, such as NL or DE.',
			actual: $format->validateFormat(scheme: 'vat', value: 'US123456789')
		);
	}//end testAVatNumberFollowsItsCountryPattern()

	/**
	 * An unknown scheme is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemeIsRefused(): void {
		$this->assertSame(
			expected: '"bsn" is not a kind of number pipelinq keeps.',
			actual: $this->format()->validateFormat(scheme: 'bsn', value: '123')
		);
	}//end testAnUnknownSchemeIsRefused()

	/**
	 * An empty list is valid, a non-list is one problem, and entries are listed once each.
	 *
	 * @return void
	 */
	public function testProblemsInAListOfIdentifiers(): void {
		$format = $this->format();

		$this->assertSame(expected: [], actual: $format->problemsIn(identifiers: null));
		$this->assertSame(expected: [], actual: $format->problemsIn(identifiers: []));
		$this->assertSame(expected: ['The identifiers must be a list.'], actual: $format->problemsIn(identifiers: ['kvk' => '12345678']));
		$this->assertSame(
			expected: ['A KvK number has 8 digits.', 'Each identifier needs a kind of number and a number.'],
			actual: $format->problemsIn(
				identifiers: [
					['scheme' => 'kvk', 'value' => '1234'],
					['scheme' => 'kvk', 'value' => '99'],
					'oops',
					['scheme' => 'kvk', 'value' => '12345678'],
				]
			)
		);
	}//end testProblemsInAListOfIdentifiers()
}//end class
