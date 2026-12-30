<?php

/**
 * Unit tests for ObjectEventSilence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ObjectEventSilence;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Whether OpenRegister withholds the object events of a write.
 */
#[CoversClass(\OCA\Pipelinq\Service\ObjectEventSilence::class)]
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
		(new ReflectionProperty(ObjectEventSilence::class, 'contextClass'))->setValue($silence, PreContractScopeStandIn::class);

		return $silence;
	}//end silence()

	/**
	 * A mapper without the dispatch gate is not supported, and never silent.
	 *
	 * @return void
	 */
	public function testAMapperWithoutTheGateIsNeverSilent(): void {
		$silence = $this->silence(mapperClass: \stdClass::class);

		PreContractScopeStandIn::run(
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

		PreContractScopeStandIn::run(
			function () use ($silence): void {
				$this->assertTrue($silence->isActive());
			}
		);
		$this->assertFalse($silence->isActive());
	}//end testWithTheGateTheScopeDecides()
	/**
	 * With the contract in the container, the contract's scope decides.
	 *
	 * @return void
	 */
	public function testTheContractFromTheContainerDecides(): void {
		$scope = new class implements \OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface {
			public bool $active = false;

			public function run(callable $operation) {
				return $operation();
			}

			public function suspend(callable $operation) {
				return $operation();
			}

			public function assertSystem(string $what, callable $operation) {
				return $operation();
			}

			public function isActive(): bool {
				return $this->active;
			}
		};

		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturn($scope);

		$silence = new ObjectEventSilence(container: $container);
		(new ReflectionProperty(ObjectEventSilence::class, 'mapperClass'))->setValue($silence, GatedMapperStandIn::class);
		(new ReflectionProperty(ObjectEventSilence::class, 'contextClass'))->setValue($silence, PreContractScopeStandIn::class);

		$this->assertTrue($silence->isSupported());
		$this->assertFalse($silence->isActive());

		$scope->active = true;
		$this->assertTrue($silence->isActive());
	}//end testTheContractFromTheContainerDecides()

	/**
	 * An object from the container that is not the contract is not asked.
	 *
	 * @return void
	 */
	public function testAnObjectThatIsNotTheContractIsIgnored(): void {
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$silence = new ObjectEventSilence(container: $container);
		(new ReflectionProperty(ObjectEventSilence::class, 'mapperClass'))->setValue($silence, GatedMapperStandIn::class);
		(new ReflectionProperty(ObjectEventSilence::class, 'contextClass'))->setValue($silence, PreContractScopeStandIn::class);

		$this->assertFalse($silence->isActive());
		PreContractScopeStandIn::run(
			function () use ($silence): void {
				$this->assertTrue($silence->isActive(), 'the pre-contract scope answered instead');
			}
		);
	}//end testAnObjectThatIsNotTheContractIsIgnored()

	/**
	 * A container that cannot resolve the contract falls back to the pre-contract class.
	 *
	 * @return void
	 */
	public function testAContainerWithoutTheContractFallsBackToThePreContractScope(): void {
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->willThrowException(new class extends \RuntimeException implements \Psr\Container\NotFoundExceptionInterface {
		});

		$silence = new ObjectEventSilence(container: $container);
		(new ReflectionProperty(ObjectEventSilence::class, 'mapperClass'))->setValue($silence, GatedMapperStandIn::class);
		(new ReflectionProperty(ObjectEventSilence::class, 'contextClass'))->setValue($silence, PreContractScopeStandIn::class);

		$this->assertFalse($silence->isActive());
		PreContractScopeStandIn::run(
			function () use ($silence): void {
				$this->assertTrue($silence->isActive());
			}
		);
	}//end testAContainerWithoutTheContractFallsBackToThePreContractScope()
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

/**
 * Stand-in for OpenRegister's pre-contract system-scope marker (static isActive/run).
 */
class PreContractScopeStandIn {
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

namespace OCA\OpenRegister\Kernel\Contracts;

if (interface_exists(SystemOperationContextInterface::class) === false) {
	/**
	 * Stand-in for OpenRegister's system-scope contract (the part pipelinq reads).
	 */
	interface SystemOperationContextInterface {
		public function run(callable $operation);

		public function suspend(callable $operation);

		public function assertSystem(string $what, callable $operation);

		/**
		 * @return bool Whether a system scope is active.
		 */
		public function isActive(): bool;
	}
}
