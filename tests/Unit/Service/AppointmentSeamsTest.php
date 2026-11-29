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
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services, $missing, &$built, &$container): object {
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
						default => $this->createMock($id),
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
		$context   = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(2))->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new AppointmentSeams())->register($context);

		$this->assertSame([AvailabilityService::class, BookingService::class], array_keys($factories));

		$calendar  = $this->createMock(AppointmentCalendarLeafProvider::class);
		$container = $this->container([AppointmentCalendarLeafProvider::class => $calendar]);
		$this->assertInstanceOf(AvailabilityService::class, $factories[AvailabilityService::class]($container));
		$this->assertInstanceOf(BookingService::class, $factories[BookingService::class]($container));
	}//end testRegisterRegistersBothServicesWithAFactory()

	/**
	 * With every collaborator available, the booking service has all three attached and the availability service
	 * the same calendar leaf.
	 *
	 * @return void
	 */
	public function testBuiltServicesCarryEveryCollaborator(): void {
		$email    = $this->createMock(AppointmentEmailService::class);
		$calendar = $this->createMock(AppointmentCalendarLeafProvider::class);
		$payment  = $this->createMock(AppointmentPaymentProvider::class);

		$container = $this->container(
			[
				AppointmentEmailService::class => $email,
				AppointmentCalendarLeafProvider::class => $calendar,
				AppointmentPaymentProvider::class => $payment,
			]
		);

		$booking      = AppointmentSeams::bookingService(container: $container);
		$availability = $container->get(AvailabilityService::class);

		$this->assertSame($email, $this->seam($booking, 'emailProvider'));
		$this->assertSame($calendar, $this->seam($booking, 'calendarProvider'));
		$this->assertSame($payment, $this->seam($booking, 'paymentProvider'));
		$this->assertSame($calendar, $this->seam($availability, 'calendarProvider'));
		$this->assertSame($availability, $this->seam($booking, 'availabilityService'));
	}//end testBuiltServicesCarryEveryCollaborator()

	/**
	 * A collaborator that cannot be built leaves only its own seam null; the services are still built.
	 *
	 * @return void
	 */
	public function testAnUnavailableCollaboratorLeavesOnlyItsOwnSeamUnwired(): void {
		$email   = $this->createMock(AppointmentEmailService::class);
		$payment = $this->createMock(AppointmentPaymentProvider::class);

		$container = $this->container(
			[
				AppointmentEmailService::class => $email,
				AppointmentPaymentProvider::class => $payment,
			],
			[AppointmentCalendarLeafProvider::class]
		);

		$booking      = AppointmentSeams::bookingService(container: $container);
		$availability = $container->get(AvailabilityService::class);

		$this->assertSame($email, $this->seam($booking, 'emailProvider'));
		$this->assertNull($this->seam($booking, 'calendarProvider'));
		$this->assertSame($payment, $this->seam($booking, 'paymentProvider'));
		$this->assertNull($this->seam($availability, 'calendarProvider'));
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
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(\ArrayObject::class)->willReturn($items);

		$built = AppointmentSeams::build(container: $container, class: $probe::class);

		$this->assertSame($items, $built->items);
		$this->assertSame(7, $built->limit);
		$this->assertInstanceOf(\stdClass::class, AppointmentSeams::build(container: $container, class: \stdClass::class));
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

		$this->expectException(RuntimeException::class);
		AppointmentSeams::build(container: $this->createMock(ContainerInterface::class), class: $probe::class);
	}//end testBuildRefusesAnUnresolvableParameter()
}//end class
