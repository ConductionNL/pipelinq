<?php

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\PartySlotDuration;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/appointment-booking/spec.md
 */
class PartySlotDurationTest extends TestCase {

	public function testOnePersonKeepsTheServiceDuration(): void {
		$this->assertSame(expected: 10, actual: (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 1));
	}

	public function testThreePersonsAddTwoExtraPersonBlocks(): void {
		$this->assertSame(expected: 30, actual: (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 3));
	}

	public function testTheMaximumIsStillAllowed(): void {
		$this->assertSame(expected: 50, actual: (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 5));
	}

	public function testTooManyPersonsAreRefusedWithTheMaximumInTheMessage(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('at most 5 persons');
		(new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 6);
	}

	public function testNoMaximumMeansNoLimit(): void {
		$this->assertSame(expected: 100, actual: (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 0], persons: 10));
	}

	public function testZeroPersonsAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 0);
	}

	public function testANegativeExtraPersonDurationNeverShortensTheSlot(): void {
		$this->assertSame(expected: 10, actual: (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => -5, 'maxPersons' => 5], persons: 3));
	}

	public function testAShortGapIsNotOfferedForThreePersonsButALongOneIs(): void {
		$minutes = (new PartySlotDuration())->minutes(service: ['durationMinutes' => 10, 'minutesPerExtraPerson' => 10, 'maxPersons' => 5], persons: 3);

		$this->assertSame(expected: [], actual: $this->slotsFor(open: '09:00', close: '09:20', minutes: $minutes));

		$slots = $this->slotsFor(open: '10:00', close: '11:00', minutes: $minutes);
		$this->assertSame(expected: '10:00', actual: $slots[0]['startTime']);
		$this->assertSame(expected: 30, actual: $slots[0]['durationMinutes']);
	}

	/**
	 * Free slots of a desk that works only between the two times on a Monday.
	 *
	 * @param string $open    Opening time as HH:MM.
	 * @param string $close   Closing time as HH:MM.
	 * @param int    $minutes The slot length asked for.
	 *
	 * @return array<int, array{startTime: string, endTime: string, durationMinutes: int}>
	 */
	private function slotsFor(string $open, string $close, int $minutes): array {
		$entity = new ObjectEntity();
		$entity->setUuid('desk-1');
		$entity->setObject([
			'@self' => ['id' => 'desk-1'],
			'name' => 'Desk 1',
			'type' => 'staff',
			'workingHours' => [['day' => 'monday', 'openTime' => $open, 'closeTime' => $close]],
			'vacations' => [],
		]);

		$objects = $this->createStub(type: ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->method('findAll')->willReturn([]);

		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				$values = [
					'register' => 'pipelinq',
					'resource_schema' => 'appointmentResource',
					'booking_schema' => 'appointmentBooking',
					'service_schema' => 'appointmentService',
					'availability_cache_schema' => 'availability-cache',
				];
				return ($values[$key] ?? $default);
			}
		);

		$service = new AvailabilityService(
			appConfig: $config,
			cacheFactory: $this->createStub(type: ICacheFactory::class),
			logger: $this->createStub(type: LoggerInterface::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $config),
		);

		return $service->computeAvailability(resourceId: 'desk-1', date: '2027-01-04', serviceDurationMinutes: $minutes);
	}
}
