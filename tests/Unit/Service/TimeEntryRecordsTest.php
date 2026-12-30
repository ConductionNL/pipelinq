<?php

/**
 * Pipelinq TimeEntryRecordsTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\TimeEntryRecords;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An in-memory OpenRegister object service for the records tests.
 */
class TimeEntryRecordsFakeObjectService {

	/**
	 * The stored objects by schema, then id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Whether every call throws.
	 *
	 * @var boolean
	 */
	public bool $failing = false;

	/**
	 * Find one object.
	 *
	 * @param string             $id      The object id.
	 * @param ObjectFindOptions $options The register and schema.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $id, ObjectFindOptions $options): ?array {
		if ($this->failing === true) {
			throw new \RuntimeException('find failed');
		}

		return ($this->store[$options->schema][$id] ?? null);
	}//end find()

	/**
	 * Find every object of the filtered schema.
	 *
	 * @param array<string, mixed> $config The filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findAll(array $config): array {
		if ($this->failing === true) {
			throw new \RuntimeException('findAll failed');
		}

		return array_values($this->store[(string)$config['filters']['schema']] ?? []);
	}//end findAll()

	/**
	 * Save one object.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param ObjectSaveOptions    $options The target and uuid.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options): array {
		if ($this->failing === true) {
			throw new \RuntimeException('save failed');
		}

		$this->store[$options->target->schema][$options->uuid] = $object;
		return $object;
	}//end saveObject()
}//end class

/**
 * The client lookup and the time entry write-back of a billing handoff.
 *
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\TimeEntryRecords::class)]
#[UsesClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\OptionalPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class TimeEntryRecordsTest extends TestCase {

	/**
	 * The object service behind the container.
	 *
	 * @var TimeEntryRecordsFakeObjectService
	 */
	private TimeEntryRecordsFakeObjectService $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the fake store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = new TimeEntryRecordsFakeObjectService();
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Records over the fake store, or over a container that cannot resolve it.
	 *
	 * @param bool   $available Whether the container resolves the object service.
	 * @param string $register  The configured register ('' for none).
	 *
	 * @return TimeEntryRecords
	 */
	private function records(bool $available = true, string $register = 'reg'): TimeEntryRecords {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'timeEntry_schema' => 'timeEntry',
				'client_schema' => 'client',
				default => $default,
			}
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($available): object {
				if ($available === false) {
					throw new Exception('no object service');
				}

				return $this->objects;
			}
		);
		$resolver = $this->createMock(originalClassName: RegisterResolverServiceInterface::class);
		$resolver->method('resolve')->willReturn($register);

		return new TimeEntryRecords(appConfig: $config, container: $container, logger: $this->logger, registerResolver: $resolver);
	}//end records()

	/**
	 * A time entry is saved under its id in the time entry schema.
	 *
	 * @return void
	 */
	public function testAnEntryIsPersistedUnderItsId(): void {
		$this->records()->persistEntry(entry: ['id' => 'e-1', 'billingSyncStatus' => 'synced']);

		self::assertSame(expected: ['id' => 'e-1', 'billingSyncStatus' => 'synced'], actual: $this->objects->store['timeEntry']['e-1']);
	}//end testAnEntryIsPersistedUnderItsId()

	/**
	 * An entry without an id, or without a register or object service, is not saved.
	 *
	 * @return void
	 */
	public function testNothingIsPersistedWithoutIdRegisterOrService(): void {
		$this->records()->persistEntry(entry: ['billingSyncStatus' => 'synced']);
		$this->records(register: '')->persistEntry(entry: ['id' => 'e-1']);
		$this->records(available: false)->persistEntry(entry: ['id' => 'e-1']);

		self::assertSame(expected: [], actual: $this->objects->store);
	}//end testNothingIsPersistedWithoutIdRegisterOrService()

	/**
	 * A failing save is logged and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLogged(): void {
		$this->objects->failing = true;
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'failed to persist'),
			['exception' => 'save failed', 'uuid' => 'e-1']
		);

		$this->records()->persistEntry(entry: ['id' => 'e-1']);
	}//end testAFailingSaveIsLogged()

	/**
	 * A client is returned as data, and an unknown or unreadable one as null.
	 *
	 * @return void
	 */
	public function testAClientIsFetchedAsData(): void {
		$this->objects->store['client']['c-1'] = ['id' => 'c-1', 'name' => 'Acme'];

		$records = $this->records();
		self::assertSame(expected: ['id' => 'c-1', 'name' => 'Acme'], actual: $records->fetchClient(clientId: 'c-1'));
		self::assertNull(actual: $records->fetchClient(clientId: 'c-2'));
		self::assertNull(actual: $records->fetchClient(clientId: ''));
		self::assertNull(actual: $this->records(available: false)->fetchClient(clientId: 'c-1'));

		$this->objects->failing = true;
		self::assertNull(actual: $records->fetchClient(clientId: 'c-1'));
	}//end testAClientIsFetchedAsData()

	/**
	 * Every time entry row is read, and a failing read is logged with the given message.
	 *
	 * @return void
	 */
	public function testTheRowsAreReadAndAFailingReadIsLogged(): void {
		$this->objects->store['timeEntry'] = ['e-1' => ['id' => 'e-1'], 'e-2' => ['id' => 'e-2']];
		$records = $this->records();
		self::assertSame(expected: [['id' => 'e-1'], ['id' => 'e-2']], actual: $records->readRows(failureMessage: 'read failed'));
		self::assertNull(actual: $this->records(register: '')->readRows(failureMessage: 'read failed'));

		$this->objects->failing = true;
		$this->logger->expects($this->once())->method('warning')->with('read failed', ['exception' => 'findAll failed']);
		self::assertNull(actual: $records->readRows(failureMessage: 'read failed'));
	}//end testTheRowsAreReadAndAFailingReadIsLogged()
}//end class
