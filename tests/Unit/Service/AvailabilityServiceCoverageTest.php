<?php

/**
 * Coverage tests for AvailabilityService guard and degrade paths.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Guard and degrade paths of AvailabilityService.
 */
#[CoversClass(\OCA\Pipelinq\Service\AvailabilityService::class)]
#[UsesClass(\OCA\Pipelinq\Service\AvailabilityCacheScope::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ConfiguredRegisterId::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class AvailabilityServiceCoverageTest extends TestCase {

	/**
	 * ObjectService mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Cache factory mock.
	 *
	 * @var ICacheFactory&MockObject
	 */
	private ICacheFactory $cacheFactory;

	/**
	 * Build the service.
	 *
	 * @param array<string, string> $config App-config overrides.
	 *
	 * @return AvailabilityService
	 */
	private function service(array $config = []): AvailabilityService {
		$values = array_merge(
			[
				'register' => 'pipelinq',
				'resource_schema' => 'resource',
				'booking_schema' => 'booking',
				'service_schema' => 'service',
				'availability_cache_schema' => 'cache',
			],
			$config
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);

		return new AvailabilityService(
			appConfig: $appConfig,
			cacheFactory: $this->cacheFactory,
			logger: $this->logger,
			objectService: $this->objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end service()

	/**
	 * Wrap a row as an ObjectEntity.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $row): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['id'] ?? ''));
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * A resource open all day on every weekday name and on an unnamed day.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function resource(array $extra = []): array {
		return array_merge(
			[
				'id' => 'res-1',
				'workingHours' => [
					['day' => 'monday', 'openTime' => '09:00', 'closeTime' => '11:00'],
					['openTime' => '09:00', 'closeTime' => '10:00'],
				],
			],
			$extra
		);
	}//end resource()

	/**
	 * Invalid arguments return no slots.
	 *
	 * @return void
	 */
	public function testComputeAvailabilityGuards(): void {
		$service = $this->service();
		$this->assertSame([], $service->computeAvailability(resourceId: '', date: '2026-06-01', serviceDurationMinutes: 30));
		$this->assertSame([], $service->computeAvailability(resourceId: 'r', date: '', serviceDurationMinutes: 30));
		$this->assertSame([], $service->computeAvailability(resourceId: 'r', date: '2026-06-01', serviceDurationMinutes: 0));

		// Resource not found: no working hours, no slots.
		$this->objects->method('find')->willReturn(null);
		$this->assertSame([], $service->computeAvailability(resourceId: 'r', date: '2026-06-01', serviceDurationMinutes: 30));
		$this->assertSame([], $service->alignToSlots(startTime: '09:00', endTime: '10:00', intervalMinutes: 0));
	}//end testComputeAvailabilityGuards()

	/**
	 * The L1 cache answers a resource without asking OpenRegister.
	 *
	 * @return void
	 */
	public function testResourceComesFromL1Cache(): void {
		$service = $this->service();
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('get')->with('res:res-1')->willReturn(self::resource());
		$this->cacheFactory->method('createLocal')->willReturn($cache);
		$this->objects->expects($this->never())->method('find');

		$this->assertSame(['openTime' => '09:00', 'closeTime' => '11:00'], $service->getWorkingHours(resourceId: 'res-1', weekDay: 'Monday'));
	}//end testResourceComesFromL1Cache()

	/**
	 * A failing cache factory and a failing resource lookup are logged and give no hours.
	 *
	 * @return void
	 */
	public function testResourceLoadDegrades(): void {
		$service = $this->service();
		$this->cacheFactory->method('createLocal')->willThrowException(new RuntimeException('no apcu'));
		$this->objects->method('find')->willThrowException(new RuntimeException('db'));

		$messages = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->assertNull($service->getWorkingHours(resourceId: 'res-1', weekDay: 'monday'));
		$this->assertSame(['Pipelinq: availability L1 cache unavailable', 'Pipelinq: resource load failed'], $messages);
	}//end testResourceLoadDegrades()

	/**
	 * Booking buffers past midnight clamp to 24:00; a failing service lookup gives no buffers;
	 * an unconfigured service schema gives no buffers.
	 *
	 * @return void
	 */
	public function testBookingBlocksBuffersAndClamps(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturnCallback(
			static function (string|int $id) {
				if ($id === 'svc-buf') {
					return self::entity(['id' => 'svc-buf', 'bufferBeforeMinutes' => 30, 'bufferAfterMinutes' => 60]);
				}

				throw new RuntimeException('miss');
			}
		);
		$this->objects->method('findAll')->willReturn([
			// Ends after the day: end clamps to 24:00 (+ buffer still 24:00).
			['startAt' => '2026-06-01T23:00:00', 'endAt' => '2026-06-02T01:00:00', 'serviceId' => 'svc-buf'],
			// Service lookup fails: no buffer.
			['startAt' => '2026-06-01T10:00:00', 'endAt' => '2026-06-01T11:00:00', 'serviceId' => 'svc-gone'],
			// Starts before the day: the before-buffer clamps to 00:00.
			['startAt' => '2026-05-31T23:30:00', 'endAt' => '2026-06-01T00:30:00', 'serviceId' => 'svc-buf'],
		]);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$tz = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$this->assertSame(
				[['startMin' => 1350, 'endMin' => 1440], ['startMin' => 600, 'endMin' => 660], ['startMin' => 0, 'endMin' => 90]],
				$service->getBlockedTimes(resourceId: 'res-x', date: '2026-06-01')
			);
			$this->assertContains(['Pipelinq: service lookup failed', ['service' => 'svc-gone']], $warnings);

			$service = $this->service(config: ['service_schema' => '']);
			$this->objects->method('find')->willReturn(null);
			$this->objects->method('findAll')->willReturn([
				['startAt' => '2026-06-01T10:00:00', 'endAt' => '2026-06-01T11:00:00', 'serviceId' => 'svc-buf'],
			]);
			$this->assertSame([['startMin' => 600, 'endMin' => 660]], $service->getBlockedTimes(resourceId: 'res-x', date: '2026-06-01'));
		} finally {
			date_default_timezone_set($tz);
		}
	}//end testBookingBlocksBuffersAndClamps()

	/**
	 * An unparseable date: the weekday is '' (the unnamed working-hours row), and a booking
	 * whose times cannot be placed on that day collapses to an empty block.
	 *
	 * @return void
	 */
	public function testUnparseableDateAndTimes(): void {
		$service = $this->service();
		$this->objects->method('find')->willReturn(self::entity(self::resource()));
		$this->objects->method('findAll')->willReturn([
			['startAt' => '2026-01-01T10:00:00', 'endAt' => 'z'],
			['startAt' => '!!', 'endAt' => 'zz'],
		]);

		$slots = $service->computeAvailability(resourceId: 'res-1', date: 'garbage', serviceDurationMinutes: 30);
		$this->assertSame(
			[
				['startTime' => '09:00', 'endTime' => '09:30', 'durationMinutes' => 30],
				['startTime' => '09:15', 'endTime' => '09:45', 'durationMinutes' => 30],
				['startTime' => '09:30', 'endTime' => '10:00', 'durationMinutes' => 30],
			],
			$slots
		);

		// Out-of-range clock times count as midnight: no aligned slots.
		$this->assertSame([], $service->alignToSlots(startTime: '25:00', endTime: '09:99', intervalMinutes: 15));
	}//end testUnparseableDateAndTimes()

	/**
	 * invalidateCache: no entry, an entry without id, and a failing delete.
	 *
	 * @return void
	 */
	public function testInvalidateCache(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willReturnOnConsecutiveCalls([], [['date' => 'x']], [['id' => 'c-1']]);
		$this->objects->expects($this->once())->method('deleteObject')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: availability cache invalidation failed', ['resource' => 'r', 'date' => 'd']);

		$service->invalidateCache(resourceId: 'r', date: 'd');
		$service->invalidateCache(resourceId: 'r', date: 'd');
		$service->invalidateCache(resourceId: 'r', date: 'd');
	}//end testInvalidateCache()

	/**
	 * invalidateResource refuses an empty id and skips rows without id; a failing findAll deletes nothing.
	 *
	 * @return void
	 */
	public function testInvalidateResource(): void {
		$service = $this->service();
		$this->assertSame(0, $service->invalidateResource(resourceId: ''));

		$this->objects->method('findAll')->willReturnOnConsecutiveCalls(
			[['resourceId' => 'r'], ['id' => 'c-1']],
			$this->throwException(new RuntimeException('down'))
		);
		$this->objects->expects($this->once())->method('deleteObject');
		$this->assertSame(1, $service->invalidateResource(resourceId: 'r'));

		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: availability lookup failed', ['schema' => 'cache', 'exception' => 'down']);
		$this->assertSame(0, $service->invalidateResource(resourceId: 'r'));
	}//end testInvalidateResource()

	/**
	 * invalidateForResourceTypes filters by type and refuses without schema or register.
	 *
	 * @return void
	 */
	public function testInvalidateForResourceTypes(): void {
		$service = $this->service();
		$filters = [];
		$this->objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$filters): array {
				$filters[] = $config['filters'];
				if ($config['filters']['schema'] === 'resource') {
					return [['id' => 'staff-1', 'type' => 'staff'], ['id' => 'room-1', 'type' => 'room']];
				}

				return [['id' => 'cache-' . $config['filters']['resourceId']]];
			}
		);
		$this->objects->expects($this->once())->method('deleteObject');

		$this->assertSame(1, $service->invalidateForResourceTypes(resourceTypes: ['staff', '', 7]));
		$this->assertSame('staff-1', $filters[1]['resourceId']);

		$this->assertSame(0, $this->service(config: ['resource_schema' => ''])->invalidateForResourceTypes(resourceTypes: []));
		$service = $this->service(config: ['register' => '']);
		$this->objects->expects($this->never())->method('findAll');
		$this->assertSame(0, $service->invalidateForResourceTypes(resourceTypes: []));
	}//end testInvalidateForResourceTypes()

	/**
	 * A cached snapshot normalises its free blocks: non-array blocks and rows are dropped.
	 *
	 * @return void
	 */
	public function testCachedSnapshotNormalisesBlocks(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willReturnOnConsecutiveCalls(
			[['id' => 'c', 'freeBlocks' => 'junk', 'expiresAt' => '2999-01-01T00:00:00Z']],
			[['id' => 'c', 'freeBlocks' => ['junk', ['startTime' => '09:00']], 'generatedAt' => 'g']]
		);

		$first = $service->getOrComputeCache(resourceId: 'r', date: '2026-06-01');
		$this->assertSame([], $first['freeBlocks']);
		$this->assertFalse($first['stale']);

		$second = $service->getOrComputeCache(resourceId: 'r', date: '2026-06-01');
		$this->assertSame([['startTime' => '09:00', 'endTime' => '', 'durationMinutes' => 0]], $second['freeBlocks']);
		$this->assertSame('g', $second['generatedAt']);
		$this->assertTrue($second['stale']);
	}//end testCachedSnapshotNormalisesBlocks()
}//end class
