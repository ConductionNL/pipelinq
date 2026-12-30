<?php

/**
 * Pipelinq ShillinqIntakeSeam.
 *
 * Resolves shillinq's time-intake services loosely from the container.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The cross-app seam to shillinq: the intake service and the active
 * administration. Never imports a shillinq class, so this class (and its unit
 * tests) load whether or not shillinq is installed.
 */
class ShillinqIntakeSeam {

	/**
	 * The shillinq time-intake service FQCN, resolved through the container.
	 */
	private const SHILLINQ_INTAKE_SERVICE = 'OCA\\Shillinq\\Service\\TimeIntakeService';

	/**
	 * The shillinq administration-context service FQCN, resolved through the container.
	 */
	private const SHILLINQ_ADMINISTRATION_CONTEXT_SERVICE = 'OCA\\Shillinq\\Service\\AdministrationContextService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (shillinq seam lookup).
	 */
	public function __construct(
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Resolve shillinq's time-intake service loosely via the container.
	 *
	 * @return object|null The intake service, or null when unavailable.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function intakeService(): ?object {
		try {
			$service = $this->container->get(self::SHILLINQ_INTAKE_SERVICE);
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false || method_exists($service, 'ingest') === false) {
			return null;
		}

		return $service;
	}//end intakeService()

	/**
	 * Resolve the shillinq administration (tenant) id server-side, never
	 * client-supplied.
	 *
	 * @return string The resolved administration id, or `default` when
	 *                shillinq's context service is unavailable.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function administrationId(): string {
		try {
			$contextService = $this->container->get(self::SHILLINQ_ADMINISTRATION_CONTEXT_SERVICE);
			if (is_object($contextService) === true && method_exists($contextService, 'buildContext') === true) {
				$context = $contextService->buildContext();
				$candidate = (string)($context['activeAdministrationId'] ?? '');
				if ($candidate !== '') {
					return $candidate;
				}
			}
		} catch (Throwable $e) {
			// Fall through to the default below.
		}

		return 'default';
	}//end administrationId()
}//end class
