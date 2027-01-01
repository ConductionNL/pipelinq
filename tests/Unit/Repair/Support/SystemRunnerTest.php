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
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * The operation runs through runAsSystem() when the service has it.
 */
#[CoversTrait(\OCA\Pipelinq\Repair\Support\SystemRunner::class)]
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
			 * @return void
			 */
			public function call(string $method, mixed ...$args): void {
				$this->$method(...$args);
			}
		};

		$calls = [];
		$host->call('execAsSystem', new \stdClass(), static function () use (&$calls): void {
			$calls[] = 'direct';
		});
		$this->assertSame(['direct'], $calls, 'Without runAsSystem() the operation runs directly.');

		$system = new class {
			/**
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * @param callable $operation The operation.
			 * @return void
			 */
			public function runAsSystem(callable $operation): void {
				$this->calls[] = 'system';
				$operation();
			}
		};
		$calls = [];
		$host->call('execAsSystem', $system, static function () use (&$calls): void {
			$calls[] = 'op';
		});
		$this->assertSame(['system'], $system->calls, 'The operation is handed to runAsSystem().');
		$this->assertSame(['op'], $calls, 'runAsSystem() runs the operation once.');
	}//end testBehaviour()
}//end class
