<?php

/**
 * Pipelinq ExportOwnerSessionTest.
 *
 * An export job runs as its owner, and a run whose owner is gone does not read.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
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
 * @spec openspec/specs/data-portability/spec.md#requirement-every-schema-can-leave-in-an-open-format-req-dpe-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\Export\ExportDestinationService;
use OCA\Pipelinq\Service\Export\ExportExecutionService;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Export\ExportOwnerSession;
use OCA\Pipelinq\Service\Export\ExportRunService;
use OCA\Pipelinq\Service\Export\ExportUploadService;
use OCA\Pipelinq\Service\Export\SchemaEvolutionService;
use OCP\ICacheFactory;
use OCP\IMemcache;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests that the export extraction acts as the job's owner and puts the
 * previous user back.
 */
class ExportOwnerSessionTest extends TestCase {
	/**
	 * The user the fake session holds right now.
	 *
	 * @var IUser|null
	 */
	private ?IUser $active = null;

	/**
	 * A user double.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A session that remembers who was set active.
	 *
	 * @param IUser|null $initial Who is active before the run.
	 *
	 * @return IUserSession
	 */
	private function session(?IUser $initial): IUserSession {
		$this->active = $initial;
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->active);
		$session->method('setVolatileActiveUser')->willReturnCallback(function (?IUser $user): void {
			$this->active = $user;
		});

		return $session;
	}//end session()

	/**
	 * A user manager that knows the given users.
	 *
	 * @param array<string, IUser> $users The users by id.
	 *
	 * @return IUserManager
	 */
	private function manager(array $users): IUserManager {
		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));

		return $manager;
	}//end manager()

	/**
	 * The operation sees the owner as the active user, and the previous user comes back.
	 *
	 * @return void
	 */
	public function testTheOperationRunsAsTheOwnerAndThePreviousUserComesBack(): void {
		$alice = $this->user(uid: 'alice');
		$cron = $this->user(uid: 'cron');
		$owner = new ExportOwnerSession(userManager: $this->manager(users: ['alice' => $alice]), userSession: $this->session(initial: $cron));

		$seen = $owner->runAs(job: ['createdBy' => 'alice'], operation: fn (): ?string => $this->active?->getUID());

		$this->assertSame('alice', $seen);
		$this->assertSame($cron, $this->active);
	}//end testTheOperationRunsAsTheOwnerAndThePreviousUserComesBack()

	/**
	 * A failing operation still puts the previous user back.
	 *
	 * @return void
	 */
	public function testThePreviousUserComesBackWhenTheOperationFails(): void {
		$cron = $this->user(uid: 'cron');
		$owner = new ExportOwnerSession(userManager: $this->manager(users: ['alice' => $this->user(uid: 'alice')]), userSession: $this->session(initial: $cron));

		try {
			$owner->runAs(job: ['createdBy' => 'alice'], operation: static function (): void {
				throw new RuntimeException('read failed');
			});
			$this->fail('The failure of the operation must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('read failed', $e->getMessage());
		}

		$this->assertSame($cron, $this->active);
	}//end testThePreviousUserComesBackWhenTheOperationFails()

	/**
	 * A job whose owner is gone, or was never set, does not run the operation.
	 *
	 * @return void
	 */
	public function testAJobWithoutAnExistingOwnerIsRefused(): void {
		$owner = new ExportOwnerSession(userManager: $this->manager(users: []), userSession: $this->session(initial: null));
		$ran = false;

		foreach ([['createdBy' => 'gone'], []] as $job) {
			try {
				$owner->runAs(job: $job, operation: static function () use (&$ran): void {
					$ran = true;
				});
				$this->fail('A run without an owner must be refused.');
			} catch (RuntimeException $e) {
				$this->assertStringContainsString('no longer exists', $e->getMessage());
			}
		}

		$this->assertFalse($ran);
		$this->assertNull($this->active);
	}//end testAJobWithoutAnExistingOwnerIsRefused()

	/**
	 * Build the execution service around a real owner session.
	 *
	 * @param ExportOwnerSession $owner The owner session.
	 * @param ExportDataService  $data  The data double.
	 * @param ExportRunService   $runs  The run double.
	 *
	 * @return ExportExecutionService
	 */
	private function service(ExportOwnerSession $owner, ExportDataService $data, ExportRunService $runs): ExportExecutionService {
		$jobs = $this->createMock(ExportJobService::class);
		$jobs->method('getJob')->willReturn(['id' => 'job-1', 'createdBy' => 'alice', 'destinationId' => 'd-1', 'sourceSchemas' => ['lead']]);
		$destinations = $this->createMock(ExportDestinationService::class);
		$destinations->method('getDestination')->willReturn(['id' => 'd-1', 'type' => 'webdav']);
		$uploads = $this->createMock(ExportUploadService::class);
		$uploads->method('uploadFiles')->willReturn(['status' => 'all_succeeded', 'byte_count' => 0, 'file_count' => 0, 'manifest' => [], 'destination_ack' => null, 'error_message' => null]);
		$cache = $this->createMock(IMemcache::class);
		$cache->method('add')->willReturn(true);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		return new ExportExecutionService(
			jobs: $jobs,
			runs: $runs,
			data: $data,
			uploads: $uploads,
			destinations: $destinations,
			owner: $owner,
			evolution: $this->createMock(SchemaEvolutionService::class),
			cacheFactory: $factory,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * A run reads each schema as the job's owner.
	 *
	 * @return void
	 */
	public function testARunReadsEachSchemaAsTheJobsOwner(): void {
		$cron = $this->user(uid: 'cron');
		$owner = new ExportOwnerSession(userManager: $this->manager(users: ['alice' => $this->user(uid: 'alice')]), userSession: $this->session(initial: $cron));
		$readAs = [];
		$data = $this->createMock(ExportDataService::class);
		$data->method('extractSchema')->willReturnCallback(function () use (&$readAs): array {
			$readAs[] = $this->active?->getUID();

			return ['schema' => 'lead', 'rows' => 2, 'contents' => '', 'watermark_to' => null, 'column_definitions' => []];
		});
		$runs = $this->createMock(ExportRunService::class);
		$runs->method('completeRun')->willReturn(['id' => 'run-1', 'status' => 'succeeded']);

		$this->service(owner: $owner, data: $data, runs: $runs)->executeRun(run: ['id' => 'run-1', 'jobId' => 'job-1']);

		$this->assertSame(['alice'], $readAs);
		$this->assertSame($cron, $this->active);
	}//end testARunReadsEachSchemaAsTheJobsOwner()

	/**
	 * A run whose owner is gone reads nothing and is recorded as failed.
	 *
	 * @return void
	 */
	public function testARunWhoseOwnerIsGoneReadsNothingAndFails(): void {
		$owner = new ExportOwnerSession(userManager: $this->manager(users: []), userSession: $this->session(initial: null));
		$data = $this->createMock(ExportDataService::class);
		$data->expects($this->never())->method('extractSchema');
		$runs = $this->createMock(ExportRunService::class);
		$runs->expects($this->once())->method('completeRun')->with(
			'run-1',
			$this->callback(static fn (array $outcome): bool => $outcome['status'] === 'failed' && str_contains((string)$outcome['errorMessage'], 'no longer exists'))
		)->willReturn(['id' => 'run-1', 'status' => 'failed']);

		$run = $this->service(owner: $owner, data: $data, runs: $runs)->executeRun(run: ['id' => 'run-1', 'jobId' => 'job-1']);

		$this->assertSame('failed', $run['status']);
	}//end testARunWhoseOwnerIsGoneReadsNothingAndFails()
}//end class
