<?php

/**
 * Unit tests for CallbackOverdueJob.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\BackgroundJob\CallbackOverdueJob;
use OCA\Pipelinq\BackgroundJob\OverdueCallbackFinder;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IGroup;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for CallbackOverdueJob.
 */
class CallbackOverdueJobTest extends TestCase {
	/**
	 * Mock time factory.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $timeFactory;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock notification service.
	 *
	 * @var NotificationService&MockObject
	 */
	private NotificationService $notificationService;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Mock DI container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * Mock group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->groupManager = $this->createMock(originalClassName: IGroupManager::class);

		$this->timeFactory->method('getTime')->willReturn(time());
	}//end setUp()

	/**
	 * Build the job under test.
	 *
	 * @return CallbackOverdueJob
	 */
	private function buildJob(): CallbackOverdueJob {
		return new CallbackOverdueJob($this->timeFactory,
			$this->appConfig,
			$this->notificationService,
			$this->logger,
			new RegisterResolverService($this->appConfig),
			new OverdueCallbackFinder($this->container, $this->groupManager),
		);
	}//end buildJob()

	/**
	 * Test that the job can be instantiated.
	 *
	 * @return void
	 */
	public function testJobCanBeInstantiated(): void {
		$this->assertInstanceOf(CallbackOverdueJob::class, $this->buildJob());
	}//end testJobCanBeInstantiated()

	/**
	 * Test that the job skips when register is not configured.
	 *
	 * @return void
	 */
	public function testJobSkipsWhenRegisterNotConfigured(): void {
		$this->appConfig->method('getValueString')->willReturnMap([
			[Application::APP_ID, 'register', '', ''],
			[Application::APP_ID, 'task_schema', '', ''],
		]);

		$this->notificationService->expects($this->never())->method($this->anything());

		$job = $this->buildJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->setAccessible(true);
		$ref->invoke($job, null);
	}//end testJobSkipsWhenRegisterNotConfigured()

	/**
	 * Test that the job skips when task_schema is not configured.
	 *
	 * @return void
	 */
	public function testJobSkipsWhenTaskSchemaNotConfigured(): void {
		$this->appConfig->method('getValueString')->willReturnMap([
			[Application::APP_ID, 'register', '', 'register-uuid'],
			[Application::APP_ID, 'task_schema', '', ''],
		]);

		$this->notificationService->expects($this->never())->method($this->anything());

		$job = $this->buildJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->setAccessible(true);
		$ref->invoke($job, null);
	}//end testJobSkipsWhenTaskSchemaNotConfigured()

	/**
	 * Test that the job logs start and completion when fully configured.
	 *
	 * @return void
	 */
	public function testJobLogsStartAndCompletionWithConfig(): void {
		$this->appConfig->method('getValueString')->willReturnMap([
			[Application::APP_ID, 'register', '', 'register-uuid'],
			[Application::APP_ID, 'task_schema', '', 'schema-uuid'],
		]);

		$this->logger->expects($this->atLeastOnce())->method('info');

		$job = $this->buildJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->setAccessible(true);
		$ref->invoke($job, null);
	}//end testJobLogsStartAndCompletionWithConfig()

	/**
	 * Run the job over the given task rows, with the cooldown state of the given keys.
	 *
	 * @param array<int, array<string, mixed>> $rows     The tasks OpenRegister answers.
	 * @param array<string, string>            $notified The callback_notified_ keys already stored.
	 *
	 * @return void
	 */
	private function runOver(array $rows, array $notified = []): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($notified): string {
				return match ($key) {
					'register' => 'register-uuid',
					'task_schema' => 'schema-uuid',
					default => ($notified[$key] ?? $default),
				};
			}
		);
		$this->appConfig->method('getKeys')->willReturn([]);

		$objectService = new class($rows) {
			/** @param array<int, array<string, mixed>> $rows */
			public function __construct(private array $rows) {
			}

			/** @param array<string, mixed> $config */
			public function findAll(array $config): array {
				return $this->rows;
			}
		};
		$this->container->method('get')->willReturn($objectService);

		$job = $this->buildJob();
		$ref = new \ReflectionMethod($job, 'run');
		$ref->setAccessible(true);
		$ref->invoke($job, null);
	}//end runOver()

	/**
	 * An overdue open callback reminds its assignee once, and is marked as notified.
	 *
	 * @return void
	 */
	public function testAnOverdueCallbackNotifiesItsAssignee(): void {
		$this->notificationService->expects($this->once())->method('sendNotification')->with(
			'agent-1',
			'task_expired',
			$this->callback(callback: static fn (array $p): bool => $p['title'] === 'Bel mevrouw Jansen'),
			'task',
			'task-1'
		);
		$this->appConfig->expects($this->once())->method('setValueString')->with(
			Application::APP_ID,
			'callback_notified_task-1',
			$this->anything()
		);

		$this->runOver(rows: [[
			'id' => 'task-1', 'type' => 'callbackRequest', 'status' => 'open', 'subject' => 'Bel mevrouw Jansen',
			'deadline' => gmdate('c', time() - 3600), 'assigneeUserId' => 'agent-1',
		]]);
	}//end testAnOverdueCallbackNotifiesItsAssignee()

	/**
	 * An overdue callback assigned to a group reminds every member.
	 *
	 * @return void
	 */
	public function testAnOverdueCallbackOfAGroupNotifiesItsMembers(): void {
		$members = [];
		foreach (['kcc-1', 'kcc-2'] as $uid) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$members[] = $user;
		}

		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getUsers')->willReturn($members);
		$this->groupManager->method('get')->with('kcc')->willReturn($group);

		$sent = [];
		$this->notificationService->method('sendNotification')->willReturnCallback(
			static function (string $userId) use (&$sent): void {
				$sent[] = $userId;
			}
		);

		$this->runOver(rows: [[
			'id' => 'task-2', 'type' => 'callbackRequest', 'status' => 'in_progress', 'subject' => 'Terugbellen',
			'deadline' => gmdate('c', time() - 60), 'assigneeGroupId' => 'kcc',
		]]);

		$this->assertSame(expected: ['kcc-1', 'kcc-2'], actual: $sent);
	}//end testAnOverdueCallbackOfAGroupNotifiesItsMembers()

	/**
	 * A callback notified within the last 24 hours gets no second reminder.
	 *
	 * @return void
	 */
	public function testACallbackNotifiedWithinADayIsSkipped(): void {
		$this->notificationService->expects($this->never())->method('sendNotification');
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->runOver(
			rows: [[
				'id' => 'task-3', 'type' => 'callbackRequest', 'status' => 'open', 'subject' => 'Terugbellen',
				'deadline' => gmdate('c', time() - 7200), 'assigneeUserId' => 'agent-1',
			]],
			notified: ['callback_notified_task-3' => (string)(time() - 3600)]
		);
	}//end testACallbackNotifiedWithinADayIsSkipped()

	/**
	 * A completed callback, one not yet due, and one without a deadline send nothing.
	 *
	 * @return void
	 */
	public function testOnlyAnOpenCallbackPastItsDeadlineIsReminded(): void {
		$this->notificationService->expects($this->never())->method('sendNotification');

		$this->runOver(rows: [
			['id' => 'a', 'status' => 'completed', 'deadline' => gmdate('c', time() - 3600), 'assigneeUserId' => 'agent-1'],
			['id' => 'b', 'status' => 'open', 'deadline' => gmdate('c', time() + 3600), 'assigneeUserId' => 'agent-1'],
			['id' => 'c', 'status' => 'open', 'assigneeUserId' => 'agent-1'],
		]);
	}//end testOnlyAnOpenCallbackPastItsDeadlineIsReminded()

	/**
	 * Test wasRecentlyNotified returns false for unknown task.
	 *
	 * @return void
	 */
	public function testWasRecentlyNotifiedReturnsFalseForUnknown(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$job = $this->buildJob();
		$this->assertFalse($job->wasRecentlyNotified('unknown-task'));
	}//end testWasRecentlyNotifiedReturnsFalseForUnknown()

	/**
	 * Test wasRecentlyNotified returns true for recently notified task.
	 *
	 * @return void
	 */
	public function testWasRecentlyNotifiedReturnsTrueForRecent(): void {
		$recentTime = (string)(time() - 3600);
		$this->appConfig->method('getValueString')->willReturn($recentTime);

		$job = $this->buildJob();
		$this->assertTrue($job->wasRecentlyNotified('task-123'));
	}//end testWasRecentlyNotifiedReturnsTrueForRecent()

	/**
	 * Test wasRecentlyNotified returns false for old notification.
	 *
	 * @return void
	 */
	public function testWasRecentlyNotifiedReturnsFalseForOld(): void {
		$oldTime = (string)(time() - 100000);
		$this->appConfig->method('getValueString')->willReturn($oldTime);

		$job = $this->buildJob();
		$this->assertFalse($job->wasRecentlyNotified('task-123'));
	}//end testWasRecentlyNotifiedReturnsFalseForOld()
}//end class
