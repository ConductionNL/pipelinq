<?php

/**
 * Pipelinq RegisterScopedTimedJob.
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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A timed job that reads its rows from the configured Pipelinq register.
 *
 * Takes the shared collaborators as one {@see RegisterJobContext} and sets the
 * run interval, so a job declares only its own service and its interval.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
abstract class RegisterScopedTimedJob extends TimedJob {
	/**
	 * The DI container (OR lookup).
	 *
	 * @var ContainerInterface
	 */
	protected ContainerInterface $container;

	/**
	 * The app configuration.
	 *
	 * @var IAppConfig
	 */
	protected IAppConfig $appConfig;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	protected LoggerInterface $logger;

	/**
	 * Finds the configured register.
	 *
	 * @var RegisterResolverServiceInterface
	 */
	protected RegisterResolverServiceInterface $registerResolver;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory        $time     The time factory.
	 * @param RegisterJobContext  $context  The shared collaborators.
	 * @param int                 $interval Run interval in seconds.
	 */
	public function __construct(ITimeFactory $time, RegisterJobContext $context, int $interval) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: $interval);
		$this->container        = $context->container;
		$this->appConfig        = $context->appConfig;
		$this->logger           = $context->logger;
		$this->registerResolver = $context->registerResolver;
	}//end __construct()
}//end class
