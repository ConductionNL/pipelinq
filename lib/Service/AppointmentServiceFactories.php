<?php

/**
 * Pipelinq appointment service factories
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds BookingService and AvailabilityService with their optional appointment seams attached.
 *
 * Both services take their email, calendar and payment collaborators through
 * setters, so the lifecycle code never depends on a transport. The setters used
 * to be called from boot(), which built both services, the three collaborators
 * and, through them, OpenRegister's object service on EVERY Nextcloud request:
 * ~14 ms per request on the reference stack, for requests that never book an
 * appointment. The seams are now attached in the services' own factories, so
 * they are built when, and only when, a service is first asked for.
 *
 * Each seam is attached inside its OWN try, as boot did: a container that cannot
 * build the calendar provider still leaves the email and payment seams attached.
 * A seam that fails to wire stays null and the documented degradation applies.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class AppointmentServiceFactories {

	/**
	 * Register the factories of the two appointment services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(
			AvailabilityService::class,
			static fn (ContainerInterface $container): AvailabilityService => self::availability(container: $container)
		);
		$context->registerService(
			BookingService::class,
			static fn (ContainerInterface $container): BookingService => self::booking(container: $container)
		);
	}//end register()

	/**
	 * AvailabilityService with the calendar leaf attached.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return AvailabilityService The service.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function availability(ContainerInterface $container): AvailabilityService {
		$service = new AvailabilityService(
			appConfig: $container->get(IAppConfig::class),
			cacheFactory: $container->get(ICacheFactory::class),
			logger: $container->get(LoggerInterface::class),
			objectService: $container->get(ObjectServiceInterface::class),
		);

		self::attach(
			wire: static function () use ($container, $service): void {
				$service->setCalendarProvider(provider: $container->get(AppointmentCalendarLeafProvider::class));
			}
		);

		return $service;
	}//end availability()

	/**
	 * BookingService with the confirmation email, calendar leaf and fee payment seams attached.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return BookingService The service.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function booking(ContainerInterface $container): BookingService {
		$service = new BookingService(
			appConfig: $container->get(IAppConfig::class),
			userSession: $container->get(IUserSession::class),
			availabilityService: $container->get(AvailabilityService::class),
			eligibilityService: $container->get(EligibilityService::class),
			logger: $container->get(LoggerInterface::class),
			jobList: $container->get(IJobList::class),
			objectService: $container->get(ObjectServiceInterface::class),
		);

		// Confirmation email.
		self::attach(
			wire: static function () use ($container, $service): void {
				$service->setEmailProvider(provider: $container->get(AppointmentEmailService::class));
			}
		);
		// Calendar leaf: the same shared provider AvailabilityService holds.
		self::attach(
			wire: static function () use ($container, $service): void {
				$service->setCalendarProvider(provider: $container->get(AppointmentCalendarLeafProvider::class));
			}
		);
		// No-show and late-cancellation fee transport.
		self::attach(
			wire: static function () use ($container, $service): void {
				$service->setPaymentProvider(provider: $container->get(AppointmentPaymentProvider::class));
			}
		);

		return $service;
	}//end booking()

	/**
	 * Attach one seam; a collaborator that cannot be built leaves only this seam null.
	 *
	 * @param callable $wire Attaches the seam.
	 *
	 * @return void
	 */
	private static function attach(callable $wire): void {
		try {
			$wire();
		} catch (Throwable $e) {
			// OpenRegister or this collaborator is unavailable. This seam stays
			// null; the other seams are unaffected.
		}
	}//end attach()
}//end class
