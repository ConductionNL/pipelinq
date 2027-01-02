<?php

/**
 * Unit tests for the IsoDateTimes trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\IsoDateTimes;
use PHPUnit\Framework\TestCase;

/**
 * Only an instant is reshaped; empty and unparsable values stay as they are.
 */
class IsoDateTimesTest extends TestCase {

	/**
	 * Run the trait over a payload.
	 *
	 * @param array<string, mixed> $payload The fields.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function iso(array $payload): array {
		$subject = new class {
			use IsoDateTimes;

			/**
			 * Expose the trait.
			 *
			 * @param array<string, mixed> $payload The fields.
			 *
			 * @return array<string, mixed> The result.
			 */
			public function run(array $payload): array {
				return self::isoDateTimes(payload: $payload, fields: ['at', 'until']);
			}//end run()
		};
		return $subject->run(payload: $payload);
	}//end iso()

	/**
	 * A space-separated instant becomes ISO 8601; other properties are untouched.
	 *
	 * @return void
	 */
	public function testAnInstantBecomesIso(): void {
		$result = $this->iso(payload: ['at' => '2026-03-04 05:06:07', 'other' => '2026-03-04 05:06:07']);
		$this->assertMatchesRegularExpression(pattern: '/^2026-03-04T05:06:07[+-]\d{2}:\d{2}$/', string: $result['at']);
		$this->assertSame(expected: '2026-03-04 05:06:07', actual: $result['other']);
	}//end testAnInstantBecomesIso()

	/**
	 * An empty, unparsable or non-string value is left for schema validation.
	 *
	 * @return void
	 */
	public function testOtherValuesStay(): void {
		$payload = ['at' => '', 'until' => 'not a date'];
		$this->assertSame(expected: $payload, actual: $this->iso(payload: $payload));
		$this->assertSame(expected: ['at' => 5], actual: $this->iso(payload: ['at' => 5]));
	}//end testOtherValuesStay()
}//end class
