<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AppointmentCalendarLeafProvider;
use OCA\Pipelinq\Service\AppointmentEmailService;
use OCA\Pipelinq\Service\AppointmentPaymentProvider;
use OCA\Pipelinq\Service\AppointmentSeams;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\BookingService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * The booking services get their email, calendar and payment collaborators
 * when they are first built (not at boot), each collaborator in its own try.
 *
 * @covers \OCA\Pipelinq\Service\AppointmentSeams
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class AppointmentSeamsTest extends TestCase {

	/**
	 * A container answering the given services, and a mock of any other
	 * interface or class it is asked for unless that id is listed as missing.
	 *
	 * @param array<string, object> $services Services by id.
	 * @param array<int, string>    $missing  Ids that cannot be built.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services, array $missing = []): ContainerInterface {
		$built     = [];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: function (string $id) use ($services, $missing, &$built, &$container): object {
				if (in_array($id, $missing, true) === true) {
					throw new RuntimeException('cannot build '.$id);
				}

				if (isset($services[$id]) === true) {
					return $services[$id];
				}

				// Shared, as the app container is: the availability service the
				// booking service is built with is the one the container hands out.
				if (isset($built[$id]) === false) {
					$built[$id] = match ($id) {
						AvailabilityService::class => AppointmentSeams::availabilityService(container: $container),
						default => $this->createMock(originalClassName: $id),
					};
				}

				return $built[$id];
			}
		);
		return $container;
	}//end container()

	/**
	 * Read a private seam property.
	 *
	 * @param object $service  The service.
	 * @param string $property The property name.
	 *
	 * @return mixed
	 */
	private function seam(object $service, string $property): mixed {
		return (new ReflectionProperty($service, $property))->getValue($service);
	}//end seam()

	/**
	 * Register replaces the autowired booking services with factories, availability first.
	 *
	 * @return void
	 */
	public function testRegisterRegistersBothServicesWithAFactory(): void {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->exactly(count: 2))->method('registerService')->willReturnCallback(
			callback: static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new AppointmentSeams())->register($context);

		$this->assertSame(expected: [AvailabilityService::class, BookingService::class], actual: array_keys($factories));

		$calendar  = $this->createMock(originalClassName: AppointmentCalendarLeafProvider::class);
		$container = $this->container(services: [AppointmentCalendarLeafProvider::class => $calendar]);
		$this->assertInstanceOf(expected: AvailabilityService::class, actual: $factories[AvailabilityService::class]($container));
		$this->assertInstanceOf(expected: BookingService::class, actual: $factories[BookingService::class]($container));
	}//end testRegisterRegistersBothServicesWithAFactory()

	/**
	 * With every collaborator available, the booking service has all three attached and the availability service
	 * the same calendar leaf.
	 *
	 * @return void
	 */
	public function testBuiltServicesCarryEveryCollaborator(): void {
		$email    = $this->createMock(originalClassName: AppointmentEmailService::class);
		$calendar = $this->createMock(originalClassName: AppointmentCalendarLeafProvider::class);
		$payment  = $this->createMock(originalClassName: AppointmentPaymentProvider::class);

		$container = $this->container(
			services: [
				AppointmentEmailService::class => $email,
				AppointmentCalendarLeafProvider::class => $calendar,
				AppointmentPaymentProvider::class => $payment,
			]
		);

		$booking      = AppointmentSeams::bookingService(container: $container);
		$availability = $container->get(AvailabilityService::class);

		$this->assertSame(expected: $email, actual: $this->seam(service: $booking, property: 'emailProvider'));
		$this->assertSame(expected: $calendar, actual: $this->seam(service: $booking, property: 'calendarProvider'));
		$this->assertSame(expected: $payment, actual: $this->seam(service: $booking, property: 'paymentProvider'));
		$this->assertSame(expected: $calendar, actual: $this->seam(service: $availability, property: 'calendarProvider'));
		$this->assertSame(expected: $availability, actual: $this->seam(service: $booking, property: 'availabilityService'));
	}//end testBuiltServicesCarryEveryCollaborator()

	/**
	 * A collaborator that cannot be built leaves only its own seam null; the services are still built.
	 *
	 * @return void
	 */
	public function testAnUnavailableCollaboratorLeavesOnlyItsOwnSeamUnwired(): void {
		$email   = $this->createMock(originalClassName: AppointmentEmailService::class);
		$payment = $this->createMock(originalClassName: AppointmentPaymentProvider::class);

		$container = $this->container(
			services: [
				AppointmentEmailService::class => $email,
				AppointmentPaymentProvider::class => $payment,
			],
			missing: [AppointmentCalendarLeafProvider::class]
		);

		$booking      = AppointmentSeams::bookingService(container: $container);
		$availability = $container->get(AvailabilityService::class);

		$this->assertSame(expected: $email, actual: $this->seam(service: $booking, property: 'emailProvider'));
		$this->assertNull(actual: $this->seam(service: $booking, property: 'calendarProvider'));
		$this->assertSame(expected: $payment, actual: $this->seam(service: $booking, property: 'paymentProvider'));
		$this->assertNull(actual: $this->seam(service: $availability, property: 'calendarProvider'));
	}//end testAnUnavailableCollaboratorLeavesOnlyItsOwnSeamUnwired()

	/**
	 * Build resolves class-typed parameters from the container, takes defaults otherwise, and builds a class without
	 * a constructor.
	 *
	 * @return void
	 */
	public function testBuildResolvesTypedParametersAndTakesDefaults(): void {
		$probe = new class (new \ArrayObject()) {
			/**
			 * Constructor.
			 *
			 * @param \ArrayObject $items A class-typed dependency.
			 * @param int          $limit A scalar with a default.
			 */
			public function __construct(public \ArrayObject $items, public int $limit = 7) {
			}
		};

		$items     = new \ArrayObject([1]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(\ArrayObject::class)->willReturn(value: $items);

		$built = AppointmentSeams::build(container: $container, class: $probe::class);

		$this->assertSame(expected: $items, actual: $built->items);
		$this->assertSame(expected: 7, actual: $built->limit);
		$this->assertInstanceOf(expected: \stdClass::class, actual: AppointmentSeams::build(container: $container, class: \stdClass::class));
	}//end testBuildResolvesTypedParametersAndTakesDefaults()

	/**
	 * Build refuses a parameter it cannot resolve: no class type and no default.
	 *
	 * @return void
	 */
	public function testBuildRefusesAnUnresolvableParameter(): void {
		$probe = new class ('x') {
			/**
			 * Constructor.
			 *
			 * @param string $name A scalar without a default.
			 */
			public function __construct(public string $name) {
			}
		};

		$this->expectException(exception: RuntimeException::class);
		AppointmentSeams::build(container: $this->createMock(originalClassName: ContainerInterface::class), class: $probe::class);
	}//end testBuildRefusesAnUnresolvableParameter()
}//end class
