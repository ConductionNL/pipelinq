<?php

/**
 * Unit tests for the refund transition error mapping.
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
 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\PosRefundTransitionErrors;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each failure message lands on the OCS exception the controller answers with.
 */
#[CoversClass(PosRefundTransitionErrors::class)]
class PosRefundTransitionErrorsTest extends TestCase {
	/**
	 * Messages and the exception class they map to.
	 *
	 * @return array<string, array{0: string, 1: class-string<\Throwable>}>
	 */
	public static function messages(): array {
		return [
			'permission denial' => ['No permission to write', OCSForbiddenException::class],
			'manager guard' => ['Alleen een beheerder mag een retour bevestigen', OCSForbiddenException::class],
			'over refund cap' => ['Terug te betalen bedrag overschrijdt de kassabon', OCSBadRequestException::class],
			'invalid state' => ['Transition not allowed from confirmed', OCSBadRequestException::class],
			'missing receipt' => ['Originele kassabon niet gevonden', OCSBadRequestException::class],
			'unknown object' => ['Object not found', OCSNotFoundException::class],
			'anything else' => ['Disk full', RuntimeException::class],
		];
	}//end messages()

	/**
	 * A failure message maps to its exception.
	 *
	 * @param string $message The engine's message.
	 * @param string $expected The exception class expected.
	 *
	 * @return void
	 */
	#[DataProvider('messages')]
	public function testAMessageMapsToItsException(string $message, string $expected): void {
		$mapped = (new PosRefundTransitionErrors())->map(e: new RuntimeException($message));

		$this->assertInstanceOf(expected: $expected, actual: $mapped);
		$this->assertSame(expected: $message, actual: $mapped->getMessage());
	}//end testAMessageMapsToItsException()

	/**
	 * An authorization denial without a message gets the default Dutch text.
	 *
	 * @return void
	 */
	public function testAnEmptyDenialGetsTheDefaultText(): void {
		$this->assertSame(
			expected: 'Geen toegang tot deze retour.',
			actual: (new PosRefundTransitionErrors())->map(e: $this->notAuthorized())->getMessage()
		);
	}//end testAnEmptyDenialGetsTheDefaultText()

	/**
	 * A throwable whose short class name is NotAuthorizedException and which has no message.
	 *
	 * @return \Throwable
	 */
	private function notAuthorized(): \Throwable {
		return new NotAuthorizedException();
	}//end notAuthorized()
}//end class

/**
 * Stand-in for the engine's authorization exception, matched by short name.
 */
class NotAuthorizedException extends RuntimeException {
}//end class
