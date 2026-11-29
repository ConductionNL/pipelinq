<?php

/**
 * Pipelinq appointment seams
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;
use Throwable;

/**
 * Attaches the appointment collaborators to BookingService and
 * AvailabilityService when those services are first built.
 *
 * Both services take their email, calendar and payment collaborators through
 * setters, so the lifecycle code never depends on a transport. They used to be
 * attached in boot(), which built both services, the three collaborators and
 * OpenRegister's object service on EVERY Nextcloud request (core pages and
 * every other app's API calls included) only to call those setters. The
 * services are now registered with a factory that builds them as the container
 * would and attaches the collaborators right then, so a request that never asks
 * for a booking service pays nothing.
 *
 * Each collaborator is attached inside its OWN try: a container that cannot
 * build the calendar provider still leaves the email and payment seams
 * attached. A seam that fails to wire stays null and the documented
 * degradation applies: bookings still transition, the fee is still recorded,
 * nothing is transported.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class AppointmentSeams {
	/**
	 * Register BookingService and AvailabilityService with factories that
	 * attach their collaborators on first resolve.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			AvailabilityService::class,
			static function (ContainerInterface $container): AvailabilityService {
				return self::availabilityService(container: $container);
			}
		);
		$context->registerService(
			BookingService::class,
			static function (ContainerInterface $container): BookingService {
				return self::bookingService(container: $container);
			}
		);
	}//end register()

	/**
	 * Build AvailabilityService with the calendar leaf attached (member 10:
	 * leaf-synced staff VEVENTs are merged into slot computation).
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return AvailabilityService
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function availabilityService(ContainerInterface $container): AvailabilityService {
		$service = self::build(container: $container, class: AvailabilityService::class);
		self::attach(
			container: $container,
			seams: [
				static function (ContainerInterface $container) use ($service): void {
					$service->setCalendarProvider(provider: $container->get(AppointmentCalendarLeafProvider::class));
				},
			]
		);
		return $service;
	}//end availabilityService()

	/**
	 * Build BookingService with its three collaborators attached: confirmation
	 * email (member 07), the calendar leaf a confirmed booking is pushed back to
	 * (member 10, REQ-APT-018) and the no-show / late-cancellation fee transport
	 * (member 08).
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return BookingService
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function bookingService(ContainerInterface $container): BookingService {
		$service = self::build(container: $container, class: BookingService::class);
		self::attach(
			container: $container,
			seams: [
				static function (ContainerInterface $container) use ($service): void {
					$service->setEmailProvider(provider: $container->get(AppointmentEmailService::class));
				},
				static function (ContainerInterface $container) use ($service): void {
					$service->setCalendarProvider(provider: $container->get(AppointmentCalendarLeafProvider::class));
				},
				static function (ContainerInterface $container) use ($service): void {
					$service->setPaymentProvider(provider: $container->get(AppointmentPaymentProvider::class));
				},
			]
		);
		return $service;
	}//end bookingService()

	/**
	 * Run each seam in its own try, so one unavailable collaborator never stops
	 * the others being attached.
	 *
	 * @param ContainerInterface                      $container The app container.
	 * @param array<int, callable(ContainerInterface): void> $seams     The seams to attach.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	private static function attach(ContainerInterface $container, array $seams): void {
		foreach ($seams as $wire) {
			try {
				$wire($container);
			} catch (Throwable $e) {
				// OpenRegister or one of the collaborators is unavailable. This
				// seam stays null; the others are unaffected.
			}
		}
	}//end attach()

	/**
	 * Build a class the way the container's autowiring would: every
	 * constructor parameter resolved by its type, a parameter without a class
	 * type taking its default. Keeps the factories correct when a constructor
	 * gains or loses a dependency.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param class-string<T>    $class     The class to build.
	 *
	 * @template T of object
	 *
	 * @return T
	 *
	 * @throws RuntimeException When a parameter has neither a class type nor a default.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function build(ContainerInterface $container, string $class): object {
		$reflection  = new ReflectionClass($class);
		$constructor = $reflection->getConstructor();
		if ($constructor === null) {
			return $reflection->newInstance();
		}

		$arguments = [];
		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType && $type->isBuiltin() === false) {
				$arguments[] = $container->get($type->getName());
				continue;
			}

			if ($parameter->isDefaultValueAvailable() === true) {
				$arguments[] = $parameter->getDefaultValue();
				continue;
			}

			throw new RuntimeException('Cannot build '.$class.': parameter $'.$parameter->getName().' has no class type and no default');
		}

		return $reflection->newInstanceArgs($arguments);
	}//end build()
}//end class
