<?php

/**
 * Coverage tests for TaskRecurrence: unconfigured store and failing reads/writes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ScheduledTask
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ScheduledTask;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ScheduledTask\ScheduledTaskStore;
use OCA\Pipelinq\Service\ScheduledTask\TaskRecurrence;
use OCA\Pipelinq\Service\SystemServiceAccount;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\ScheduledTask\TaskRecurrence::class)]
class TaskRecurrenceCoverageTest extends TestCase {
	private ObjectServiceInterface $objects;
	private LoggerInterface $logger;

	/**
	 * @param array{0: string, 1: string} $location The store location.
	 */
	private function recurrence(array $location = ['pipelinq', 'crmTask']): TaskRecurrence {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$store = $this->createMock(ScheduledTaskStore::class);
		$store->method('location')->willReturn($location);
		$store->method('objects')->willReturn($this->objects);
		$account = $this->createMock(SystemServiceAccount::class);
		$account->method('runAsCurrentOrSystem')->willReturnCallback(static fn (callable $op): mixed => $op());
		return new TaskRecurrence(store: $store, systemAccount: $account, logger: $this->logger);
	}

	public function testUnconfiguredStoreMakesNothing(): void {
		$recurrence = $this->recurrence(['pipelinq', '']);
		$this->objects->expects($this->never())->method('findAll');
		$this->assertSame(0, $recurrence->run(new DateTimeImmutable('2026-10-05')));
	}

	public function testFailingReadIsLoggedAndMakesNothing(): void {
		$recurrence = $this->recurrence();
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with('TaskRecurrence: reading the repeating tasks failed', ['exception' => 'db down']);
		$this->assertSame(0, $recurrence->run(new DateTimeImmutable('2026-10-05')));
	}

	public function testFailingWriteIsLoggedAndCountsNothing(): void {
		$recurrence = $this->recurrence();
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => (isset($config['filters']['previousOccurrence']) === true
				? []
				: [['id' => 't-1', 'repeat' => 'weekly', 'deadline' => '2026-09-28T09:00:00+00:00']])
		);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('read only'));
		$this->logger->expects($this->once())->method('error')
			->with('TaskRecurrence: making the next occurrence failed', ['exception' => 'read only', 'id' => 't-1']);
		$this->assertSame(0, $recurrence->run(new DateTimeImmutable('2026-10-05T10:00:00+00:00')));
	}

	public function testUnparseableDeadlineHasNoNext(): void {
		$this->assertNull($this->recurrence()->nextDeadline(['repeat' => 'weekly', 'deadline' => 'not a date'], new DateTimeImmutable()));
	}
}//end class
