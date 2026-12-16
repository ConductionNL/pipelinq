<?php

/**
 * Unit tests for ObjectEventSilence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\Pipelinq\Service\ObjectEventSilence;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Whether OpenRegister withholds the object events of a write.
 *
 * @covers \OCA\Pipelinq\Service\ObjectEventSilence
 */
class ObjectEventSilenceTest extends TestCase {

	/**
	 * A silence whose mapper is the given class.
	 *
	 * @param string $mapperClass The mapper class name.
	 *
	 * @return ObjectEventSilence
	 */
	private function silence(string $mapperClass): ObjectEventSilence {
		$silence = new ObjectEventSilence();
		(new ReflectionProperty(ObjectEventSilence::class, 'mapperClass'))->setValue($silence, $mapperClass);

		return $silence;
	}//end silence()

	/**
	 * A mapper without the dispatch gate is not supported, and never silent.
	 *
	 * @return void
	 */
	public function testAMapperWithoutTheGateIsNeverSilent(): void {
		$silence = $this->silence(mapperClass: \stdClass::class);

		SystemOperationContext::run(
			function () use ($silence): void {
				$this->assertFalse($silence->isSupported());
				$this->assertFalse($silence->isActive());
			}
		);
	}//end testAMapperWithoutTheGateIsNeverSilent()

	/**
	 * With the gate, the answer follows OpenRegister's system scope.
	 *
	 * @return void
	 */
	public function testWithTheGateTheScopeDecides(): void {
		$silence = $this->silence(mapperClass: GatedMapperStandIn::class);

		$this->assertTrue($silence->isSupported());
		$this->assertFalse($silence->isActive());

		SystemOperationContext::run(
			function () use ($silence): void {
				$this->assertTrue($silence->isActive());
			}
		);
		$this->assertFalse($silence->isActive());
	}//end testWithTheGateTheScopeDecides()
}//end class

/**
 * A mapper carrying the (private) dispatch gate.
 */
class GatedMapperStandIn {
	/**
	 * The gate; private methods count for method_exists().
	 *
	 * @return bool
	 */
	private function suppressLifecycleEvents(): bool {
		return true;
	}//end suppressLifecycleEvents()
}//end class

namespace OCA\OpenRegister\Service;

if (class_exists(SystemOperationContext::class) === false) {
	/**
	 * Stand-in for OpenRegister's system-scope marker.
	 */
	class SystemOperationContext {
		/**
		 * Whether a system scope is active.
		 *
		 * @var bool
		 */
		public static bool $active = false;

		/**
		 * @return bool Whether a system scope is active.
		 */
		public static function isActive(): bool {
			return self::$active;
		}

		/**
		 * Run a callable inside the scope, like OpenRegister's run().
		 *
		 * @param callable $operation The operation to execute.
		 *
		 * @return mixed Whatever the callable returns.
		 */
		public static function run(callable $operation) {
			$before       = self::$active;
			self::$active = true;

			try {
				return $operation();
			} finally {
				self::$active = $before;
			}
		}
	}
}
