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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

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
 * AppointmentSeams attaches them, each seam inside its own try, as boot did.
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
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			AvailabilityService::class,
			fn (ContainerInterface $container): AvailabilityService => $this->availability(container: $container)
		);
		$context->registerService(
			BookingService::class,
			fn (ContainerInterface $container): BookingService => $this->booking(container: $container)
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
	public function availability(ContainerInterface $container): AvailabilityService {
		$service = new AvailabilityService(
			appConfig: $container->get(IAppConfig::class),
			cacheFactory: $container->get(ICacheFactory::class),
			logger: $container->get(LoggerInterface::class),
			objectService: $container->get(ObjectServiceInterface::class),
			registerResolver: $container->get(RegisterResolverServiceInterface::class),
		);
		(new AppointmentSeams(container: $container))->attachToAvailability(service: $service);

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
	public function booking(ContainerInterface $container): BookingService {
		$service = new BookingService(
			appConfig: $container->get(IAppConfig::class),
			userSession: $container->get(IUserSession::class),
			availabilityService: $container->get(AvailabilityService::class),
			eligibilityService: $container->get(EligibilityService::class),
			logger: $container->get(LoggerInterface::class),
			jobList: $container->get(IJobList::class),
			objectService: $container->get(ObjectServiceInterface::class),
			registerResolver: $container->get(RegisterResolverServiceInterface::class),
		);
		(new AppointmentSeams(container: $container))->attachToBooking(service: $service);

		return $service;
	}//end booking()
}//end class
