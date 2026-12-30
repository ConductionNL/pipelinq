<?php

/**
 * Tests for CtiDialRules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\CtiDialRules;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * Click-to-dial hands only a dialable number and extension to the telephony adapter.
 */
class CtiDialRulesTest extends TestCase {

	/**
	 * A number a person pastes from a contact card and a digit extension may be dialled.
	 *
	 * @return void
	 */
	public function testADialableNumberAndExtensionAreNotRefused(): void {
		$rules = new CtiDialRules();

		self::assertNull(actual: $rules->refusal(targetNumber: '+31 (20) 555-0100', extension: '204'));
		self::assertNull(actual: $rules->refusal(targetNumber: '0612345678', extension: '1234567890'));
	}//end testADialableNumberAndExtensionAreNotRefused()

	/**
	 * A missing number or extension is a 400 that says both are required.
	 *
	 * @return void
	 */
	public function testAMissingNumberOrExtensionIsRefused(): void {
		$rules = new CtiDialRules();

		foreach ([['', '204'], ['+31205550100', ''], ['', '']] as [$number, $extension]) {
			$refusal = $rules->refusal(targetNumber: $number, extension: $extension);

			self::assertNotNull(actual: $refusal);
			self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus());
			self::assertSame(expected: ['error' => 'targetNumber and extension are required'], actual: $refusal->getData());
		}
	}//end testAMissingNumberOrExtensionIsRefused()

	/**
	 * Text that is not a dialable number never reaches the adapter, a SIP address and a
	 * number with a trailing newline among it.
	 *
	 * @return void
	 */
	public function testANumberThatIsNotDialableIsRefused(): void {
		$rules = new CtiDialRules();

		foreach (['sip:attacker@evil.example', '+', '5', '12 34 abc', '0123456789012345678901234', "+31612345678\n"] as $number) {
			$refusal = $rules->refusal(targetNumber: $number, extension: '204');

			self::assertNotNull(actual: $refusal, message: $number);
			self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus(), message: $number);
			self::assertSame(expected: ['error' => 'targetNumber is not a dialable number'], actual: $refusal->getData(), message: $number);
		}
	}//end testANumberThatIsNotDialableIsRefused()

	/**
	 * An extension that is not 1 to 10 digits is refused, a valid number notwithstanding;
	 * a trailing newline counts as not digits.
	 *
	 * @return void
	 */
	public function testAnExtensionThatIsNotDigitsIsRefused(): void {
		$rules = new CtiDialRules();

		foreach (['20a', '2 04', '+204', '12345678901', "204\n"] as $extension) {
			$refusal = $rules->refusal(targetNumber: '+31205550100', extension: $extension);

			self::assertNotNull(actual: $refusal, message: $extension);
			self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus(), message: $extension);
			self::assertSame(expected: ['error' => 'extension is not a dialable extension'], actual: $refusal->getData(), message: $extension);
		}
	}//end testAnExtensionThatIsNotDigitsIsRefused()
}//end class
