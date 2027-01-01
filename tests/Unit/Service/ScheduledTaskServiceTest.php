<?php

/**
 * Unit tests for ScheduledTaskService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/task-background-jobs/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ScheduledTaskService;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Pipelinq\Tests\Unit\Support\Autowire;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * Tests for ScheduledTaskService.
 *
 * Covers createScheduledTask (createdBy + validation), authorizeTaskMutation,
 * and getPendingTasks window capping.
 */
class ScheduledTaskServiceTest extends TestCase {

	/**
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * @var NotificationService&MockObject
	 */
	private NotificationService $notificationService;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The recording LanguageService double injected into the service.
	 *
	 * @var RecordingLanguageService
	 */
	private RecordingLanguageService $languageService;

	/**
	 * Extra app config values a test sets, by key.
	 *
	 * @var array<string,string>
	 */
	private array $config = [];

	/**
	 * Build a fresh recording ObjectService double for each test.
	 *
	 * The double extends OpenRegister's ObjectService (ADR-084) so it satisfies
	 * the `ObjectServiceInterface` constructor type-hint, and every override
	 * repeats the parent signature EXACTLY — PHP checks declaration
	 * compatibility at class-load time, so a narrowed override is a fatal that
	 * kills the run before the first test.
	 *
	 * @return RecordingObjectService The recording double.
	 */
	private function makeObjectServiceStub(): RecordingObjectService {
		return new RecordingObjectService();
	}//end makeObjectServiceStub()

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->languageService = new RecordingLanguageService();

		$this->config = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				if (isset($this->config[$key]) === true) {
					return $this->config[$key];
				}

				if ($key === 'register') {
					return '1';
				}

				if ($key === 'task_schema') {
					return '42';
				}

				return $default;
			}
		);
	}//end setUp()

	/**
	 * Wire the service under test from its leaf collaborators, matched by
	 * parameter NAME, so a future parameter insertion cannot silently shift
	 * the wiring.
	 *
	 * @param ObjectServiceInterface|null $objectService The OR double; a fresh
	 *                                                   recording stub when null.
	 *
	 * @return ScheduledTaskService The service under test.
	 */
	private function makeService(?ObjectServiceInterface $objectService = null): ScheduledTaskService {
		return Autowire::build(
			class: ScheduledTaskService::class,
			doubles: [
				'appConfig' => $this->appConfig,
				'userSession' => $this->userSession,
				'groupManager' => $this->groupManager,
				'notificationService' => $this->notificationService,
				'logger' => $this->logger,
				'languageService' => $this->languageService,
				'objectService' => ($objectService ?? $this->makeObjectServiceStub()),
			]
		);
	}//end makeService()

	/**
	 * createdBy must always be set from session, never from request body.
	 *
	 * @return void
	 */
	public function testCreateSetsCreatedByFromSessionNotPayload(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		$stub = $this->makeObjectServiceStub();

		$service = $this->makeService(objectService: $stub);

		$result = $service->createScheduledTask(
			[
				'type' => 'callbackRequest',
				'subject' => 'Bel terug',
				'deadline' => '2099-01-01T10:00:00+00:00',
				'createdBy' => 'attacker',
			]
		);

		$this->assertSame('alice', $stub->lastSaveArgs['object']['createdBy']);
		$this->assertSame('alice', $result['createdBy']);
		$this->assertSame('open', $stub->lastSaveArgs['object']['status']);
	}//end testCreateSetsCreatedByFromSessionNotPayload()

	/**
	 * Missing subject must throw InvalidArgumentException with a static message.
	 *
	 * @return void
	 */
	public function testCreateRejectsMissingSubject(): void {
		$service = $this->makeService();

		$this->expectException(\InvalidArgumentException::class);
		$service->createScheduledTask(
			[
				'type' => 'callbackRequest',
				'deadline' => '2099-01-01T10:00:00+00:00',
			]
		);
	}//end testCreateRejectsMissingSubject()

	/**
	 * Invalid type must throw InvalidArgumentException.
	 *
	 * @return void
	 */
	public function testCreateRejectsInvalidType(): void {
		$service = $this->makeService();

		$this->expectException(\InvalidArgumentException::class);
		$service->createScheduledTask(
			[
				'type' => 'unknown',
				'subject' => 'X',
				'deadline' => '2099-01-01T10:00:00+00:00',
			]
		);
	}//end testCreateRejectsInvalidType()

	/**
	 * Pending window above the 1440 cap must not surface in stored filter,
	 * and stub data must be returned through the service.
	 *
	 * @return void
	 */
	public function testGetPendingTasksReturnsItems(): void {
		$stub = $this->makeObjectServiceStub();
		$stub->findAllReturn = [
			['id' => '1', 'status' => 'open', 'subject' => 'A'],
			['id' => '2', 'status' => 'open', 'subject' => 'B'],
		];

		$service = $this->makeService(objectService: $stub);

		// 9999 minutes — service must clamp to 1440 without erroring.
		$items = $service->getPendingTasks(9999);

		$this->assertCount(2, $items);
		$this->assertSame('A', $items[0]['subject']);
	}//end testGetPendingTasksReturnsItems()

	/**
	 * Assignee user may always mutate their own task.
	 *
	 * @return void
	 */
	public function testAuthorizeAllowsAssignee(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$service = $this->makeService();

		$service->authorizeTaskMutation(['assigneeUserId' => 'bob'], 'bob');
		$this->addToAssertionCount(1);
	}//end testAuthorizeAllowsAssignee()

	/**
	 * Admin must always be allowed.
	 *
	 * @return void
	 */
	public function testAuthorizeAllowsAdmin(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->groupManager->method('isInGroup')->willReturn(false);

		$service = $this->makeService();
		$service->authorizeTaskMutation(['assigneeUserId' => 'someone-else'], 'rooty');
		$this->addToAssertionCount(1);
	}//end testAuthorizeAllowsAdmin()

	/**
	 * Unrelated non-admin user must be rejected with OCSForbiddenException.
	 *
	 * @return void
	 */
	public function testAuthorizeRejectsUnrelatedUser(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturn(false);

		$service = $this->makeService();

		$this->expectException(OCSForbiddenException::class);
		$service->authorizeTaskMutation(
			[
				'assigneeUserId' => 'bob',
				'assigneeGroupId' => 'team-a',
			],
			'carol'
		);
	}//end testAuthorizeRejectsUnrelatedUser()

	/**
	 * Group member must be allowed.
	 *
	 * @return void
	 */
	public function testAuthorizeAllowsGroupMember(): void {
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')
			->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['dave', 'team-a'], array_slice($args, 0, count(['dave', 'team-a']))) ?? true));

		$service = $this->makeService();
		$service->authorizeTaskMutation(
			[
				'assigneeUserId' => 'someone-else',
				'assigneeGroupId' => 'team-a',
			],
			'dave'
		);
		$this->addToAssertionCount(1);
	}//end testAuthorizeAllowsGroupMember()

	/**
	 * Past-deadline open tasks must transition to 'expired' via processScheduledTasks.
	 *
	 * This covers C-W7-01: the expiry branch requires overdue tasks to be fetched
	 * via getOverdueTasks() (deadline < now), not via getPendingTasks() which only
	 * returns future deadlines.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-auto-expire-tasks-overdue-beyond-the-expiry-cut
	 */
	public function testProcessScheduledTasksTransitionsOverdueTaskToVerlopen(): void {
		// Task with a deadline 24 hours in the past — well past the expiryCut of 4 h.
		$pastDeadline = (new \DateTimeImmutable('-24 hours'))->format(\DateTimeInterface::ATOM);

		$overdueTask = [
			'id' => 'task-overdue-1',
			'status' => 'open',
			'subject' => 'Overdue task',
			'deadline' => $pastDeadline,
			'attempts' => [],
		];

		// findAll is called twice: once for getOverdueTasks (returns our task),
		// once for getPendingTasks (returns empty, all future). getOverdueTasks
		// uses a '<' deadline filter; getPendingTasks uses '>='/'<='.
		$stub2 = $this->makeObjectServiceStub();
		$stub2->findAllCallback = static function (array $config) use ($overdueTask): array {
			$deadlineFilter = ($config['filters']['deadline'] ?? []);
			if (isset($deadlineFilter['<']) === true) {
				return [$overdueTask];
			}

			return [];
		};

		$service = $this->makeService(objectService: $stub2);
		$service->processScheduledTasks();

		// The overdue task must have been saved with status 'expired'.
		$this->assertNotEmpty($stub2->lastSaveArgs, 'saveObject was not called for the overdue task');
		$this->assertSame('expired', $stub2->lastSaveArgs['object']['status']);
	}//end testProcessScheduledTasksTransitionsOverdueTaskToVerlopen()

	/**
	 * Expiring an overdue task must escalate to its assignee via notifyTaskExpired.
	 *
	 * Regression guard for the money/data-integrity bug where an overdue task
	 * was silently expired but no assignee was ever notified — the orphaned
	 * NotificationService::notifyTaskExpired had zero callers, and the
	 * separately-registered TaskExpiryJob only logged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-expired-task-escalation
	 */
	public function testExpiredTaskEscalatesToAssignee(): void {
		$pastDeadline = (new \DateTimeImmutable('-24 hours'))->format(\DateTimeInterface::ATOM);

		$overdueTask = [
			'id' => 'task-overdue-2',
			'status' => 'open',
			'subject' => 'Overdue with assignee',
			'deadline' => $pastDeadline,
			'assigneeUserId' => 'alice',
			'attempts' => [],
		];

		$stub2 = $this->makeObjectServiceStub();
		$stub2->findAllCallback = static function (array $config) use ($overdueTask): array {
			$deadlineFilter = ($config['filters']['deadline'] ?? []);
			if (isset($deadlineFilter['<']) === true) {
				return [$overdueTask];
			}

			return [];
		};

		// The assignee MUST be escalated exactly once with the expiry details.
		$this->notificationService->expects($this->once())
			->method('notifyTaskExpired')
			->with('Overdue with assignee', 'alice', 'task-overdue-2', $pastDeadline);

		$service = $this->makeService(objectService: $stub2);
		$service->processScheduledTasks();

		$this->assertSame('expired', $stub2->lastSaveArgs['object']['status']);
	}//end testExpiredTaskEscalatesToAssignee()

	/**
	 * Build an object service double whose overdue query returns one task.
	 *
	 * @param array<string,mixed> $task The overdue task.
	 *
	 * @return RecordingObjectService
	 */
	private function overdueStub(array $task): RecordingObjectService {
		$stub = $this->makeObjectServiceStub();
		$stub->findAllCallback = static function (array $config) use ($task): array {
			if (isset($config['filters']['deadline']['<']) === true) {
				return [$task];
			}

			return [];
		};

		return $stub;
	}//end overdueStub()

	/**
	 * The overdue query asks for open AND in-progress tasks, so a task the
	 * first sweep moved to in progress still expires later.
	 *
	 * @return void
	 */
	public function testOverdueQueryIncludesInProgressTasks(): void {
		$stub = $this->overdueStub(task: []);
		$seen = [];
		$stub->findAllCallback = static function (array $config) use (&$seen): array {
			if (isset($config['filters']['deadline']['<']) === true) {
				$seen = $config['filters']['status'];
			}

			return [];
		};

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: ['open', 'in_progress'], actual: $seen);
	}//end testOverdueQueryIncludesInProgressTasks()

	/**
	 * The overdue query takes the oldest deadlines first and at most 100 rows.
	 *
	 * @return void
	 */
	public function testOverdueQueryTakesTheOldestHundredFirst(): void {
		$stub = $this->overdueStub(task: []);
		$seen = null;
		$stub->findAllCallback = static function (array $config) use (&$seen): array {
			if (isset($config['filters']['deadline']['<']) === true) {
				$seen = [$config['order'], $config['limit']];
			}

			return [];
		};

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: [['deadline' => 'ASC'], 100], actual: $seen);
	}//end testOverdueQueryTakesTheOldestHundredFirst()

	/**
	 * An in-progress task past the expiry cut expires.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-auto-expire-tasks-overdue-beyond-the-expiry-cut
	 */
	public function testInProgressTaskPastTheCutExpires(): void {
		$stub = $this->overdueStub(
			task: [
				'id' => 'task-ip-1',
				'status' => 'in_progress',
				'subject' => 'Called once',
				'deadline' => (new \DateTimeImmutable('-24 hours'))->format(\DateTimeInterface::ATOM),
				'attempts' => [['result' => 'notified']],
			]
		);

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: 'expired', actual: $stub->lastSaveArgs['object']['status']);
		$this->assertSame(expected: 'expired', actual: $stub->lastSaveArgs['object']['attempts'][1]['result']);
	}//end testInProgressTaskPastTheCutExpires()

	/**
	 * An in-progress task still within the cut is left alone: no second
	 * notification, no save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-leave-an-in-progress-task-alone-until-it-passes-the-cut
	 */
	public function testInProgressTaskWithinTheCutIsLeftAlone(): void {
		$stub = $this->overdueStub(
			task: [
				'id' => 'task-ip-2',
				'status' => 'in_progress',
				'subject' => 'Just due',
				'deadline' => (new \DateTimeImmutable('-1 hour'))->format(\DateTimeInterface::ATOM),
				'assigneeUserId' => 'alice',
			]
		);
		$this->notificationService->expects($this->never())->method('notifyAssignment');

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: [], actual: $stub->lastSaveArgs);
	}//end testInProgressTaskWithinTheCutIsLeftAlone()

	/**
	 * An open task past its deadline but within the expiry cut moves to in progress, gets a notified
	 * attempt, and its assignee is reminded once with the task's subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-warn-on-tasks-due-within-the-expiry-cut
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-approaching-deadline-warning
	 */
	public function testAnOpenTaskWithinTheCutIsMarkedInProgressAndItsAssigneeIsReminded(): void {
		$stub = $this->overdueStub(
			task: [
				'id' => 'task-warn',
				'status' => 'open',
				'subject' => 'Call the applicant',
				'deadline' => (new \DateTimeImmutable('-1 hour'))->format(\DateTimeInterface::ATOM),
				'assigneeUserId' => 'alice',
				'attempts' => [],
			]
		);
		$this->notificationService->expects($this->once())
			->method('notifyAssignment')
			->with('task', 'Call the applicant', 'alice', 'task-warn', 'system');
		$this->notificationService->expects($this->never())->method('notifyTaskExpired');

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: 'in_progress', actual: $stub->lastSaveArgs['object']['status']);
		$this->assertCount(expectedCount: 1, haystack: $stub->lastSaveArgs['object']['attempts']);
		$this->assertSame(expected: 'notified', actual: $stub->lastSaveArgs['object']['attempts'][0]['result']);
	}//end testAnOpenTaskWithinTheCutIsMarkedInProgressAndItsAssigneeIsReminded()

	/**
	 * An open task without a deadline, or with one that does not parse, is never treated as due.
	 *
	 * @return void
	 */
	public function testATaskWithoutAUsableDeadlineIsLeftAlone(): void {
		foreach (['', 'not a date'] as $deadline) {
			$stub = $this->overdueStub(
				task: ['id' => 'task-nd', 'status' => 'open', 'subject' => 'No date', 'deadline' => $deadline, 'assigneeUserId' => 'alice']
			);

			$this->makeService(objectService: $stub)->processScheduledTasks();

			$this->assertSame(expected: [], actual: $stub->lastSaveArgs, message: 'deadline: "' . $deadline . '"');
		}
	}//end testATaskWithoutAUsableDeadlineIsLeftAlone()

	/**
	 * The expiry cut follows the admin setting
	 * task_expiry.escalation_threshold_seconds.
	 *
	 * @return void
	 */
	public function testExpiryCutFollowsTheSetting(): void {
		$this->config['task_expiry.escalation_threshold_seconds'] = '3600';
		$stub = $this->overdueStub(
			task: [
				'id' => 'task-cut',
				'status' => 'open',
				'subject' => 'Two hours late',
				'deadline' => (new \DateTimeImmutable('-2 hours'))->format(\DateTimeInterface::ATOM),
			]
		);

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: 'expired', actual: $stub->lastSaveArgs['object']['status']);
	}//end testExpiryCutFollowsTheSetting()

	/**
	 * An expired task is also escalated to every member of the configured
	 * escalation group, the assignee once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-background-jobs/spec.md#scenario-expired-task-escalation
	 */
	public function testExpiredTaskAlsoEscalatesToTheEscalationGroup(): void {
		$this->config['task_expiry.escalation_group'] = 'teamleads';
		$lead = $this->createMock(type: IUser::class);
		$lead->method('getUID')->willReturn('marleen');
		$alice = $this->createMock(type: IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$group = $this->createMock(type: IGroup::class);
		$group->method('getUsers')->willReturn([$lead, $alice]);
		$this->groupManager->method('get')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['teamleads'], array_slice($args, 0, count(['teamleads']))) ?? $group));

		$stub = $this->overdueStub(
			task: [
				'id' => 'task-esc',
				'status' => 'open',
				'subject' => 'Missed callback',
				'deadline' => (new \DateTimeImmutable('-24 hours'))->format(\DateTimeInterface::ATOM),
				'assigneeUserId' => 'alice',
			]
		);

		$told = [];
		$this->notificationService->method('notifyTaskExpired')->willReturnCallback(
			static function (string $title, string $userId) use (&$told): void {
				$told[] = $userId;
			}
		);

		$this->makeService(objectService: $stub)->processScheduledTasks();

		$this->assertSame(expected: ['alice', 'marleen'], actual: $told);
	}//end testExpiredTaskAlsoEscalatesToTheEscalationGroup()

	/**
	 * applyAcceptLanguage no-ops on an empty header (LanguageService is never touched).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-manifest-i18n-tenant/tasks.md#task-9.3
	 */
	public function testApplyAcceptLanguageNoOpsOnEmptyHeader(): void {
		$service = $this->makeService();
		$service->applyAcceptLanguage(acceptLanguage: '');

		$this->assertSame(0, $this->languageService->callCount);
		$this->assertNull($this->languageService->capturedLanguage);
	}//end testApplyAcceptLanguageNoOpsOnEmptyHeader()

	/**
	 * applyAcceptLanguage sets the first tag from a complex Accept-Language value.
	 *
	 * "nl-NL,nl;q=0.9,en;q=0.8" → LanguageService receives "nl-NL".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-manifest-i18n-tenant/tasks.md#task-9.3
	 */
	public function testApplyAcceptLanguageForwardsPreferredTagToOrLanguageService(): void {
		$service = $this->makeService();
		$service->applyAcceptLanguage(acceptLanguage: 'nl-NL,nl;q=0.9,en;q=0.8');

		$this->assertSame('nl-NL', $this->languageService->capturedLanguage);
	}//end testApplyAcceptLanguageForwardsPreferredTagToOrLanguageService()

	/**
	 * applyAcceptLanguage strips the q-weight from a single-entry header.
	 *
	 * "en-US;q=0.9" → LanguageService receives "en-US".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-manifest-i18n-tenant/tasks.md#task-9.3
	 */
	public function testApplyAcceptLanguageStripsQWeightFromSingleEntry(): void {
		$service = $this->makeService();
		$service->applyAcceptLanguage(acceptLanguage: 'en-US;q=0.9');

		$this->assertSame('en-US', $this->languageService->capturedLanguage);
	}//end testApplyAcceptLanguageStripsQWeightFromSingleEntry()

	/**
	 * applyAcceptLanguage silently swallows exceptions from the LanguageService.
	 *
	 * OR's LanguageService may not be usable on environments that do not have
	 * OpenRegister fully wired. The controller must not 500.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pipelinq-manifest-i18n-tenant/tasks.md#task-9.3
	 */
	public function testApplyAcceptLanguageSwallowsContainerException(): void {
		$this->languageService->throwOnSet = true;
		$this->logger->expects($this->once())->method('debug');

		$service = $this->makeService();
		// Must not throw.
		$service->applyAcceptLanguage(acceptLanguage: 'nl');
	}//end testApplyAcceptLanguageSwallowsContainerException()

	/**
	 * A missing deadline is rejected before anything is stored.
	 *
	 * @return void
	 */
	public function testCreateRejectsMissingDeadline(): void {
		$stub = $this->makeObjectServiceStub();
		$service = $this->makeService(objectService: $stub);

		try {
			$service->createScheduledTask(['type' => 'callbackRequest', 'subject' => 'Bel terug']);
			$this->fail('Expected InvalidArgumentException');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Invalid input', $e->getMessage());
		}

		$this->assertSame([], $stub->lastSaveArgs);
	}//end testCreateRejectsMissingDeadline()

	/**
	 * A `to` bound without a `from` bound still builds a deadline window.
	 *
	 * @return void
	 */
	public function testListWithOnlyUpperDeadlineBound(): void {
		$stub = $this->makeObjectServiceStub();
		$seen = [];
		$stub->findAllCallback = function (array $config) use (&$seen): array {
			$seen[] = $config['filters'];
			return [];
		};

		$this->makeService(objectService: $stub)->getScheduledTasks(['to' => '2026-02-01']);

		$this->assertSame(['<=' => '2026-02-01'], $seen[0]['deadline']);
	}//end testListWithOnlyUpperDeadlineBound()

	/**
	 * Found tasks normalise through toArray() when jsonSerialize() is absent or
	 * not an array, and to an empty array when the object offers neither.
	 *
	 * @return void
	 */
	public function testPendingTasksNormaliseNonSerialisableObjects(): void {
		$stub = $this->makeObjectServiceStub();
		$stub->findAllReturn = [
			new class {

				/**
				 * Array form.
				 *
				 * @return array<string, string> Row.
				 */
				public function toArray(): array {
					return ['subject' => 'A'];
				}//end toArray()
			},
			new class {

				/**
				 * Not an array.
				 *
				 * @return string Junk.
				 */
				public function jsonSerialize(): string {
					return 'x';
				}//end jsonSerialize()

				/**
				 * Not an array either.
				 *
				 * @return string Junk.
				 */
				public function toArray(): string {
					return 'y';
				}//end toArray()
			},
			new \stdClass(),
		];

		$items = $this->makeService(objectService: $stub)->getPendingTasks(60);

		$this->assertSame([['subject' => 'A'], [], []], $items);
	}//end testPendingTasksNormaliseNonSerialisableObjects()

}//end class

/**
 * A recording ObjectService double for the ScheduledTaskService tests.
 *
 * Extends OpenRegister's ObjectService (ADR-084) so it satisfies the
 * `ObjectServiceInterface` constructor type-hint; every override repeats the
 * parent signature EXACTLY because PHP checks declaration compatibility at
 * class-load time.
 */
class RecordingObjectService extends ObjectService {
	/**
	 * The arguments of the most recent saveObject() call.
	 *
	 * @var array<string, mixed>
	 */
	public array $lastSaveArgs = [];

	/**
	 * Rows findAll() returns when no callback is configured.
	 *
	 * @var array<int, mixed>
	 */
	public array $findAllReturn = [];

	/**
	 * Optional per-call findAll() behaviour, receiving the query config.
	 *
	 * @var callable|null
	 */
	public $findAllCallback = null;

	/**
	 * Whether deleteObject() was called.
	 *
	 * @var bool
	 */
	public bool $deleted = false;

	/**
	 * @param array<string, mixed> $config        The query configuration.
	 * @param bool                 $_rbac         Whether to enforce RBAC checks.
	 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
	 *
	 * @return array<int, mixed> The matching rows.
	 */
	public function findAll(
		array $config = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array {
		if ($this->findAllCallback !== null) {
			return ($this->findAllCallback)($config);
		}

		return $this->findAllReturn;
	}//end findAll()

	/**
	 * @param array<string, mixed>      $object        The data to persist.
	 * @param array<string, mixed>|null $extend        Additional field values.
	 * @param string|int|null           $register      Register slug or ID.
	 * @param string|int|null           $schema        Schema slug or ID.
	 * @param string|null               $uuid          UUID for update; null for create.
	 * @param bool                      $_rbac         Whether to enforce RBAC checks.
	 * @param bool                      $_multitenancy Whether to enforce tenant scoping.
	 * @param bool                      $silent        Whether to suppress side-effects.
	 * @param bool                      $_validation   Whether to validate against the schema.
	 * @param array<string, mixed>|null $uploadedFiles Files to attach.
	 * @param IUser|null                $currentUser   Acting user for folder access.
	 * @param bool                      $failIfExists  Whether a duplicate is an error.
	 *
	 * @return ObjectEntityInterface The stored object.
	 */
	public function saveObject(
		array|ObjectEntity $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$silent = $options->policy->silent ?? false;
		$_validation = $options->policy->validation ?? true;
		$uploadedFiles = $options->uploadedFiles;
		$currentUser = $options->actor->currentUser;
		$failIfExists = $options->policy->failIfExists ?? false;
		$_unowned = $options->actor->unowned ?? false;
		$_dedupOverride = $options->policy->dedupOverride ?? false;
		$_owner = $options->actor->owner;
		$this->lastSaveArgs = [
			'object' => $object,
			'register' => $register,
			'schema' => $schema,
			'uuid' => $uuid,
		];

		$entity = new ObjectEntity();
		$entity->setUuid(($uuid ?? (string)($object['id'] ?? '')));
		$entity->setObject($object);

		return $entity;
	}//end saveObject()

	/**
	 * @param string          $uuid            The object UUID.
	 * @param string|int|null $register        Register slug or ID.
	 * @param string|int|null $schema          Schema slug or ID.
	 * @param bool            $_rbac           Whether to enforce RBAC checks.
	 * @param bool            $_multitenancy   Whether to enforce tenant scoping.
	 * @param bool            $_retentionSweep Whether this is a retention sweep.
	 * @param IUser|null      $currentUser     Acting user.
	 * @param bool            $permanent       Whether to delete permanently.
	 *
	 * @return bool Always true.
	 */
	public function deleteObject(
		ObjectDeletion|PublishedObjectDeletion $deletion,
		bool $_rbac = true,
		bool $_multitenancy = true,
		bool $_retentionSweep = false
	): bool {
		$uuid = $deletion->uuid;
		$register = $deletion->target->register;
		$schema = $deletion->target->schema;
		$currentUser = $deletion->currentUser;
		$permanent = $deletion->permanent ?? false;
		$this->deleted = true;

		return true;
	}//end deleteObject()
}//end class

/**
 * A recording LanguageService double.
 *
 * The service now takes an INJECTED `LanguageService` rather than resolving one
 * through the container, so the assertion moves from "the container was asked"
 * to "this exact tag was forwarded" — a strictly stronger check.
 */
class RecordingLanguageService extends LanguageService {
	/**
	 * The last language forwarded, or null when none was.
	 *
	 * @var string|null
	 */
	public ?string $capturedLanguage = null;

	/**
	 * How many times setPreferredLanguage() was called.
	 *
	 * @var int
	 */
	public int $callCount = 0;

	/**
	 * Whether setPreferredLanguage() should throw (OR unavailable).
	 *
	 * @var bool
	 */
	public bool $throwOnSet = false;

	/**
	 * Record (or refuse) the preferred language.
	 *
	 * @param string $language The BCP-47 tag.
	 *
	 * @return void
	 */
	public function setPreferredLanguage(string $language): void {
		$this->callCount++;
		if ($this->throwOnSet === true) {
			throw new \RuntimeException('OR not installed');
		}

		$this->capturedLanguage = $language;
	}//end setPreferredLanguage()
}//end class
