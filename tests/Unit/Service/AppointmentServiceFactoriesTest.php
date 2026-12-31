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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The appointment services are built with their seams attached, each seam on its own.
 *
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\AppointmentServiceFactories::class)]
#[CoversClass(\OCA\Pipelinq\Service\AppointmentSeams::class)]
#[UsesClass(\OCA\Pipelinq\Service\AvailabilityService::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class AppointmentServiceFactoriesTest extends TestCase {

	/**
	 * The services the factories read the seams from.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	/**
	 * The collaborators every factory can build.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->services = [
			IAppConfig::class => $this->createMock(originalClassName: IAppConfig::class),
			RegisterResolverServiceInterface::class => $this->createMock(originalClassName: RegisterResolverServiceInterface::class),
			ICacheFactory::class => $this->createMock(originalClassName: ICacheFactory::class),
			LoggerInterface::class => $this->createMock(originalClassName: LoggerInterface::class),
			ObjectServiceInterface::class => $this->createMock(originalClassName: ObjectServiceInterface::class),
			IUserSession::class => $this->createMock(originalClassName: IUserSession::class),
			EligibilityService::class => $this->createMock(originalClassName: EligibilityService::class),
			IJobList::class => $this->createMock(originalClassName: IJobList::class),
			AppointmentEmailService::class => $this->createMock(originalClassName: AppointmentEmailService::class),
			AppointmentCalendarLeafProvider::class => $this->createMock(originalClassName: AppointmentCalendarLeafProvider::class),
			AppointmentPaymentProvider::class => $this->createMock(originalClassName: AppointmentPaymentProvider::class),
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
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($container, $missing): object {
				if (in_array(needle: $id, haystack: $missing, strict: true) === true) {
					throw new RuntimeException('cannot build '.$id);
				}

				if ($id === AvailabilityService::class) {
					return (new AppointmentServiceFactories())->availability(container: $container);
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
		return (new \ReflectionProperty(class: $object, property: $name))->getValue(object: $object);
	}//end read()

	/**
	 * Registration adds a factory for each service and builds nothing.
	 *
	 * @return void
	 */
	public function testRegisterAddsBothFactoriesAndBuildsNothing(): void {
		$factories = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new AppointmentServiceFactories())->register(context: $context);

		$this->assertSame(expected: [AvailabilityService::class, BookingService::class], actual: array_keys(array: $factories));
		$this->assertInstanceOf(expected: BookingService::class, actual: $factories[BookingService::class]($this->container()));
		$this->assertInstanceOf(expected: AvailabilityService::class, actual: $factories[AvailabilityService::class]($this->container()));
	}//end testRegisterAddsBothFactoriesAndBuildsNothing()

	/**
	 * With every collaborator available, both services carry every seam, the calendar leaf shared.
	 *
	 * @return void
	 */
	public function testEverySeamIsAttached(): void {
		$booking = (new AppointmentServiceFactories())->booking(container: $this->container());

		$calendar = $this->services[AppointmentCalendarLeafProvider::class];
		$this->assertSame(expected: $this->services[AppointmentEmailService::class], actual: self::read(object: $booking, name: 'emailProvider'));
		$this->assertSame(expected: $calendar, actual: self::read(object: $booking, name: 'calendarProvider'));
		$this->assertSame(expected: $this->services[AppointmentPaymentProvider::class], actual: self::read(object: $booking, name: 'paymentProvider'));
		$availability = self::read(object: $booking, name: 'availabilityService');
		$this->assertSame(expected: $calendar, actual: self::read(object: $availability, name: 'calendarProvider'));
	}//end testEverySeamIsAttached()

	/**
	 * A collaborator that cannot be built leaves only its own seam null.
	 *
	 * @return void
	 */
	public function testAMissingCollaboratorLeavesOnlyItsOwnSeamNull(): void {
		$booking = (new AppointmentServiceFactories())->booking(container: $this->container(missing: [AppointmentCalendarLeafProvider::class]));

		$this->assertSame(expected: $this->services[AppointmentEmailService::class], actual: self::read(object: $booking, name: 'emailProvider'));
		$this->assertNull(actual: self::read(object: $booking, name: 'calendarProvider'));
		$this->assertSame(expected: $this->services[AppointmentPaymentProvider::class], actual: self::read(object: $booking, name: 'paymentProvider'));
		$this->assertNull(actual: self::read(object: self::read(object: $booking, name: 'availabilityService'), name: 'calendarProvider'));
	}//end testAMissingCollaboratorLeavesOnlyItsOwnSeamNull()

	/**
	 * Without any seam collaborator the services are still built.
	 *
	 * @return void
	 */
	public function testNoSeamsStillBuildsTheServices(): void {
		$booking = (new AppointmentServiceFactories())->booking(
			container: $this->container(missing: [AppointmentEmailService::class, AppointmentCalendarLeafProvider::class, AppointmentPaymentProvider::class])
		);

		$this->assertNull(actual: self::read(object: $booking, name: 'emailProvider'));
		$this->assertNull(actual: self::read(object: $booking, name: 'calendarProvider'));
		$this->assertNull(actual: self::read(object: $booking, name: 'paymentProvider'));
	}//end testNoSeamsStillBuildsTheServices()
}//end class
