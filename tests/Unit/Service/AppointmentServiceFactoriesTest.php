<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\AppointmentCalendarLeafProvider;
use OCA\Pipelinq\Service\AppointmentEmailService;
use OCA\Pipelinq\Service\AppointmentPaymentProvider;
use OCA\Pipelinq\Service\AppointmentServiceFactories;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\EligibilityService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The appointment services are built with their seams attached, each seam on its own.
 *
 * @covers \OCA\Pipelinq\Service\AppointmentServiceFactories
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class AppointmentServiceFactoriesTest extends TestCase {

	/**
	 * The services the factories read the seams from.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	protected function setUp(): void {
		parent::setUp();
		$this->services = [
			IAppConfig::class => $this->createMock(IAppConfig::class),
			ICacheFactory::class => $this->createMock(ICacheFactory::class),
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			ObjectServiceInterface::class => $this->createMock(ObjectServiceInterface::class),
			IUserSession::class => $this->createMock(IUserSession::class),
			EligibilityService::class => $this->createMock(EligibilityService::class),
			IJobList::class => $this->createMock(IJobList::class),
			AppointmentEmailService::class => $this->createMock(AppointmentEmailService::class),
			AppointmentCalendarLeafProvider::class => $this->createMock(AppointmentCalendarLeafProvider::class),
			AppointmentPaymentProvider::class => $this->createMock(AppointmentPaymentProvider::class),
		];
	}//end setUp()

	/**
	 * A container over the services, building AvailabilityService through its factory; anything else throws.
	 *
	 * @param array<int, string> $missing Services the container cannot build.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $missing = []): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($container, $missing): object {
				if (in_array($id, $missing, true) === true) {
					throw new RuntimeException('cannot build '.$id);
				}

				if ($id === AvailabilityService::class) {
					return AppointmentServiceFactories::availability(container: $container);
				}

				return $this->services[$id] ?? throw new RuntimeException('cannot build '.$id);
			}
		);
		return $container;
	}//end container()

	/**
	 * Read a private property.
	 *
	 * @param object $object The object.
	 * @param string $name   The property.
	 *
	 * @return mixed
	 */
	private static function read(object $object, string $name): mixed {
		return (new \ReflectionProperty($object, $name))->getValue($object);
	}//end read()

	/**
	 * Registration adds a factory for each service and builds nothing.
	 *
	 * @return void
	 */
	public function testRegisterAddsBothFactoriesAndBuildsNothing(): void {
		$factories = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		AppointmentServiceFactories::register(context: $context);

		$this->assertSame([AvailabilityService::class, BookingService::class], array_keys($factories));
		$this->assertInstanceOf(BookingService::class, $factories[BookingService::class]($this->container()));
		$this->assertInstanceOf(AvailabilityService::class, $factories[AvailabilityService::class]($this->container()));
	}//end testRegisterAddsBothFactoriesAndBuildsNothing()

	/**
	 * With every collaborator available, both services carry every seam, the calendar leaf shared.
	 *
	 * @return void
	 */
	public function testEverySeamIsAttached(): void {
		$booking = AppointmentServiceFactories::booking(container: $this->container());

		$calendar = $this->services[AppointmentCalendarLeafProvider::class];
		$this->assertSame($this->services[AppointmentEmailService::class], self::read($booking, 'emailProvider'));
		$this->assertSame($calendar, self::read($booking, 'calendarProvider'));
		$this->assertSame($this->services[AppointmentPaymentProvider::class], self::read($booking, 'paymentProvider'));
		$this->assertSame($calendar, self::read(self::read($booking, 'availabilityService'), 'calendarProvider'));
	}//end testEverySeamIsAttached()

	/**
	 * A collaborator that cannot be built leaves only its own seam null.
	 *
	 * @return void
	 */
	public function testAMissingCollaboratorLeavesOnlyItsOwnSeamNull(): void {
		$booking = AppointmentServiceFactories::booking(container: $this->container(missing: [AppointmentCalendarLeafProvider::class]));

		$this->assertSame($this->services[AppointmentEmailService::class], self::read($booking, 'emailProvider'));
		$this->assertNull(self::read($booking, 'calendarProvider'));
		$this->assertSame($this->services[AppointmentPaymentProvider::class], self::read($booking, 'paymentProvider'));
		$this->assertNull(self::read(self::read($booking, 'availabilityService'), 'calendarProvider'));
	}//end testAMissingCollaboratorLeavesOnlyItsOwnSeamNull()

	/**
	 * Without any seam collaborator the services are still built.
	 *
	 * @return void
	 */
	public function testNoSeamsStillBuildsTheServices(): void {
		$booking = AppointmentServiceFactories::booking(
			container: $this->container(missing: [AppointmentEmailService::class, AppointmentCalendarLeafProvider::class, AppointmentPaymentProvider::class])
		);

		$this->assertNull(self::read($booking, 'emailProvider'));
		$this->assertNull(self::read($booking, 'calendarProvider'));
		$this->assertNull(self::read($booking, 'paymentProvider'));
	}//end testNoSeamsStillBuildsTheServices()
}//end class
