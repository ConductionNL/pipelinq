<?php

/**
 * Pipelinq Lifecycle Registrar
 *
 * @category  Lifecycle
 * @package   OCA\Pipelinq\Lifecycle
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

namespace OCA\Pipelinq\Lifecycle;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the lifecycle guards the POS and ticket schemas name.
 *
 * @category Lifecycle
 * @package  OCA\Pipelinq\Lifecycle
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class LifecycleRegistrar {
	/**
	 * Register the POS and ticket lifecycle guards keyed by the FQCN tag the
	 * posTransaction / posRefund schemas reference in their
	 * x-openregister-lifecycle.transitions[*].requires.
	 *
	 * OpenRegister's LifecycleGuardRegistry resolves the `requires` tag to a
	 * concrete LifecycleGuardInterface instance via the app container (with the
	 * NC server container as FQCN fallback). The registry is fail-closed: a
	 * transition that references an unregistered guard tag cannot proceed, so
	 * these registrations are load-bearing for the POS lifecycle.
	 *
	 * It also aliases the Kernel contracts of the lifecycle classes other
	 * components call to their implementations.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerPosAccessPolicy(context: $context);
		$this->registerPosTransactionAccessGuard(context: $context);
		$this->registerPosTransactionConfirmGuard(context: $context);
		$this->registerPosTransactionRefundGuard(context: $context);
		$this->registerPosRefundManagerGuard(context: $context);
		$this->registerTicketAssigneeGuard(context: $context);
		(new LifecycleContractRegistrar())->register(context: $context);
	}//end register()

	/**
	 * Register PosAccessPolicy.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPosAccessPolicy(IRegistrationContext $context): void {
		$context->registerService(
			PosAccessPolicy::class,
			static function ($c): PosAccessPolicy {
				return new PosAccessPolicy(
					appConfig: $c->get(IAppConfig::class),
					groupManager: $c->get(IGroupManager::class),
				);
			}
		);
	}//end registerPosAccessPolicy()

	/**
	 * Register PosTransactionAccessGuard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPosTransactionAccessGuard(IRegistrationContext $context): void {
		$context->registerService(
			PosTransactionAccessGuard::class,
			static function ($c): PosTransactionAccessGuard {
				return new PosTransactionAccessGuard(policy: $c->get(PosAccessPolicy::class));
			}
		);
	}//end registerPosTransactionAccessGuard()

	/**
	 * Register PosTransactionConfirmGuard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPosTransactionConfirmGuard(IRegistrationContext $context): void {
		$context->registerService(
			PosTransactionConfirmGuard::class,
			static function ($c): PosTransactionConfirmGuard {
				return new PosTransactionConfirmGuard(
					policy: $c->get(PosAccessPolicy::class),
					container: $c->get(ContainerInterface::class),
					appConfig: $c->get(IAppConfig::class),
					logger: $c->get(LoggerInterface::class),
					registerResolver: $c->get(RegisterResolverServiceInterface::class),
				);
			}
		);
	}//end registerPosTransactionConfirmGuard()

	/**
	 * Register PosTransactionRefundGuard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPosTransactionRefundGuard(IRegistrationContext $context): void {
		$context->registerService(
			PosTransactionRefundGuard::class,
			static function ($c): PosTransactionRefundGuard {
				return new PosTransactionRefundGuard(policy: $c->get(PosAccessPolicy::class));
			}
		);
	}//end registerPosTransactionRefundGuard()

	/**
	 * Register PosRefundManagerGuard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerPosRefundManagerGuard(IRegistrationContext $context): void {
		$context->registerService(
			PosRefundManagerGuard::class,
			static function ($c): PosRefundManagerGuard {
				return new PosRefundManagerGuard(
					policy: $c->get(PosAccessPolicy::class),
					container: $c->get(ContainerInterface::class),
					appConfig: $c->get(IAppConfig::class),
					logger: $c->get(LoggerInterface::class),
					registerResolver: $c->get(RegisterResolverServiceInterface::class),
				);
			}
		);
	}//end registerPosRefundManagerGuard()

	/**
	 * Register TicketAssigneeGuard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	private function registerTicketAssigneeGuard(IRegistrationContext $context): void {
		$context->registerService(
			TicketAssigneeGuard::class,
			static function ($c): TicketAssigneeGuard {
				return new TicketAssigneeGuard(groupManager: $c->get(IGroupManager::class));
			}
		);
	}//end registerTicketAssigneeGuard()
}//end class
