<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Marketing\BlastObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The marketing blast reads and writes its objects through OpenRegister, and says so when it cannot.
 *
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\BlastObjectStore::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\PointsRuleEngine::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\ForecastOverrideService::class)]
class BlastObjectStoreTest extends TestCase {

	private LoggerInterface $logger;

	/**
	 * A store over an object service (or none) and a configured register slug.
	 *
	 * @param object|null $objectService The OpenRegister object service; null when it is not installed.
	 * @param string      $register      The register slug the resolver finds.
	 *
	 * @return BlastObjectStore
	 */
	private function store(?object $objectService, string $register = 'blasts'): BlastObjectStore {
		$container = $this->createStub(ContainerInterface::class);
		if ($objectService === null) {
			$container->method('get')->willThrowException(new RuntimeException('no OpenRegister'));
		} else {
			$container->method('get')->willReturnCallback(
				static fn (string $id): object => $id === 'OCA\\OpenRegister\\Service\\ObjectService'
					? $objectService
					: throw new \LogicException('Unexpected service requested: '.$id)
			);
		}

		$resolver = $this->createMock(RegisterResolverServiceInterface::class);
		$resolver->method('resolve')->willReturn($register);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new BlastObjectStore($container, $this->logger, $resolver);
	}//end store()

	/**
	 * The register slug comes from the resolver, else the default `pipelinq`.
	 *
	 * @return void
	 */
	public function testTheTargetUsesTheConfiguredRegisterElseTheDefault(): void {
		$service = new class() {
		};

		$this->assertSame(['blasts', $service], $this->store($service)->objectTarget('blast'));
		$this->assertSame(['pipelinq', $service], $this->store($service, register: '')->objectTarget('blast'));
	}//end testTheTargetUsesTheConfiguredRegisterElseTheDefault()

	/**
	 * Without a schema, or without OpenRegister, there is no target, and the missing app is logged.
	 *
	 * @return void
	 */
	public function testThereIsNoTargetWithoutASchemaOrWithoutOpenRegister(): void {
		$this->assertNull($this->store(new class() {
		})->objectTarget(''));

		$store = $this->store(null);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('OpenRegister unavailable'));
		$this->assertNull($store->objectTarget('blast'));
	}//end testThereIsNoTargetWithoutASchemaOrWithoutOpenRegister()

	/**
	 * A save names the register, schema and uuid and returns the stored row as an array.
	 *
	 * @return void
	 */
	public function testASaveNamesTheRegisterSchemaAndUuidAndReturnsTheRow(): void {
		$service = new class() {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saved[] = ['object' => $object, 'options' => $options];
				return ['id' => 'b-1'] + $object;
			}
		};

		$row = $this->store($service)->save(['title' => 'Spring'], 'blast', 'b-1');

		$this->assertSame(['id' => 'b-1', 'title' => 'Spring'], $row);
		$this->assertSame('b-1', $service->saved[0]['options']->uuid);
		$this->assertSame(['blasts', 'blast'], [$service->saved[0]['options']->target->register, $service->saved[0]['options']->target->schema]);
	}//end testASaveNamesTheRegisterSchemaAndUuidAndReturnsTheRow()

	/**
	 * A failing save and a save with no target are null; the failure is logged.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsNullAndLogged(): void {
		$service = new class() {
			public function saveObject(array $object, ObjectSaveOptions $options): never {
				throw new RuntimeException('locked');
			}
		};
		$store = $this->store($service);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('save failed'), ['schema' => 'blast', 'exception' => 'locked']);

		$this->assertNull($store->save(['title' => 'x'], 'blast'));
		$this->assertNull($this->store(null)->save(['title' => 'x'], 'blast'));
	}//end testAFailedSaveIsNullAndLogged()

	/**
	 * A load returns the row as an array; missing, failing and untargeted loads are null.
	 *
	 * @return void
	 */
	public function testALoadReturnsTheRowAndEveryMissIsNull(): void {
		$service = new class() {
			public function find(string $id, mixed $options): ?array {
				if ($id === 'boom') {
					throw new RuntimeException('gone');
				}

				return ($id === 'b-1') ? ['id' => 'b-1'] : null;
			}
		};
		$store = $this->store($service);

		$this->assertSame(['id' => 'b-1'], $store->load('b-1', 'blast'));
		$this->assertNull($store->load('b-2', 'blast'));
		$this->assertNull($store->load('boom', 'blast'));
		$this->assertNull($this->store(null)->load('b-1', 'blast'));
	}//end testALoadReturnsTheRowAndEveryMissIsNull()

	/**
	 * Rows come back as arrays; a failing read is empty and logged with the caller's context.
	 *
	 * @return void
	 */
	public function testFindRowsReturnsArraysAndAFailureIsEmptyAndLogged(): void {
		$service = new class() {
			public function findAll(array $config): array {
				if (($config['fail'] ?? false) === true) {
					throw new RuntimeException('timeout');
				}

				return [['id' => 'a'], ['id' => 'b']];
			}
		};
		$store = $this->store($service);
		$this->logger->expects($this->once())->method('warning')->with('reading failed', ['blast' => 'b-1', 'exception' => 'timeout']);

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $store->findRows($service, [], 'reading failed', ['blast' => 'b-1']));
		$this->assertSame([], $store->findRows($service, ['fail' => true], 'reading failed', ['blast' => 'b-1']));
	}//end testFindRowsReturnsArraysAndAFailureIsEmptyAndLogged()
}//end class
