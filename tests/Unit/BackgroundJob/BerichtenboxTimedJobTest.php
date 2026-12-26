<?php

/**
 * Tests for the BerichtenboxTimedJob base class.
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * A minimal subclass: a fixed interval, and work that records the service or throws.
 */
class ProbeBerichtenboxJob extends BerichtenboxTimedJob {

	/** @var array<int, BerichtenboxServiceInterface> */
	public array $served = [];

	public ?string $failWith = null;

	/**
	 * Record the service, or fail.
	 *
	 * @param BerichtenboxServiceInterface $service The service.
	 *
	 * @return void
	 */
	protected function work(BerichtenboxServiceInterface $service): void {
		if ($this->failWith !== null) {
			throw new RuntimeException($this->failWith);
		}

		$this->served[] = $service;
	}//end work()

	/**
	 * Every 15 minutes.
	 *
	 * @return int
	 */
	protected function intervalSeconds(): int {
		return 900;
	}//end intervalSeconds()
}//end class

/**
 * The base class sets the subclass's interval and runs its work through one guarded pass named after it.
 *
 * @covers \OCA\Pipelinq\BackgroundJob\BerichtenboxTimedJob
 */
class BerichtenboxTimedJobTest extends TestCase {

	/**
	 * Log lines written during one run, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $lines = [];

	/**
	 * A job around a container that resolves the service, or throws when it is null.
	 *
	 * @param BerichtenboxServiceInterface|null $service The service.
	 *
	 * @return ProbeBerichtenboxJob The job.
	 */
	private function job(?BerichtenboxServiceInterface $service): ProbeBerichtenboxJob {
		$container = $this->createMock(ContainerInterface::class);
		if ($service === null) {
			$container->method('get')->willThrowException(new RuntimeException('no service'));
		} else {
			$container->method('get')->with(BerichtenboxServiceInterface::class)->willReturn($service);
		}

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->lines[] = [$level, $message, $context];
				}
			);
		}

		return new ProbeBerichtenboxJob($this->createMock(ITimeFactory::class), $container, $logger);
	}//end job()

	/**
	 * Run the job's protected run().
	 *
	 * @param ProbeBerichtenboxJob $job The job.
	 *
	 * @return void
	 */
	private function runJob(ProbeBerichtenboxJob $job): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()

	/**
	 * The constructor takes the interval from the subclass.
	 *
	 * @return void
	 */
	public function testTheIntervalComesFromTheSubclass(): void {
		$this->assertSame(900, $this->job(null)->getInterval());
	}//end testTheIntervalComesFromTheSubclass()

	/**
	 * Run hands the resolved service to the work, and logs nothing.
	 *
	 * @return void
	 */
	public function testRunHandsTheServiceToTheWork(): void {
		$service = $this->createMock(BerichtenboxServiceInterface::class);
		$job = $this->job($service);

		$this->runJob($job);

		$this->assertSame([$service], $job->served);
		$this->assertSame([], $this->lines);
	}//end testRunHandsTheServiceToTheWork()

	/**
	 * A missing service is a warning named after the job's short class name, and the work does not run.
	 *
	 * @return void
	 */
	public function testAMissingServiceIsAWarningNamedAfterTheJob(): void {
		$job = $this->job(null);

		$this->runJob($job);

		$this->assertSame([], $job->served);
		$this->assertSame(
			[['warning', 'ProbeBerichtenboxJob: BerichtenboxService unavailable.', ['exception' => 'no service']]],
			$this->lines
		);
	}//end testAMissingServiceIsAWarningNamedAfterTheJob()

	/**
	 * Failing work is logged as an error named after the job, and does not escape.
	 *
	 * @return void
	 */
	public function testFailingWorkIsAnErrorNamedAfterTheJob(): void {
		$job = $this->job($this->createMock(BerichtenboxServiceInterface::class));
		$job->failWith = 'mailbox down';

		$this->runJob($job);

		$this->assertSame([['error', 'ProbeBerichtenboxJob run failed.', ['exception' => 'mailbox down']]], $this->lines);
	}//end testFailingWorkIsAnErrorNamedAfterTheJob()
}//end class
