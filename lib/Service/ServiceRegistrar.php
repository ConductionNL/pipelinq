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

use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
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
	 * The services whose `#[McpTool]`-attributed methods the AI Chat Companion
	 * reflects (see Mcp\PipelinqScannableServices).
	 *
	 * @var array<int, class-string>
	 */
	public const MCP_SCANNABLE_SERVICES = [
		LeadService::class,
		TicketService::class,
	];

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

		$this->registerGdprSeamProviders(context: $context);
		(new AppointmentServiceFactories())->register(context: $context);

		// Added to OpenRegister's DSAR registry at every boot, so it is built
		// without its ticket resolver: that pulls in OpenRegister's object
		// service (~13 ms per request); the provider resolves it on first use.
		$context->registerService(
			PipelinqEvidenceSourceProvider::class,
			static fn (ContainerInterface $container): PipelinqEvidenceSourceProvider => new PipelinqEvidenceSourceProvider(
				appConfig: $container->get(\OCP\IAppConfig::class),
				container: $container,
				logger: $container->get(LoggerInterface::class)
			)
		);
	}//end register()

	/**
	 * Register pipelinq's two AVG/DSAR integration-seam providers as services
	 * (ADR-047 Phase-3 / ADR-019). The providers implement OpenRegister's
	 * `IdentityVerifyProvider` / `RegulatorEscalateProvider` contracts; they are
	 * registered here as lazy service factories and are added to OR's registries
	 * from {@see wireGdprSeamProviders()} in `boot()` — matching the OR registry
	 * contract's "each app registers its provider from its own boot hook"
	 * guidance, where the cross-app OR registry can be safely resolved. Both
	 * factories only construct the OR-interface-implementing class on resolve, so
	 * a disabled / absent OpenRegister never fatals bootstrap.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md
	 */
	private function registerGdprSeamProviders(IRegistrationContext $context): void {
		$context->registerService(
			PipelinqBsnIdentityVerifyProvider::class,
			static function ($c): PipelinqBsnIdentityVerifyProvider {
				return new PipelinqBsnIdentityVerifyProvider(
					bsnValidation: $c->get(BsnValidationService::class),
					brpClient: $c->get(HaalCentraalClient::class),
					logger: $c->get(LoggerInterface::class),
				);
			}
		);

		$context->registerService(
			PipelinqApRegulatorEscalateProvider::class,
			static function ($c): PipelinqApRegulatorEscalateProvider {
				return new PipelinqApRegulatorEscalateProvider(logger: $c->get(LoggerInterface::class));
			}
		);
	}//end registerGdprSeamProviders()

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
		$this->wireGdprSeamProviders(container: $container);
		$this->registerDsarEvidenceSource(container: $container);
	}//end boot()

	/**
	 * Add pipelinq's two AVG/DSAR seam providers to OpenRegister's registries
	 * (ADR-047 Phase-3 / ADR-019, first-wins). The registries are OR-owned
	 * shared services resolved from the app container at boot; the whole wiring
	 * is wrapped per registry so a disabled / absent OpenRegister (or an OR build
	 * predating the Gdpr seams) never fatals boot — in that case the NL pack's
	 * selector simply resolves to OR's fail-closed default provider and identity
	 * stays unverified / escalation stays refused (ADR-005 / CWE-863).
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md
	 */
	private function wireGdprSeamProviders(ContainerInterface $container): void {
		$identityClass = 'OCA\\OpenRegister\\Service\\Gdpr\\Identity\\IdentityVerifyRegistry';
		$regulatorClass = 'OCA\\OpenRegister\\Service\\Gdpr\\Regulator\\RegulatorEscalateRegistry';
		
		try {
			$identityRegistry = $container->get($identityClass);
			// A stand-in: boot runs on every request, the BRP client chain is
			// built only when a DSAR case asks for a verification.
			$identityRegistry->addProvider(
				new DeferredBsnIdentityVerifyProvider(
					container: $container,
					logger: $container->get(LoggerInterface::class)
				)
			);
		} catch (Throwable $e) {
			// OpenRegister absent or the identity-verify seam not present — the
			// NL pack selector resolves OR's fail-closed default (unverified).
		}

		try {
			$regulatorRegistry = $container->get($regulatorClass);
			$regulatorRegistry->addProvider($container->get(PipelinqApRegulatorEscalateProvider::class));
		} catch (Throwable $e) {
			// OpenRegister absent or the regulator-escalate seam not present — the
			// NL pack selector resolves OR's fail-closed default (refused).
		}
	}//end wireGdprSeamProviders()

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
		} catch (\Throwable $e) {
			// OpenRegister absent or DSAR engine not present — pipelinq boots
			// without contributing DSAR evidence. No Throwable escapes.
		}
	}//end registerDsarEvidenceSource()
}//end class
