<?php

/**
 * ContractSystemStore: saving and successor lookup as the system.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ContractService;
use OCA\Pipelinq\Service\ContractSystemStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The store against a scripted object service.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContractSystemStore::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ContractSystemStoreTest extends TestCase {

	/**
	 * The object service the container hands out.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Build the scripted object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = new class {
			/**
			 * Saved payloads.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * Whether saveObject throws.
			 *
			 * @var bool
			 */
			public bool $fail = false;

			/**
			 * The access flags of every save.
			 *
			 * @var array<int, array{rbac: bool, multitenancy: bool}>
			 */
			public array $flags = [];

			/**
			 * Rows findAll returns.
			 *
			 * @var list<mixed>
			 */
			public array $rows = [];

			/**
			 * Save an object.
			 *
			 * @param array<string, mixed> $data          Payload.
			 * @param mixed                $options       Save options.
			 * @param bool                 $_rbac         RBAC flag.
			 * @param bool                 $_multitenancy Multitenancy flag.
			 *
			 * @return mixed
			 */
			public function saveObject(array $data, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				if ($this->fail === true) {
					throw new RuntimeException('database gone');
				}

				$this->saved[] = $data;
				$this->flags[] = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return new class ($data) {
					/**
					 * Constructor.
					 *
					 * @param array<string, mixed> $data The row.
					 */
					public function __construct(private array $data) {
					}//end __construct()

					/**
					 * The row as an array.
					 *
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data + ['uuid' => 'saved-1'];
					}//end jsonSerialize()
				};
			}//end saveObject()

			/**
			 * Find rows.
			 *
			 * @param array<string, mixed> $config        Query.
			 * @param bool                 $_rbac         RBAC flag.
			 * @param bool                 $_multitenancy Multitenancy flag.
			 *
			 * @return list<mixed>
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->rows;
			}//end findAll()
		};
	}//end setUp()

	/**
	 * The store with the given register and schema.
	 *
	 * @param LoggerInterface|null $logger   The logger.
	 * @param string               $register The register id.
	 *
	 * @return ContractSystemStore
	 */
	private function store(?LoggerInterface $logger = null, string $register = 'r'): ContractSystemStore {
		$contracts = $this->createMock(ContractService::class);
		$contracts->method('getRegisterAndSchema')->willReturn([$register, 's']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);

		return new ContractSystemStore($contracts, $container, $logger ?? $this->createMock(LoggerInterface::class));
	}//end store()

	/**
	 * Without a register nothing is saved.
	 *
	 * @return void
	 */
	public function testWithoutARegisterNothingIsSaved(): void {
		$this->assertNull($this->store(register: '')->save(data: ['title' => 'x']));
		$this->assertSame([], $this->objects->saved);
	}//end testWithoutARegisterNothingIsSaved()

	/**
	 * A saved entity comes back serialised, with the interval value mirrored, written as the system.
	 *
	 * @return void
	 */
	public function testASavedEntityIsSerialised(): void {
		$saved = $this->store()->save(data: ['valuePerInterval' => 25]);

		$this->assertSame(['valuePerInterval' => 25, 'value' => 25, 'uuid' => 'saved-1'], $saved);
		$this->assertSame([['rbac' => false, 'multitenancy' => false]], $this->objects->flags);
	}//end testASavedEntityIsSerialised()

	/**
	 * A failing save is logged and returns null.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLogged(): void {
		$this->objects->fail = true;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('ContractSystemStore: save failed', ['error' => 'database gone']);

		$this->assertNull($this->store(logger: $logger)->save(data: ['title' => 'x']));
	}//end testAFailingSaveIsLogged()

	/**
	 * A successor is found among plain-array rows only on an exact reference.
	 *
	 * @return void
	 */
	public function testASuccessorIsMatchedExactly(): void {
		$this->objects->rows = [['predecessorContractRef' => 'other'], ['predecessorContractRef' => 'c-1']];
		$this->assertTrue($this->store()->hasSuccessor(predecessorId: 'c-1'));
		$this->assertFalse($this->store()->hasSuccessor(predecessorId: 'c-2'));
	}//end testASuccessorIsMatchedExactly()
}//end class
