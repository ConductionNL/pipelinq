<?php

/**
 * Coverage tests for AppointmentCalendarLeafProvider's degrade paths.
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
use OCA\Pipelinq\Service\AppointmentCalendarLeafProvider;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Degrade and fallback paths of the calendar-leaf bridge.
 */
#[CoversClass(\OCA\Pipelinq\Service\AppointmentCalendarLeafProvider::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingEventPush::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RequiredObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class AppointmentCalendarLeafProviderCoverageTest extends TestCase {

	/**
	 * Logger mock of the provider under test.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build a provider.
	 *
	 * @param callable|null         $find        Callback for ObjectService::find (id) => mixed.
	 * @param array<string, string> $config      App-config overrides.
	 * @param IUserManager|null     $userManager User manager.
	 * @param bool                  $urlThrows   Whether the URL generator throws.
	 * @param mixed                 $containerLeaf What the container returns for the leaf (Throwable = throw).
	 *
	 * @return AppointmentCalendarLeafProvider
	 */
	private function provider(
		?callable $find = null,
		array $config = [],
		?IUserManager $userManager = null,
		bool $urlThrows = false,
		mixed $containerLeaf = null,
	): AppointmentCalendarLeafProvider {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		if ($find !== null) {
			$objectService->method('find')->willReturnCallback(
				static fn (string|int $id) => $find((string)$id)
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $containerLeaf) {
				if ($id === 'OCA\\OpenRegister\\Service\\CalendarEventService') {
					if ($containerLeaf instanceof \Throwable) {
						throw $containerLeaf;
					}

					return $containerLeaf;
				}

				return $objectService;
			}
		);

		$values = array_merge(
			[
				'register' => '5',
				'booking_schema' => '7',
				'service_schema' => 'svc',
				'resource_schema' => 'res',
				'contact_schema' => 'contact',
			],
			$config
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		if ($userManager === null) {
			$userManager = $this->createMock(IUserManager::class);
			$userManager->method('get')->willReturn(null);
		}

		$urlGenerator = $this->createMock(IURLGenerator::class);
		if ($urlThrows === true) {
			$urlGenerator->method('getAbsoluteURL')->willThrowException(new RuntimeException('no route'));
		} else {
			$urlGenerator->method('getAbsoluteURL')->willReturnCallback(
				static fn (string $path): string => 'https://nc.test' . $path
			);
		}

		$this->logger = $this->createMock(LoggerInterface::class);

		return new AppointmentCalendarLeafProvider(
			container: $container,
			appConfig: $appConfig,
			userManager: $userManager,
			urlGenerator: $urlGenerator,
			logger: $this->logger,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end provider()

	/**
	 * Wrap a row as an ObjectEntity.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $row): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['@self']['id'] ?? ''));
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * A recording leaf with configurable failures.
	 *
	 * @param array<int, mixed> $events      Events returned by getEventsForObject.
	 * @param bool              $failGet     getEventsForObject throws.
	 * @param bool              $failCreate  createEvent throws.
	 * @param bool              $failUnlink  unlinkEventsForObject throws.
	 *
	 * @return object
	 */
	private function leaf(array $events = [], bool $failGet = false, bool $failCreate = false, bool $failUnlink = false): object {
		return new class($events, $failGet, $failCreate, $failUnlink) {
			/** @var array<int, array<int, mixed>> */
			public array $creates = [];

			/**
			 * @param array<int, mixed> $events     Canned events.
			 * @param bool              $failGet    Throw on get.
			 * @param bool              $failCreate Throw on create.
			 * @param bool              $failUnlink Throw on unlink.
			 */
			public function __construct(
				private array $events,
				private bool $failGet,
				private bool $failCreate,
				private bool $failUnlink,
			) {
			}

			/**
			 * @param string $uuid UUID.
			 *
			 * @return array<int, mixed>
			 */
			public function getEventsForObject(string $uuid): array {
				if ($this->failGet === true) {
					throw new RuntimeException('get failed');
				}

				return $this->events;
			}

			/**
			 * @param int    $register Register.
			 * @param int    $schema   Schema.
			 * @param string $uuid     UUID.
			 * @param string $title    Title.
			 * @param array  $data     Payload.
			 *
			 * @return void
			 */
			public function createEvent(int $register, int $schema, string $uuid, string $title, array $data): void {
				if ($this->failCreate === true) {
					throw new RuntimeException('create failed');
				}

				$this->creates[] = [$register, $schema, $uuid, $title, $data];
			}

			/**
			 * @param string $uuid UUID.
			 *
			 * @return void
			 */
			public function unlinkEventsForObject(string $uuid): void {
				if ($this->failUnlink === true) {
					throw new RuntimeException('unlink failed');
				}
			}
		};
	}//end leaf()

	/**
	 * A confirmed booking row.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function booking(array $extra = []): array {
		return array_merge(
			[
				'@self' => ['id' => 'b-1'],
				'status' => 'confirmed',
				'startAt' => '2026-06-15T10:00:00+02:00',
				'endAt' => '2026-06-15T10:30:00+02:00',
				'resourceAssignments' => [['resourceId' => 'res-1']],
			],
			$extra
		);
	}//end booking()

	/**
	 * Empty input short-circuits getBlockedTimes.
	 *
	 * @return void
	 */
	public function testGetBlockedTimesEmptyInputs(): void {
		$provider = $this->provider();
		$this->assertSame([], $provider->getBlockedTimes(resourceId: '', date: '2026-06-01'));
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: ''));
	}//end testGetBlockedTimesEmptyInputs()

	/**
	 * Unconfigured resource schema, a lookup failure and a missing leaf all give [].
	 *
	 * @return void
	 */
	public function testGetBlockedTimesDegrades(): void {
		$withSync = static fn (string $id) => self::entity(['@self' => ['id' => $id], 'calendarSyncId' => 'cal']);

		$provider = $this->provider(find: $withSync, config: ['resource_schema' => '']);
		$provider->setLeaf($this->leaf());
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));

		$provider = $this->provider(find: static fn (string $id) => throw new RuntimeException('db'));
		$provider->setLeaf($this->leaf());
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));

		// Container cannot produce the leaf: warning logged, empty list.
		$provider = $this->provider(find: $withSync, containerLeaf: new RuntimeException('no leaf'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: calendar leaf unavailable, skipping calendar sync');
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));
	}//end testGetBlockedTimesDegrades()

	/**
	 * A container answer that is not an object, or a leaf without the read method, gives [].
	 *
	 * @return void
	 */
	public function testGetBlockedTimesNonObjectOrIncapableLeaf(): void {
		$withSync = static fn (string $id) => self::entity(['@self' => ['id' => $id], 'calendarSyncId' => 'cal']);

		$provider = $this->provider(find: $withSync, containerLeaf: 'not-an-object');
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));

		$provider = $this->provider(find: $withSync, containerLeaf: new \stdClass());
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));
	}//end testGetBlockedTimesNonObjectOrIncapableLeaf()

	/**
	 * A failing leaf read is logged with the resource and date.
	 *
	 * @return void
	 */
	public function testGetBlockedTimesLeafReadFails(): void {
		$provider = $this->provider(find: static fn (string $id) => self::entity(['@self' => ['id' => $id], 'calendarSyncId' => 'cal']));
		$provider->setLeaf($this->leaf(failGet: true));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: calendar leaf getEventsForObject failed', ['resource' => 'r', 'date' => '2026-06-01']);
		$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01'));
	}//end testGetBlockedTimesLeafReadFails()

	/**
	 * Malformed and spanning events: dropped, or clamped to the day window.
	 *
	 * @return void
	 */
	public function testGetBlockedTimesFiltersAndClamps(): void {
		$events = [
			'not-an-array',
			['dtstart' => '', 'dtend' => '2026-06-01T10:00:00+00:00'],
			['dtstart' => 'garbage', 'dtend' => '2026-06-01T10:00:00+00:00'],
			['dtstart' => '2026-06-01T11:00:00+00:00', 'dtend' => '2026-06-01T10:00:00+00:00'],
			['dtstart' => '2026-05-31T08:00:00+00:00', 'dtend' => '2026-05-31T09:00:00+00:00'],
			['dtstart' => '2026-05-31T23:00:00+00:00', 'dtend' => '2026-06-01T00:00:00+00:00'],
			['startAt' => '2026-05-31T22:00:00+00:00', 'endAt' => '2026-06-01T02:00:00+00:00'],
			['dtstart' => '2026-06-01T23:00:00+00:00', 'dtend' => '2026-06-02T01:00:00+00:00'],
		];
		$provider = $this->provider(find: static fn (string $id) => self::entity(['@self' => ['id' => $id], 'calendarSyncId' => 'cal']));
		$provider->setLeaf($this->leaf(events: $events));

		$tz = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$blocks = $provider->getBlockedTimes(resourceId: 'r', date: '2026-06-01');
			$this->assertSame(
				[
					['startTime' => '00:00', 'endTime' => '02:00'],
					['startTime' => '23:00', 'endTime' => '00:00'],
				],
				$blocks
			);

			// An unparseable date yields no window at all.
			$this->assertSame([], $provider->getBlockedTimes(resourceId: 'r', date: 'not-a-date'));
		} finally {
			date_default_timezone_set($tz);
		}
	}//end testGetBlockedTimesFiltersAndClamps()

	/**
	 * pushBookingEvent no-ops on empty id, missing leaf, missing booking config and load failure.
	 *
	 * @return void
	 */
	public function testPushBookingEventNoOps(): void {
		$provider = $this->provider();
		$provider->pushBookingEvent(bookingId: '');

		// No leaf in the container.
		$provider = $this->provider(containerLeaf: new RuntimeException('no leaf'));
		$provider->pushBookingEvent(bookingId: 'b-1');

		// Booking schema unconfigured.
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => self::entity(self::booking()), config: ['booking_schema' => '']);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates);

		// Booking load throws: warning logged.
		$provider = $this->provider(find: static fn (string $id) => throw new RuntimeException('db'));
		$provider->setLeaf($leaf);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: booking load failed in calendar push', ['booking' => 'b-1']);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates);

		// Booking not found.
		$provider = $this->provider(find: static fn (string $id) => null);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates);
	}//end testPushBookingEventNoOps()

	/**
	 * Numeric register/schema ids are passed; summary falls back to the customer mirror name.
	 *
	 * @return void
	 */
	public function testPushUsesNumericIdsAndCustomerMirrorName(): void {
		$rows = [
			'b-1' => self::booking(['customerId' => 'cust-1', 'serviceId' => 'svc-1']),
			'svc-1' => ['@self' => ['id' => 'svc-1'], 'name' => 'Knippen'],
			'cust-1' => ['@self' => ['id' => 'cust-1'], 'displayName' => 'Jan Jansen'],
			'res-1' => ['@self' => ['id' => 'res-1']],
		];
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => isset($rows[$id]) ? self::entity($rows[$id]) : null);
		$provider->setLeaf($leaf);

		$provider->pushBookingEvent(bookingId: 'b-1');

		$this->assertCount(1, $leaf->creates);
		[$register, $schema, $uuid, $title, $data] = $leaf->creates[0];
		$this->assertSame(5, $register);
		$this->assertSame(7, $schema);
		$this->assertSame('b-1', $uuid);
		$this->assertSame('Jan Jansen – Knippen', $title);
		// Service without description: name used as detail.
		$this->assertSame("Knippen\n\nPipelinq: https://nc.test/index.php/apps/pipelinq/booking/b-1", $data['description']);
		$this->assertSame([], $data['attendees']);
	}//end testPushUsesNumericIdsAndCustomerMirrorName()

	/**
	 * Summary fallbacks: customer id when the mirror is absent / nameless; service only; generic label.
	 *
	 * @return void
	 */
	public function testSummaryFallbacks(): void {
		$cases = [
			// Mirror and service lookups throw -> customer id only.
			[['customerId' => 'cust-x', 'serviceId' => 'svc-gone'], [], 'cust-x'],
			// Mirror found but without any name -> customer id.
			[['customerId' => 'cust-1'], ['cust-1' => ['@self' => ['id' => 'cust-1']]], 'cust-1'],
			// Mirror name wins over displayName.
			[['customerId' => 'cust-1'], ['cust-1' => ['@self' => ['id' => 'cust-1'], 'name' => 'Piet', 'displayName' => 'X']], 'Piet'],
			// Only a service.
			[['serviceId' => 'svc-1'], ['svc-1' => ['@self' => ['id' => 'svc-1'], 'name' => 'Knippen']], 'Knippen'],
			// Neither.
			[[], [], 'Pipelinq booking'],
		];

		foreach ($cases as [$extra, $rows, $expected]) {
			$rows['b-1'] = self::booking($extra);
			$rows['res-1'] = ['@self' => ['id' => 'res-1']];
			$leaf = $this->leaf();
			$provider = $this->provider(
				find: static function (string $id) use ($rows) {
					if (isset($rows[$id]) === false) {
						throw new RuntimeException('miss');
					}

					return self::entity($rows[$id]);
				}
			);
			$provider->setLeaf($leaf);
			$provider->pushBookingEvent(bookingId: 'b-1');

			$this->assertCount(1, $leaf->creates);
			$this->assertSame($expected, $leaf->creates[0][3]);
		}
	}//end testSummaryFallbacks()

	/**
	 * Without contact or service schema config the mirror and service are skipped;
	 * non-numeric ids map to 0; an empty booking id gives an empty description.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemasAndNonNumericIds(): void {
		$rows = [
			'b-1' => self::booking(['@self' => [], 'customerId' => 'cust-1', 'serviceId' => 'svc-1']),
			'res-1' => ['@self' => ['id' => 'res-1']],
		];
		$leaf = $this->leaf();
		$provider = $this->provider(
			find: static fn (string $id) => isset($rows[$id]) ? self::entity($rows[$id]) : null,
			config: ['register' => 'pipelinq', 'booking_schema' => 'booking', 'contact_schema' => '', 'service_schema' => '']
		);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');

		$this->assertCount(1, $leaf->creates);
		[$register, $schema, , $title, $data] = $leaf->creates[0];
		$this->assertSame(0, $register);
		$this->assertSame(0, $schema);
		$this->assertSame('cust-1', $title);
		$this->assertSame('', $data['description']);
	}//end testUnconfiguredSchemasAndNonNumericIds()

	/**
	 * URL generator failure falls back to the relative deep-link.
	 *
	 * @return void
	 */
	public function testDeepLinkFallsBackWhenUrlGeneratorThrows(): void {
		$rows = ['b-1' => self::booking(), 'res-1' => ['@self' => ['id' => 'res-1']]];
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]), urlThrows: true);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');

		$this->assertSame('Pipelinq: /apps/pipelinq/booking/b-1', $leaf->creates[0][4]['description']);
	}//end testDeepLinkFallsBackWhenUrlGeneratorThrows()

	/**
	 * Resource assignments: non-arrays, blanks and duplicates are skipped; a missing
	 * resource is skipped; a non-array assignment list creates nothing.
	 *
	 * @return void
	 */
	public function testResourceAssignmentsFiltering(): void {
		$rows = [
			'b-1' => self::booking([
				'resourceAssignments' => ['junk', ['resourceId' => ''], ['resourceId' => 'res-1'], ['resourceId' => 'res-1'], ['resourceId' => 'gone'], ['resourceId' => 'res-2']],
			]),
			'res-1' => ['@self' => ['id' => 'res-1']],
			'res-2' => ['@self' => ['id' => 'res-2']],
		];
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => isset($rows[$id]) ? self::entity($rows[$id]) : null);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertCount(2, $leaf->creates);

		$rows['b-1'] = self::booking(['resourceAssignments' => 'res-1']);
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => isset($rows[$id]) ? self::entity($rows[$id]) : null);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates);
	}//end testResourceAssignmentsFiltering()

	/**
	 * Attendee resolution: user lookup throws, user without email.
	 *
	 * @return void
	 */
	public function testAttendeesDegrade(): void {
		$rows = ['b-1' => self::booking(), 'res-1' => ['@self' => ['id' => 'res-1'], 'userId' => 'sarah']];

		$throwing = $this->createMock(IUserManager::class);
		$throwing->method('get')->willThrowException(new RuntimeException('ldap'));
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]), userManager: $throwing);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates[0][4]['attendees']);

		// Unknown user.
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]));
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates[0][4]['attendees']);

		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn(null);
		$noMail = $this->createMock(IUserManager::class);
		$noMail->method('get')->willReturn($user);
		$leaf = $this->leaf();
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]), userManager: $noMail);
		$provider->setLeaf($leaf);
		$provider->pushBookingEvent(bookingId: 'b-1');
		$this->assertSame([], $leaf->creates[0][4]['attendees']);
	}//end testAttendeesDegrade()

	/**
	 * Failing unlink and create are logged and do not abort the push.
	 *
	 * @return void
	 */
	public function testLeafWriteFailuresAreLogged(): void {
		$rows = ['b-1' => self::booking(), 'res-1' => ['@self' => ['id' => 'res-1']]];
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]));
		$provider->setLeaf($this->leaf(failCreate: true, failUnlink: true));

		$messages = [];
		$this->logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);
		$provider->pushBookingEvent(bookingId: 'b-1');

		$this->assertSame(
			['Pipelinq: calendar leaf unlinkEventsForObject failed', 'Pipelinq: calendar leaf createEvent failed'],
			$messages
		);
	}//end testLeafWriteFailuresAreLogged()

	/**
	 * A leaf without createEvent stops after the first resource and logs once.
	 *
	 * @return void
	 */
	public function testLeafWithoutCreateEventStops(): void {
		$rows = [
			'b-1' => self::booking(['resourceAssignments' => [['resourceId' => 'res-1'], ['resourceId' => 'res-2']]]),
			'res-1' => ['@self' => ['id' => 'res-1']],
			'res-2' => ['@self' => ['id' => 'res-2']],
		];
		$provider = $this->provider(find: static fn (string $id) => self::entity($rows[$id]));
		$provider->setLeaf(new \stdClass());
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: calendar leaf missing createEvent method');
		$provider->pushBookingEvent(bookingId: 'b-1');
	}//end testLeafWithoutCreateEventStops()
}//end class
