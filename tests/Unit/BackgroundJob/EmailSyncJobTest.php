<?php

/**
 * Unit tests for EmailSyncJob.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/reverse-2026-05-26-be-contact-comms/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\EmailSyncJob;
use OCA\Pipelinq\Service\EmailSyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for EmailSyncJob.
 */
class EmailSyncJobTest extends TestCase {

	/**
	 * The time factory mock.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $timeFactory;

	/**
	 * The email sync service mock.
	 *
	 * @var EmailSyncService&MockObject
	 */
	private EmailSyncService $emailSyncService;

	/**
	 * The user manager mock.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $userManager;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timeFactory = $this->createMock(type: ITimeFactory::class);
		$this->emailSyncService = $this->createMock(type: EmailSyncService::class);
		$this->userManager = $this->createMock(type: IUserManager::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * Create a job instance under test.
	 *
	 * @return EmailSyncJob
	 */
	private function makeJob(): EmailSyncJob {
		return new EmailSyncJob(
			time: $this->timeFactory,
			emailSyncService: $this->emailSyncService,
			userManager: $this->userManager,
			logger: $this->logger,
		);
	}//end makeJob()

	/**
	 * Test that users with sync disabled are skipped.
	 *
	 * @return void
	 */
	public function testSkipsUsersWithSyncDisabled(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('user1');

		$this->userManager->method('callForAllUsers')
			->willReturnCallback(
				function (callable $callback) use ($user): void {
					$callback($user);
				}
			);

		$this->emailSyncService->expects($this->once())
			->method('isSyncEnabled')
			->with('user1')
			->willReturn(false);

		$this->emailSyncService->expects($this->never())->method('getSyncAccounts');
		$this->emailSyncService->expects($this->never())->method('updateLastSyncTime');

		$job = $this->makeJob();
		// Invoke via reflection since run() is protected.
		$ref = new \ReflectionMethod($job, 'run');
		$ref->invoke($job, null);
	}//end testSkipsUsersWithSyncDisabled()

	/**
	 * Test that users with sync enabled but no accounts are skipped.
	 *
	 * @return void
	 */
	public function testSkipsUsersWithNoAccounts(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('user1');

		$this->userManager->method('callForAllUsers')
			->willReturnCallback(
				function (callable $callback) use ($user): void {
					$callback($user);
				}
			);

		$this->emailSyncService->expects($this->once())
			->method('isSyncEnabled')
			->with('user1')
			->willReturn(true);

		$this->emailSyncService->expects($this->once())
			->method('getSyncAccounts')
			->with('user1')
			->willReturn([]);

		$this->emailSyncService->expects($this->never())->method('updateLastSyncTime');

		$job = $this->makeJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->invoke($job, null);
	}//end testSkipsUsersWithNoAccounts()

	/**
	 * Test that users with sync enabled and accounts get their sync time updated.
	 *
	 * @return void
	 */
	public function testUpdatesSyncTimeForEnabledUser(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('user1');

		$this->userManager->method('callForAllUsers')
			->willReturnCallback(
				function (callable $callback) use ($user): void {
					$callback($user);
				}
			);

		$this->emailSyncService->expects($this->once())
			->method('isSyncEnabled')
			->with('user1')
			->willReturn(true);

		$this->emailSyncService->expects($this->once())
			->method('getSyncAccounts')
			->with('user1')
			->willReturn([1, 2]);

		$this->emailSyncService->expects($this->once())
			->method('updateLastSyncTime')
			->with('user1');

		$job = $this->makeJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->invoke($job, null);
	}//end testUpdatesSyncTimeForEnabledUser()

	/**
	 * A failure while walking the users is logged as an error and does not
	 * escape the job.
	 *
	 * @return void
	 */
	public function testAFailingUserWalkIsLogged(): void {
		$this->userManager->method('callForAllUsers')
			->willThrowException(new \RuntimeException('user backend down'));

		$this->emailSyncService->expects($this->never())->method('updateLastSyncTime');
		$this->logger->expects($this->once())
			->method('error')
			->with('EmailSyncJob: Error during sync', ['exception' => 'user backend down']);
		$infos = [];
		$this->logger->method('info')->willReturnCallback(
			static function (string $message) use (&$infos): void {
				$infos[] = $message;
			}
		);

		$job = $this->makeJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->invoke($job, null);

		$this->assertSame(['EmailSyncJob: Starting email sync'], $infos);
	}//end testAFailingUserWalkIsLogged()

	/**
	 * A completed run logs each synced user with its account count, then the
	 * completion of the whole run.
	 *
	 * @return void
	 */
	public function testACompletedRunIsLogged(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userManager->method('callForAllUsers')
			->willReturnCallback(
				function (callable $callback) use ($user): void {
					$callback($user);
				}
			);
		$this->emailSyncService->method('isSyncEnabled')->willReturn(true);
		$this->emailSyncService->method('getSyncAccounts')->willReturn([1, 2, 3]);

		$logged = [];
		$this->logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$job = $this->makeJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->invoke($job, null);

		$this->assertSame(
			[
				['EmailSyncJob: Sync run completed for user', ['userId' => 'user1', 'accounts' => 3]],
				['EmailSyncJob: Email sync completed', []],
			],
			array_slice($logged, -2)
		);
	}//end testACompletedRunIsLogged()
}//end class
