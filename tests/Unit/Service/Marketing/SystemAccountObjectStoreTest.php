<?php

/**
 * SystemAccountObjectStore: register-scoped object access as the system account, access checks on.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use OCA\Pipelinq\Service\Marketing\SystemAccountObjectStore;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionParameter;

/**
 * Every OpenRegister call runs inside SystemServiceAccount::runAsSystem and
 * passes `_rbac: true`, so the register's grants to the system account decide.
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\SystemAccountObjectStore::class)]
#[CoversClass(\OCA\Pipelinq\Service\Marketing\ListObjectStore::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class SystemAccountObjectStoreTest extends TestCase {

	/**
	 * The mocked ObjectService.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * Whether a call is running as the system account right now.
	 *
	 * @var boolean
	 */
	private bool $asSystem = false;

	/**
	 * The `_rbac` and system-account state each OpenRegister call saw, by method.
	 *
	 * @var array<int, array{method: string, rbac: mixed, multitenancy: mixed, asSystem: bool}>
	 */
	private array $calls = [];

	/**
	 * The saved contact.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('c-1');
		$entity->setObject(['name' => 'Jane']);

		return $entity;
	}//end entity()

	/**
	 * Build the store under test.
	 *
	 * @return SystemAccountObjectStore
	 */
	private function store(): SystemAccountObjectStore {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		foreach (['find' => null, 'findAll' => [['name' => 'Jane']], 'saveObject' => self::entity(), 'deleteObject' => true] as $method => $result) {
			$this->objects->method($method)->willReturnCallback(
				function (...$args) use ($method, $result) {
					$names = array_map(
						static fn (ReflectionParameter $parameter): string => $parameter->getName(),
						(new ReflectionMethod(ObjectService::class, $method))->getParameters()
					);
					$args = array_combine(array_slice($names, 0, count($args)), $args);
					$this->calls[] = [
						'method' => $method,
						'rbac' => ($args['_rbac'] ?? null),
						'multitenancy' => ($args['_multitenancy'] ?? null),
						'asSystem' => $this->asSystem,
					];
					return $result;
				}
			);
		}

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);

		$account = $this->createMock(originalClassName: SystemServiceAccount::class);
		$account->method('runAsSystem')->willReturnCallback(
			function (callable $operation) {
				$this->asSystem = true;
				try {
					return $operation();
				} finally {
					$this->asSystem = false;
				}
			}
		);

		return new SystemAccountObjectStore(
			container: $container,
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
			account: $account
		);
	}//end store()

	/**
	 * Find, findAll, save and delete each run as the system account with access checks on.
	 *
	 * @return void
	 */
	public function testEveryCallRunsAsTheSystemAccountWithAccessChecksOn(): void {
		$store = $this->store();

		$this->assertNull(actual: $store->find(schemaSlug: 'contact', id: 'c-1'));
		$this->assertSame(expected: 'Jane', actual: $store->findAll(schemaSlug: 'contact', filters: ['name' => 'Jane'])[0]['name']);
		$this->assertSame(expected: 'Jane', actual: ($store->save(schemaSlug: 'contact', payload: ['name' => 'Jane'])['name'] ?? null));
		$this->assertTrue(condition: $store->delete(schemaSlug: 'contact', id: 'c-1'));

		$this->assertSame(expected: ['find', 'findAll', 'saveObject', 'deleteObject'], actual: array_column($this->calls, 'method'));
		foreach ($this->calls as $call) {
			$this->assertTrue(condition: $call['rbac'], message: $call['method'].' must pass _rbac: true');
			$this->assertFalse(condition: $call['multitenancy'], message: $call['method'].' keeps _multitenancy off');
			$this->assertTrue(condition: $call['asSystem'], message: $call['method'].' must run as the system account');
		}

		$this->assertFalse(condition: $this->asSystem, message: 'the previous user is restored after each call');
	}//end testEveryCallRunsAsTheSystemAccountWithAccessChecksOn()

	/**
	 * The intakes depend on the contract this store fulfils.
	 *
	 * @return void
	 */
	public function testFulfilsTheSystemStoreContract(): void {
		$this->assertInstanceOf(expected: SystemObjectStoreInterface::class, actual: $this->store());
	}//end testFulfilsTheSystemStoreContract()
}//end class
