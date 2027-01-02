<?php

/**
 * The organisation IBAN is checked with mod-97 before a quote prints it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Iban;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Valid IBANs pass however they are spaced or cased; a wrong check digit,
 * a wrong shape or an empty value does not.
 */
#[CoversClass(\OCA\Pipelinq\Service\Iban::class)]
class IbanTest extends TestCase {

	/**
	 * IBANs that pass.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function validIbans(): array {
		return [
			'dutch, grouped'     => ['NL91 ABNA 0417 1643 00'],
			'dutch, compact'     => ['NL91ABNA0417164300'],
			'lower case'         => ['nl91abna0417164300'],
			'german'             => ['DE89 3704 0044 0532 0130 00'],
			'belgian'            => ['BE68 5390 0754 7034'],
			'british'            => ['GB29 NWBK 6016 1331 9268 19'],
			'surrounding spaces' => ['  NL91ABNA0417164300 '],
		];
	}//end validIbans()

	/**
	 * A valid IBAN passes.
	 *
	 * @param string $iban The IBAN.
	 *
	 * @return void
	 */
	#[DataProvider('validIbans')]
	public function testAValidIbanPasses(string $iban): void {
		$this->assertTrue(condition: Iban::isValid(value: $iban));
	}//end testAValidIbanPasses()

	/**
	 * IBANs that do not pass.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function invalidIbans(): array {
		return [
			'empty'             => [''],
			'wrong check digit' => ['NL92ABNA0417164300'],
			'one digit typo'    => ['NL91ABNA0417164301'],
			'too short'         => ['NL91ABNA04'],
			'no country'        => ['9191ABNA0417164300'],
			'punctuation'       => ['NL91-ABNA-0417-1643-00'],
			'account number'    => ['417164300'],
		];
	}//end invalidIbans()

	/**
	 * An invalid IBAN does not pass.
	 *
	 * @param string $iban The IBAN.
	 *
	 * @return void
	 */
	#[DataProvider('invalidIbans')]
	public function testAnInvalidIbanFails(string $iban): void {
		$this->assertFalse(condition: Iban::isValid(value: $iban));
	}//end testAnInvalidIbanFails()
}//end class
