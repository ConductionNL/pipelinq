<?php

/**
 * Coverage tests for ContractService.
 *
 * Covers the schema-declared transition refusal, the terminal-state fallback,
 * the unconfigured register guard and the save/loadAll OpenRegister paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\ContractService;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Coverage tests for ContractService.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContractService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ContractServiceCoverageTest extends TestCase {
	/**
	 * Temporary settings directories to remove.
	 *
	 * @var string[]
	 */
	private array $dirs = [];

	/**
	 * Remove the temporary settings directories.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->dirs as $dir) {
			@unlink($dir . '/pipelinq_register.json');
			@rmdir($dir);
		}
	}//end tearDown()

	/**
	 * Build a lifecycle graph over a register declaring the given salesContract lifecycle.
	 *
	 * @param array<string, mixed> $lifecycle The x-openregister-lifecycle annotation.
	 *
	 * @return SchemaLifecycleGraph
	 */
	private function graph(array $lifecycle): SchemaLifecycleGraph {
		$dir = sys_get_temp_dir() . '/pq-contract-' . bin2hex(random_bytes(4));
		mkdir($dir);
		$this->dirs[] = $dir;
		$register = [
			'components' => [
				'schemas' => [
					'salesContract' => ['configuration' => ['x-openregister-lifecycle' => $lifecycle]],
				],
			],
		];
		file_put_contents($dir . '/pipelinq_register.json', json_encode($register));
		return new SchemaLifecycleGraph($dir);
	}//end graph()

	/**
	 * Build the service.
	 *
	 * @param array<string, string> $config App config values by key.
	 * @param ContainerInterface|null $container The container.
	 * @param LoggerInterface|null $logger The logger.
	 * @param SchemaLifecycleGraph|null $graph The lifecycle graph.
	 *
	 * @return ContractService
	 */
	private function service(
		array $config = [],
		?ContainerInterface $container = null,
		?LoggerInterface $logger = null,
		?SchemaLifecycleGraph $graph = null,
	): ContractService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		return new ContractService(
			$appConfig,
			$container ?? $this->createMock(ContainerInterface::class),
			$logger ?? $this->createMock(LoggerInterface::class),
			$graph ?? $this->graph(['transitions' => []]),
		);
	}//end service()

	/**
	 * Container returning the given ObjectService.
	 *
	 * @param ObjectService $objectService The object service.
	 *
	 * @return ContainerInterface
	 */
	private function container(ObjectService $objectService): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		return $container;
	}//end container()

	/**
	 * An edge the schema graph does not declare is refused before save.
	 *
	 * @return void
	 */
	public function testUndeclaredEdgeIsRefused(): void {
		$graph = $this->graph(
			[
				'terminal' => ['churned'],
				'transitions' => ['activate' => ['from' => 'draft', 'to' => 'active']],
			]
		);
		$service = $this->service(graph: $graph);

		$service->assertTransitionAllowed(['status' => 'draft'], 'active');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Transition from "draft" to "cancelled" is not allowed.');
		$service->assertTransitionAllowed(['status' => 'draft', 'cancellationReason' => 'x'], 'cancelled');
	}//end testUndeclaredEdgeIsRefused()

	/**
	 * An empty terminal list falls back to the constant terminal states.
	 *
	 * @return void
	 */
	public function testEmptyTerminalFallsBackToConstant(): void {
		$service = $this->service(graph: $this->graph(['terminal' => [], 'transitions' => []]));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('terminal state "renewed"');
		$service->assertTransitionAllowed(['status' => 'renewed'], 'active');
	}//end testEmptyTerminalFallsBackToConstant()

	/**
	 * A schema-declared terminal list replaces the constant.
	 *
	 * @return void
	 */
	public function testDeclaredTerminalReplacesConstant(): void {
		$service = $this->service(graph: $this->graph(['final' => ['active'], 'transitions' => []]));

		// "renewed" is terminal only in the constant, so a lead-won renewal is not refused as terminal.
		$service->assertTransitionAllowed(['status' => 'expiring', 'renewalLeadOutcome' => 'won'], 'renewed');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('terminal state "active"');
		$service->assertTransitionAllowed(['status' => 'active'], 'draft');
	}//end testDeclaredTerminalReplacesConstant()

	/**
	 * Unconfigured register: warned, save returns null and loadAll returns [] without touching OR.
	 *
	 * @return void
	 */
	public function testUnconfiguredRefusesCalls(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(3))->method('warning');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$service = $this->service(['register' => 'r1'], $container, $logger);

		$this->assertSame(['r1', ''], $service->getRegisterAndSchema());
		$this->assertNull($service->save(['title' => 'x']));
	}//end testUnconfiguredRefusesCalls()

	/**
	 * loadAll with an unconfigured schema returns an empty list.
	 *
	 * @return void
	 */
	public function testLoadAllUnconfigured(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$this->assertSame([], $this->service([], $container)->loadAll());
	}//end testLoadAllUnconfigured()

	/**
	 * save serialises an entity and mirrors valuePerInterval into value.
	 *
	 * @return void
	 */
	public function testSaveSerialisesEntity(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'c1']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('saveObject')
			->with($this->callback(static fn (array $data): bool => $data['value'] === 120))
			->willReturn($entity);
		$service = $this->service(
			['register' => 'r1', 'contract_schema' => 's1'],
			$this->container($objectService)
		);

		$this->assertSame(['id' => 'c1'], $service->save(['valuePerInterval' => 120], 'c1'));
	}//end testSaveSerialisesEntity()

	/**
	 * A failing save is logged and returns null.
	 *
	 * @return void
	 */
	public function testSaveFailureReturnsNull(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('ContractService: save failed', ['error' => 'boom']);
		$service = $this->service(
			['register' => 'r1', 'contract_schema' => 's1'],
			$this->container($objectService),
			$logger
		);

		$this->assertNull($service->save(['title' => 'x']));
	}//end testSaveFailureReturnsNull()

	/**
	 * loadAll serialises entities, keeps arrays and skips anything else.
	 *
	 * @return void
	 */
	public function testLoadAllMapsRows(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'a']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'r1', 'schema' => 's1'], 'limit' => 10000])
			->willReturn([$entity, ['id' => 'b'], 'junk']);
		$service = $this->service(
			['register' => 'r1', 'contract_schema' => 's1'],
			$this->container($objectService)
		);

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $service->loadAll());
	}//end testLoadAllMapsRows()

	/**
	 * A failing loadAll is logged and returns [].
	 *
	 * @return void
	 */
	public function testLoadAllFailureReturnsEmpty(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ContractService: loadAll failed', ['error' => 'down']);
		$service = $this->service(
			['register' => 'r1', 'contract_schema' => 's1'],
			$this->container($objectService),
			$logger
		);

		$this->assertSame([], $service->loadAll());
	}//end testLoadAllFailureReturnsEmpty()
}//end class
