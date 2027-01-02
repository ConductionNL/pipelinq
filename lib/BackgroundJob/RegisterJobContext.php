<?php

/**
 * Pipelinq RegisterJobContext.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The collaborators a job needs to read rows from the configured register.
 *
 * Injected as one value, so each job names only the service that is its own.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class RegisterJobContext {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface               $container        The DI container (OR lookup).
	 * @param IAppConfig                       $appConfig        The app configuration.
	 * @param LoggerInterface                  $logger           The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		public readonly ContainerInterface $container,
		public readonly IAppConfig $appConfig,
		public readonly LoggerInterface $logger,
		public readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()
}//end class
