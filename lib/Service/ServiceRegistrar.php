<?php

/**
 * Pipelinq Service Registrar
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

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The Service component's own wiring: its interface bindings and factories at
 * register time, and the seams it attaches at boot.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class ServiceRegistrar {
	/**
	 * Register the service bindings and factories.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		(new ContractBindings())->register(context: $context);

		// Wave-4 external-API ports (low-volume families).
		//
		// - Logius Berichtenbox (burgerportaal-mijnoverheid-bridge):
		// the BBK 1.7 dispatch/verify/mailbox-check seam. The
		// existing concrete `LogiusConnector` HTTP client is
		// intentionally NOT bound here — it stays available for a
		// downstream activation step to wire in. The default
		// binding is the dormant log-only adapter so test +
		// staging environments never contact Logius.
		$context->registerServiceAlias(
			\OCA\Pipelinq\Service\External\Berichtenbox\BerichtenboxAdapterInterface::class,
			\OCA\Pipelinq\Service\External\Berichtenbox\LogBerichtenboxAdapter::class
		);

		(new GdprSeamProviders())->register(context: $context);
		(new AppointmentServiceFactories())->register(context: $context);

		// Added to OpenRegister's DSAR registry at every boot, so it is built
		// without its ticket resolver: that pulls in OpenRegister's object
		// service (~13 ms per request); the provider resolves it on first use.
		$context->registerService(
			PipelinqEvidenceSourceProvider::class,
			static fn (ContainerInterface $container): PipelinqEvidenceSourceProvider => new PipelinqEvidenceSourceProvider(
				appConfig: $container->get(\OCP\IAppConfig::class),
				container: $container,
				logger: $container->get(LoggerInterface::class),
				registerResolver: $container->get(RegisterResolverServiceInterface::class)
			)
		);
	}//end register()

	/**
	 * Attach the services' boot-time seams: the AVG/DSAR seam providers and the
	 * DSAR evidence source. The appointment collaborators are attached by
	 * AppointmentServiceFactories when a booking service is first built.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function boot(ContainerInterface $container): void {
		(new GdprSeamProviders())->boot(container: $container);
		$this->registerDsarEvidenceSource(container: $container);
	}//end boot()

	/**
	 * Register pipelinq's CRM objects as an evidence source in OpenRegister's
	 * DSAR case engine (ADR-047 Phase 3 / ADR-019 seam).
	 *
	 * OpenRegister's EvidenceHarvestService enumerates only providers added to
	 * its EvidenceSourceRegistry, so this registration is what makes pipelinq
	 * data reachable during a data-subject request. The registry is resolved
	 * lazily through the container so a disabled / absent OpenRegister never
	 * fatals bootstrap — the registration is simply skipped.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
	 */
	private function registerDsarEvidenceSource(ContainerInterface $container): void {
		try {
			$registry = $container->get('OCA\\OpenRegister\\Service\\Gdpr\\Evidence\\EvidenceSourceRegistry');
			$provider = $container->get(\OCA\Pipelinq\Service\PipelinqEvidenceSourceProvider::class);
			$registry->addProvider($provider);
		} catch (Throwable $e) {
			// OpenRegister absent or DSAR engine not present — pipelinq boots
			// without contributing DSAR evidence. No Throwable escapes.
		}
	}//end registerDsarEvidenceSource()
}//end class
