<?php

/**
 * Coverage tests for WalkInQueueService — the guard, failure and skip branches
 * the lifecycle tests do not reach.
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\WalkInQueueService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Coverage tests for WalkInQueueService.
 */
#[CoversClass(\OCA\Pipelinq\Service\WalkInQueueService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class WalkInQueueServiceCoverageTest extends TestCase {

	/**
	 * Default app-config values.
	 *
	 * @var array<string, string>
	 */
	private const CONFIG = [
		'register' => 'pipelinq',
		'walkInTicket_schema' => 'walkInTicket',
		'service_schema' => 'appointmentService',
		'resource_schema' => 'appointmentResource',
	];

	/**
	 * The logger mock of the last built service.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface $objects The object service mock.
	 * @param AvailabilityService|null $availability The availability mock.
	 * @param array<string, string> $config App-config overrides.
	 * @param string $throwOnKey App-config key whose read throws.
	 *
	 * @return WalkInQueueService
	 */
	private function build(
		ObjectServiceInterface $objects,
		?AvailabilityService $availability = null,
		array $config = [],
		string $throwOnKey = '',
	): WalkInQueueService {
		$values = array_merge(self::CONFIG, $config);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($values, $throwOnKey): string {
				if ($key === $throwOnKey) {
					throw new RuntimeException('config down');
				}

				return ($values[$key] ?? $default);
			}
		);

		$this->logger = $this->createMock(LoggerInterface::class);

		return new WalkInQueueService(
			appConfig: $appConfig,
			availabilityService: ($availability ?? $this->createMock(AvailabilityService::class)),
			logger: $this->logger,
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end build()

	/**
	 * Wrap a row as an ObjectEntity.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string $id The uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $row, string $id): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($id);
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * Today's ETA string for an HH:MM slot.
	 *
	 * @param string $hhmm The slot time.
	 *
	 * @return string
	 */
	private static function eta(string $hhmm): string {
		return gmdate('Y-m-d') . 'T' . $hhmm . ':00+00:00';
	}//end eta()

	/**
	 * An object service whose findAll answers by schema and whose find answers the service.
	 *
	 * @param array<string, array<int, mixed>> $bySchema Rows per schema.
	 * @param array<string, mixed>|null $service The service row, null for not found.
	 *
	 * @return ObjectServiceInterface&MockObject
	 */
	private function objects(array $bySchema, ?array $service = null): ObjectServiceInterface&MockObject {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config = []) use ($bySchema): array {
				return ($bySchema[$config['schema']] ?? []);
			}
		);
		$objects->method('find')->willReturn($service === null ? null : self::entity($service, 'svc-1'));
		return $objects;
	}//end objects()

	/**
	 * Customer id and phone are stored; the phone is cut to 32 characters.
	 *
	 * @return void
	 */
	public function testCreateTicketStoresCustomerIdAndTruncatedPhone(): void {
		$objects = $this->objects([]);
		$captured = null;
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured): ObjectEntityInterface {
				$captured = $payload;
				return self::entity([], 't-9');
			}
		);

		$uuid = $this->build($objects)->createTicket(
			['displayName' => 'Anna', 'customerId' => ' c-1 ', 'phone' => str_repeat('0', 40)]
		);

		$this->assertSame('t-9', $uuid);
		$this->assertSame('c-1', $captured['customerId']);
		$this->assertSame(32, strlen($captured['phone']));
		$this->assertArrayNotHasKey('serviceId', $captured);
	}//end testCreateTicketStoresCustomerIdAndTruncatedPhone()

	/**
	 * A save that comes back without an id is an error, not an empty uuid.
	 *
	 * @return void
	 */
	public function testCreateTicketThrowsWhenSaveReturnsNoId(): void {
		$objects = $this->objects([]);
		$objects->method('saveObject')->willReturn(self::entity([], ''));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('WalkInTicket save returned no id');
		$this->build($objects)->createTicket(['displayName' => 'Anna']);
	}//end testCreateTicketThrowsWhenSaveReturnsNoId()

	/**
	 * Unconfigured: the queue number falls back to 1 and the save is refused.
	 *
	 * @return void
	 */
	public function testCreateTicketWithoutConfiguredSchemaIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('WalkInTicket register/schema not configured');
		$this->build($objects, null, ['walkInTicket_schema' => ''])->createTicket(['displayName' => 'Anna']);
	}//end testCreateTicketWithoutConfiguredSchemaIsRefused()

	/**
	 * A service that resolves to nothing (find throws) leaves the ETA unset.
	 *
	 * @return void
	 */
	public function testCreateTicketWithUnloadableServiceLeavesEtaUnset(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('find')->willThrowException(new RuntimeException('down'));
		$captured = null;
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured): ObjectEntityInterface {
				$captured = $payload;
				return self::entity([], 't-1');
			}
		);

		$this->build($objects)->createTicket(['displayName' => 'Anna', 'serviceId' => 'svc-1']);

		$this->assertSame('svc-1', $captured['serviceId']);
		$this->assertArrayNotHasKey('estimatedReadyAt', $captured);
	}//end testCreateTicketWithUnloadableServiceLeavesEtaUnset()

	/**
	 * Data provider: service/resource/slot set-ups that yield no ETA.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, mixed>, 2: array<string, string>}>
	 */
	public static function noEtaProvider(): array {
		$active = ['@self' => ['id' => 'res-a'], 'type' => 'staff', 'status' => 'active'];
		return [
			'zero duration' => [['durationMinutes' => 0], [$active], []],
			'resource schema unconfigured' => [['durationMinutes' => 30], [$active], ['resource_schema' => '']],
			'not bookable' => [['durationMinutes' => 30], [['@self' => ['id' => 'r'], 'bookable' => false]], []],
			'inactive' => [['durationMinutes' => 30], [['@self' => ['id' => 'r'], 'status' => 'inactive']], []],
			'type mismatch' => [
				['durationMinutes' => 30, 'requiredResourceTypes' => ['room']],
				[$active],
				[],
			],
			'no slot' => [['durationMinutes' => 30], [$active], []],
		];
	}//end noEtaProvider()

	/**
	 * Every set-up without a usable candidate slot leaves the ETA unset.
	 *
	 * @param array<string, mixed> $service The service row.
	 * @param array<int, mixed> $resources The resource rows.
	 * @param array<string, string> $config App-config overrides.
	 *
	 * @return void
	 */
	#[DataProvider('noEtaProvider')]
	public function testCreateTicketLeavesEtaUnset(array $service, array $resources, array $config): void {
		$objects = $this->objects(['appointmentResource' => $resources], $service);
		$captured = null;
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured): ObjectEntityInterface {
				$captured = $payload;
				return self::entity([], 't-1');
			}
		);
		$availability = $this->createMock(AvailabilityService::class);
		$availability->method('computeAvailability')->willReturn([]);

		$this->build($objects, $availability, $config)->createTicket(['displayName' => 'A', 'serviceId' => 'svc-1']);

		$this->assertArrayNotHasKey('estimatedReadyAt', $captured);
	}//end testCreateTicketLeavesEtaUnset()

	/**
	 * A failing availability lookup for one resource is logged and skipped, an
	 * empty slot start is ignored, and a non-array requiredResourceTypes means
	 * "any type".
	 *
	 * @return void
	 */
	public function testEtaSkipsFailingResourceAndEmptySlot(): void {
		$resources = [
			['@self' => ['id' => 'res-bad'], 'type' => 'x'],
			['@self' => ['id' => 'res-ok'], 'type' => 'y'],
		];
		$objects = $this->objects(
			['appointmentResource' => $resources],
			['durationMinutes' => 15, 'requiredResourceTypes' => 'staff']
		);
		$captured = null;
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured): ObjectEntityInterface {
				$captured = $payload;
				return self::entity([], 't-1');
			}
		);
		$availability = $this->createMock(AvailabilityService::class);
		$availability->method('computeAvailability')->willReturnCallback(
			static function (string $resourceId): array {
				if ($resourceId === 'res-bad') {
					throw new RuntimeException('calendar down');
				}

				return [
					['startTime' => '', 'endTime' => '', 'durationMinutes' => 15],
					['startTime' => '14:00', 'endTime' => '14:15', 'durationMinutes' => 15],
				];
			}
		);

		$service = $this->build($objects, $availability);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: walk-in ETA availability lookup failed', ['service' => 'svc-1', 'resource' => 'res-bad']);

		$service->createTicket(['displayName' => 'A', 'serviceId' => 'svc-1']);

		$this->assertSame(self::eta('14:00'), $captured['estimatedReadyAt']);
	}//end testEtaSkipsFailingResourceAndEmptySlot()

	/**
	 * A failing resource listing means no candidates; an unparseable slot time no ETA.
	 *
	 * @return void
	 */
	public function testEtaUnsetOnResourceListFailureAndUnparseableSlot(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config = []): array {
				if ($config['schema'] === 'appointmentResource') {
					throw new RuntimeException('down');
				}

				return [];
			}
		);
		$objects->method('find')->willReturn(self::entity(['durationMinutes' => 15], 'svc-1'));
		$captured = null;
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured): ObjectEntityInterface {
				$captured = $payload;
				return self::entity([], 't-1');
			}
		);
		$this->build($objects)->createTicket(['displayName' => 'A', 'serviceId' => 'svc-1']);
		$this->assertArrayNotHasKey('estimatedReadyAt', $captured);

		$objects2 = $this->objects(['appointmentResource' => [['@self' => ['id' => 'r']]]], ['durationMinutes' => 15]);
		$captured2 = null;
		$objects2->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured2): ObjectEntityInterface {
				$captured2 = $payload;
				return self::entity([], 't-2');
			}
		);
		$availability = $this->createMock(AvailabilityService::class);
		$availability->method('computeAvailability')->willReturn([['startTime' => 'nope', 'endTime' => '', 'durationMinutes' => 15]]);
		$this->build($objects2, $availability)->createTicket(['displayName' => 'A', 'serviceId' => 'svc-1']);
		$this->assertArrayNotHasKey('estimatedReadyAt', $captured2);
	}//end testEtaUnsetOnResourceListFailureAndUnparseableSlot()

	/**
	 * The oldest waiting row without an id yields '' and nothing is saved.
	 *
	 * @return void
	 */
	public function testCallNextReturnsEmptyWhenFirstRowHasNoId(): void {
		$objects = $this->objects(['walkInTicket' => [['status' => 'waiting', 'arrivedAt' => '2026-01-01T09:00:00+00:00']]]);
		$objects->expects($this->never())->method('saveObject');

		$this->assertSame('', $this->build($objects)->callNext());
	}//end testCallNextReturnsEmptyWhenFirstRowHasNoId()

	/**
	 * Unconfigured schema or a failing lookup both read as an empty queue.
	 *
	 * @return void
	 */
	public function testCallNextOnUnconfiguredOrFailingQueue(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$this->assertSame('', $this->build($objects, null, ['register' => ''])->callNext());

		$failing = $this->createMock(ObjectServiceInterface::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('down'));
		$service = $this->build($failing);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: walk-in queue lookup failed', ['status' => 'waiting']);
		$this->assertSame('', $service->callNext());
	}//end testCallNextOnUnconfiguredOrFailingQueue()

	/**
	 * Rebalance skips rows without id, rows whose ETA cannot be computed, rows
	 * whose ETA is unchanged, and rows whose save fails; it updates the rest.
	 *
	 * @return void
	 */
	public function testRebalanceSkipsAndUpdates(): void {
		$tickets = [
			['status' => 'waiting', 'serviceId' => 'svc-1'],
			['@self' => ['id' => 't-same'], 'status' => 'waiting', 'serviceId' => 'svc-1', 'estimatedReadyAt' => self::eta('10:00')],
			['@self' => ['id' => 't-fail'], 'status' => 'waiting', 'serviceId' => 'svc-1'],
			['@self' => ['id' => 't-ok'], 'status' => 'waiting', 'serviceId' => 'svc-1', 'estimatedReadyAt' => self::eta('11:00')],
		];
		$objects = $this->objects(
			['walkInTicket' => $tickets, 'appointmentResource' => [['@self' => ['id' => 'r']]]],
			['durationMinutes' => 15]
		);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			static function (array $payload, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntityInterface {
				if ($options->uuid === 't-fail') {
					throw new RuntimeException('save down');
				}

				$saved[$options->uuid] = $payload;
				return self::entity([], (string)$options->uuid);
			}
		);
		$availability = $this->createMock(AvailabilityService::class);
		$availability->method('computeAvailability')->willReturn([['startTime' => '10:00', 'endTime' => '10:15', 'durationMinutes' => 15]]);

		$service = $this->build($objects, $availability);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: walk-in rebalance save failed', ['ticket' => 't-fail']);
		$this->logger->expects($this->once())->method('info')
			->with('Pipelinq: walk-in queue rebalanced', ['updated' => 1, 'total' => 4]);

		$this->assertSame(1, $service->rebalance());
		$this->assertSame(['t-ok'], array_keys($saved));
		$this->assertSame(self::eta('10:00'), $saved['t-ok']['estimatedReadyAt']);
	}//end testRebalanceSkipsAndUpdates()

	/**
	 * A ticket whose service has no derivable ETA is left alone.
	 *
	 * @return void
	 */
	public function testRebalanceLeavesTicketWithoutEta(): void {
		$objects = $this->objects(
			['walkInTicket' => [['@self' => ['id' => 't-1'], 'serviceId' => 'svc-1']]],
			['durationMinutes' => 0]
		);
		$objects->expects($this->never())->method('saveObject');

		$this->assertSame(0, $this->build($objects)->rebalance());
	}//end testRebalanceLeavesTicketWithoutEta()

	/**
	 * An ETA computation that throws is logged per ticket and skipped.
	 *
	 * @return void
	 */
	public function testRebalanceSwallowsEtaFailure(): void {
		$objects = $this->objects(['walkInTicket' => [['@self' => ['id' => 't-1'], 'serviceId' => 'svc-1']]]);
		$objects->expects($this->never())->method('saveObject');

		$service = $this->build($objects, null, [], 'service_schema');
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: walk-in rebalance ETA failed', ['ticket' => 't-1', 'service' => 'svc-1']);

		$this->assertSame(0, $service->rebalance());
	}//end testRebalanceSwallowsEtaFailure()

	/**
	 * An unknown current status is rejected as unknown, not as a bad transition.
	 *
	 * @return void
	 */
	public function testAssertTransitionRejectsUnknownStatus(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown WalkInTicket status: bogus');
		$this->build($this->createMock(ObjectServiceInterface::class))->assertTransitionAllowed('bogus', 'called');
	}//end testAssertTransitionRejectsUnknownStatus()

	/**
	 * An empty ticket id is rejected before any lookup.
	 *
	 * @return void
	 */
	public function testServeTicketRejectsEmptyId(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('ticketId must be a non-empty string');
		$this->build($objects)->serveTicket('');
	}//end testServeTicketRejectsEmptyId()

	/**
	 * Loading a ticket without configuration is refused.
	 *
	 * @return void
	 */
	public function testAbandonTicketUnconfigured(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('WalkInTicket register/schema not configured');
		$this->build($this->createMock(ObjectServiceInterface::class), null, ['walkInTicket_schema' => ''])
			->abandonTicket('t-1');
	}//end testAbandonTicketUnconfigured()

	/**
	 * A failing lookup is logged and rethrown wrapped.
	 *
	 * @return void
	 */
	public function testCallTicketLookupFailureIsWrapped(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$cause = new RuntimeException('down');
		$objects->method('find')->willThrowException($cause);
		$service = $this->build($objects);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: walk-in ticket load failed', ['ticket' => 't-1']);

		try {
			$service->callTicket('t-1');
			$this->fail('expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('WalkInTicket lookup failed', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testCallTicketLookupFailureIsWrapped()

	/**
	 * A ticket that is not found is reported by id.
	 *
	 * @return void
	 */
	public function testServeTicketNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('WalkInTicket t-404 not found');
		$this->build($objects)->serveTicket('t-404');
	}//end testServeTicketNotFound()
}//end class
