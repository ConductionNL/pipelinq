<?php

/**
 * Pipelinq GDPR seam providers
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

use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers pipelinq's two AVG/DSAR seam providers and adds them to
 * OpenRegister's registries at boot. Split off ServiceRegistrar, which calls it.
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
final class GdprSeamProviders {

	/**
	 * Register pipelinq's two AVG/DSAR integration-seam providers as services
	 * (ADR-047 Phase-3 / ADR-019). The providers implement OpenRegister's
	 * `IdentityVerifyProvider` / `RegulatorEscalateProvider` contracts; they are
	 * registered here as lazy service factories and are added to OR's registries
	 * from {@see boot()} — matching the OR registry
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
	public function register(IRegistrationContext $context): void {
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
	}//end register()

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
	public function boot(ContainerInterface $container): void {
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
	}//end boot()
}//end class
