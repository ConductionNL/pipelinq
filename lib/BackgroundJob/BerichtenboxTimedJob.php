<?php

/**
 * Pipelinq BerichtenboxTimedJob.
 *
 * The timed-job shell the Berichtenbox jobs share.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A timed job that resolves the Berichtenbox service lazily and hands it to
 * work(), through BerichtenboxJobPass (which logs an unavailable service or
 * a failed run under the job's short class name).
 *
 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
 */
abstract class BerichtenboxTimedJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory       $time      Time factory.
	 * @param ContainerInterface $container DI container (lazy resolves the BerichtenboxService).
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ContainerInterface $container,
		protected readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: $this->intervalSeconds());
	}//end __construct()

	/**
	 * Run one pass of the job.
	 *
	 * @param mixed $argument Job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $argument is required by TimedJob::run().
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	#[Override]
	final protected function run(mixed $argument): void {
		$pass = new BerichtenboxJobPass(container: $this->container, logger: $this->logger);
		$pass->run(
			job: substr(string: static::class, offset: (int)strrpos(haystack: static::class, needle: '\\') + 1),
			work: function (BerichtenboxServiceInterface $service): void {
				$this->work(service: $service);
			}
		);
	}//end run()

	/**
	 * The job's own work on the resolved service.
	 *
	 * @param BerichtenboxServiceInterface $service The Berichtenbox service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	abstract protected function work(BerichtenboxServiceInterface $service): void;

	/**
	 * How often the job runs.
	 *
	 * @return int The interval in seconds.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	abstract protected function intervalSeconds(): int;
}//end class
