<?php

/**
 * Behavioural tests for the BerichtenboxTimedJob base class.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\BerichtenboxTimedJob;
use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The job base class sets its interval and runs the work on the resolved service.
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\BerichtenboxTimedJob::class)]
#[UsesClass(\OCA\Pipelinq\BackgroundJob\BerichtenboxJobPass::class)]
#[UsesClass(\OCA\Pipelinq\Service\Berichtenbox\MessageOptions::class)]
class BerichtenboxTimedJobTest extends TestCase {

	/**
	 * Build a job whose work records the service it was handed.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 * @param bool               $failing   Whether the work throws.
	 *
	 * @return object The job, with `handed` holding the services it worked on.
	 */
	private function job(ContainerInterface $container, LoggerInterface $logger, bool $failing = false): object {
		return new class($this->createMock(ITimeFactory::class), $container, $logger, $failing) extends BerichtenboxTimedJob {
			/** @var array<int, BerichtenboxServiceInterface> */
			public array $handed = [];

			public function __construct(ITimeFactory $time, ContainerInterface $container, LoggerInterface $logger, private bool $failing) {
				parent::__construct($time, $container, $logger);
			}

			protected function work(BerichtenboxServiceInterface $service): void {
				$this->handed[] = $service;
				if ($this->failing === true) {
					throw new \RuntimeException('work failed');
				}
			}

			protected function intervalSeconds(): int {
				return 900;
			}

			/**
			 * @param mixed $argument The argument.
			 * @return void
			 */
			public function go(mixed $argument = null): void {
				$this->run($argument);
			}

			/** @return int */
			public function interval(): int {
				return $this->interval;
			}
		};
	}//end job()

	/**
	 * The job takes its interval from the subclass.
	 *
	 * @return void
	 */
	public function testTheIntervalComesFromTheSubclass(): void {
		$job = $this->job($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertSame(900, $job->interval());
	}//end testTheIntervalComesFromTheSubclass()

	/**
	 * The work runs once on the service the container resolves.
	 *
	 * @return void
	 */
	public function testTheWorkRunsOnTheResolvedService(): void {
		$service = $this->createMock(BerichtenboxServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->atLeastOnce())->method('get')->with(BerichtenboxServiceInterface::class)->willReturn($service);
		$job = $this->job($container, $this->createMock(LoggerInterface::class));

		$job->go();

		$this->assertSame([$service], $job->handed);
	}//end testTheWorkRunsOnTheResolvedService()

	/**
	 * An unavailable service is a warning under the short class name and the work does not run.
	 *
	 * @return void
	 */
	public function testAnUnavailableServiceIsAWarning(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->matchesRegularExpression('/^BerichtenboxTimedJob@anonymous.*: BerichtenboxService unavailable\.$/s'),
			['exception' => 'no service']
		);
		$job = $this->job($container, $logger);

		$job->go();

		$this->assertSame([], $job->handed);
	}//end testAnUnavailableServiceIsAWarning()

	/**
	 * A failing work is logged as an error and does not escape the job.
	 *
	 * @return void
	 */
	public function testAFailingWorkIsLogged(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(BerichtenboxServiceInterface::class));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains(' run failed.'),
			['exception' => 'work failed']
		);
		$job = $this->job($container, $logger, true);

		$job->go();

		$this->assertCount(1, $job->handed);
	}//end testAFailingWorkIsLogged()
}//end class
