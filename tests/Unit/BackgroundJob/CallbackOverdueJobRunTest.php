<?php

/**
 * CallbackOverdueJob run: overdue callback requests remind their assignee once per cooldown.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\BackgroundJob\CallbackOverdueJob;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The overdue check reads the open callback requests past their deadline and
 * reminds whoever holds them, at most once per 24 hours.
 */
class CallbackOverdueJobRunTest extends TestCase {

	/**
	 * App config values by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => 'reg-1', 'task_schema' => 'task-1'];

	/**
	 * The tasks the object service holds.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $tasks = [];

	/**
	 * The findAll configs the job sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * The notifications sent, as [userId, subject, parameters, objectType, objectId].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $sent = [];

	/**
	 * Run the job over the held tasks.
	 *
	 * @param \Throwable|null $readFails A failure for findAll to throw.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return void
	 */
	private function runJob(?\Throwable $readFails = null, ?LoggerInterface $logger = null): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('getKeys')->willReturnCallback(fn (): array => array_keys($this->config));

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($readFails): array {
				$this->queries[] = $config;
				if ($readFails !== null) {
					throw $readFails;
				}

				return $this->tasks;
			}
		);

		$notifications = $this->createMock(NotificationService::class);
		$notifications->method('sendNotification')->willReturnCallback(
			function (string $userId, string $subject, array $parameters, string $objectType = '', string $objectId = ''): void {
				$this->sent[] = [$userId, $subject, $parameters, $objectType, $objectId];
			}
		);

		$members = [];
		foreach (['anna', 'bram'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$members[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($members);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(fn (string $gid): ?IGroup => ($gid === 'kcc' ? $group : null));

		$job = new CallbackOverdueJob(
			$this->createMock(ITimeFactory::class),
			$appConfig,
			$notifications,
			($logger ?? $this->createMock(LoggerInterface::class)),
			$objects,
			$groups,
			new RegisterResolverService($appConfig)
		);
		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end runJob()

	/**
	 * A callback task.
	 *
	 * @param string               $id    The id.
	 * @param array<string, mixed> $extra Fields over the overdue, open, assigned default.
	 *
	 * @return array<string, mixed>
	 */
	private function callbackTask(string $id, array $extra = []): array {
		return array_merge(
			[
				'id' => $id,
				'type' => 'callbackRequest',
				'status' => 'open',
				'subject' => 'Bel mevrouw De Vries terug',
				'deadline' => '2026-12-01T09:00:00+00:00',
				'assigneeUserId' => 'pieter',
			],
			$extra
		);
	}//end callbackTask()

	/**
	 * Only the open callback requests past their deadline remind their assignee,
	 * and the query asks OpenRegister for exactly those.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 *
	 * @return void
	 */
	public function testOverdueCallbacksRemindTheirAssignee(): void {
		$this->tasks = [
			$this->callbackTask(id: 't-1'),
			$this->callbackTask(id: 't-2', extra: ['status' => 'in_progress', 'assigneeUserId' => 'sara']),
			$this->callbackTask(id: 't-3', extra: ['status' => 'completed']),
			$this->callbackTask(id: 't-4', extra: ['type' => 'followUp']),
			$this->callbackTask(id: 't-5', extra: ['deadline' => '2999-01-01T09:00:00+00:00']),
			$this->callbackTask(id: 't-6', extra: ['deadline' => '']),
		];

		$this->runJob();

		$this->assertSame(
			[
				['pieter', 'callback_overdue', ['title' => 'Bel mevrouw De Vries terug', 'deadline' => '2026-12-01T09:00:00+00:00'], 'task', 't-1'],
				['sara', 'callback_overdue', ['title' => 'Bel mevrouw De Vries terug', 'deadline' => '2026-12-01T09:00:00+00:00'], 'task', 't-2'],
			],
			$this->sent
		);
		$filters = $this->queries[0]['filters'];
		$this->assertSame(['reg-1', 'task-1', 'callbackRequest', ['open', 'in_progress']], [$filters['register'], $filters['schema'], $filters['type'], $filters['status']]);
		$this->assertArrayHasKey('<', $filters['deadline']);
		$this->assertSame(['deadline' => 'ASC'], $this->queries[0]['order']);
		$this->assertArrayHasKey('callback_notified_t-1', $this->config);
		$this->assertArrayNotHasKey('callback_notified_t-3', $this->config);
	}//end testOverdueCallbacksRemindTheirAssignee()

	/**
	 * A callback reminded in the current 24 hours is not reminded again; one
	 * reminded longer ago is.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-overdue-check-job
	 *
	 * @return void
	 */
	public function testARecentlyRemindedCallbackIsSkipped(): void {
		$this->tasks = [$this->callbackTask(id: 't-1'), $this->callbackTask(id: 't-2', extra: ['assigneeUserId' => 'sara'])];
		$this->config['callback_notified_t-1'] = (string)(time() - 3600);
		$this->config['callback_notified_t-2'] = (string)(time() - CallbackOverdueJob::NOTIFICATION_COOLDOWN - 60);

		$this->runJob();
		$this->runJob();

		$this->assertSame([['sara', 't-2']], array_map(static fn (array $n): array => [$n[0], $n[4]], $this->sent));
	}//end testARecentlyRemindedCallbackIsSkipped()

	/**
	 * A callback assigned to a department reminds each of its members; one with
	 * no assignee, or an unknown department, reminds nobody and stays unmarked.
	 *
	 * @return void
	 */
	public function testADepartmentCallbackRemindsItsMembers(): void {
		$this->tasks = [
			$this->callbackTask(id: 't-1', extra: ['assigneeUserId' => '', 'assigneeGroupId' => 'kcc']),
			$this->callbackTask(id: 't-2', extra: ['assigneeUserId' => null]),
			$this->callbackTask(id: 't-3', extra: ['assigneeUserId' => '', 'assigneeGroupId' => 'gone']),
		];

		$this->runJob();

		$this->assertSame([['anna', 't-1'], ['bram', 't-1']], array_map(static fn (array $n): array => [$n[0], $n[4]], $this->sent));
		$this->assertArrayNotHasKey('callback_notified_t-2', $this->config);
		$this->assertArrayNotHasKey('callback_notified_t-3', $this->config);
	}//end testADepartmentCallbackRemindsItsMembers()

	/**
	 * A failing read is logged and sends nothing.
	 *
	 * @return void
	 */
	public function testAFailedReadSendsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'CallbackOverdueJob: reading overdue callbacks failed',
			['exception' => 'store down']
		);

		$this->runJob(readFails: new \RuntimeException('store down'), logger: $logger);

		$this->assertSame([], $this->sent);
	}//end testAFailedReadSendsNothing()
}//end class
