<?php

/**
 * Pipelinq RegisterScopedTimedJobTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\RegisterJobContext;
use OCA\Pipelinq\BackgroundJob\RegisterScopedTimedJob;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shared base of the jobs that read their rows from the configured register.
 */
class RegisterScopedTimedJobTest extends TestCase {
	/**
	 * Build a job that exposes what the base gives it.
	 *
	 * @param RegisterJobContext $context  The collaborators.
	 * @param int                $interval The run interval.
	 *
	 * @return RegisterScopedTimedJob The job.
	 */
	private function job(RegisterJobContext $context, int $interval): RegisterScopedTimedJob {
		return new class($this->createStub(ITimeFactory::class), $context, $interval) extends RegisterScopedTimedJob {
			/**
			 * Unused; a job needs a run method.
			 *
			 * @param mixed $argument The job argument.
			 *
			 * @return void
			 */
			protected function run(mixed $argument): void {
			}

			/**
			 * The collaborators the base assigned, in context order.
			 *
			 * @return array<int, object> The four collaborators.
			 */
			public function held(): array {
				return [$this->container, $this->appConfig, $this->logger, $this->registerResolver];
			}
		};
	}//end job()

	/**
	 * The base hands every job the four collaborators of its context, unchanged.
	 *
	 * @return void
	 */
	public function testTheJobHoldsTheCollaboratorsOfItsContext(): void {
		$parts = [
			$this->createStub(ContainerInterface::class),
			$this->createStub(IAppConfig::class),
			$this->createStub(LoggerInterface::class),
			$this->createStub(RegisterResolverServiceInterface::class),
		];
		$job   = $this->job(context: new RegisterJobContext(...$parts), interval: 60);

		$this->assertSame($parts, $job->held());
	}//end testTheJobHoldsTheCollaboratorsOfItsContext()

	/**
	 * The job runs at the interval its subclass asked for.
	 *
	 * @return void
	 */
	public function testTheJobRunsAtTheRequestedInterval(): void {
		$context = new RegisterJobContext(
			$this->createStub(ContainerInterface::class),
			$this->createStub(IAppConfig::class),
			$this->createStub(LoggerInterface::class),
			$this->createStub(RegisterResolverServiceInterface::class)
		);

		$this->assertSame(300, $this->job(context: $context, interval: 300)->getInterval());
		$this->assertSame(3600, $this->job(context: $context, interval: 3600)->getInterval());
	}//end testTheJobRunsAtTheRequestedInterval()
}//end class
