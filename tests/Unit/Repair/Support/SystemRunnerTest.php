<?php

/**
 * Behavioural tests for the SystemRunner trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair\Support;

use OCA\Pipelinq\Repair\Support\SystemRunner;
use PHPUnit\Framework\TestCase;

/**
 * The operation runs through runAsSystem() when the service has it.
 *
 * @covers \OCA\Pipelinq\Repair\Support\SystemRunner
 */
class SystemRunnerTest extends TestCase {

	/**
	 * @return void
	 */
	public function testBehaviour(): void {
		$host = new class {
			use SystemRunner;

			/**
			 * @param string $method  The private method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};

		$ran = [];
		$plain = new \stdClass();
		$host->call('execAsSystem', $plain, static function () use (&$ran): void {
			$ran[] = 'direct';
		});
		$this->assertSame(expected: ['direct'], actual: $ran);

		$system = new class {
			/**
			 * The callers seen through runAsSystem.
			 *
			 * @var array<int, string>
			 */
			public array $seen = [];

			/**
			 * @param callable $operation The operation.
			 * @return void
			 */
			public function runAsSystem(callable $operation): void {
				$this->seen[] = 'system';
				$operation();
			}
		};
		$host->call('execAsSystem', $system, static function () use (&$ran): void {
			$ran[] = 'op';
		});
		$this->assertSame(expected: ['system'], actual: $system->seen);
		$this->assertSame(expected: ['direct', 'op'], actual: $ran);
	}//end testBehaviour()
}//end class
