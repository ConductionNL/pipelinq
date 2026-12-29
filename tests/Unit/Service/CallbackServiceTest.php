<?php

/**
 * Unit tests for CallbackService.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CallbackService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for CallbackService.
 */
class CallbackServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var CallbackService
	 */
	private CallbackService $service;

	/**
	 * Mock group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Mock user.
	 *
	 * @var IUser&MockObject
	 */
	private IUser $user;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);

		$this->user->method('getUID')->willReturn('agent-001');
		$this->userSession->method('getUser')->willReturn($this->user);

		$this->service = new CallbackService($this->groupManager,
			$this->userSession,
			$this->logger,
		);
	}//end setUp()

	/**
	 * Test that addAttempt appends an entry to the attempts array.
	 *
	 * @return void
	 */
	public function testAddAttemptAppendsEntry(): void {
		$taskData = ['attempts' => []];
		$result = $this->service->addAttempt($taskData, 'niet_bereikbaar', 'Voicemail ingesproken');

		$this->assertCount(1, $result['attempts']);
		$this->assertSame('niet_bereikbaar', $result['attempts'][0]['result']);
		$this->assertSame('Voicemail ingesproken', $result['attempts'][0]['notes']);
		$this->assertSame('agent-001', $result['attempts'][0]['agentUserId']);
		$this->assertArrayHasKey('timestamp', $result['attempts'][0]);
	}//end testAddAttemptAppendsEntry()

	/**
	 * Test that addAttempt preserves existing attempts.
	 *
	 * @return void
	 */
	public function testAddAttemptPreservesExisting(): void {
		$taskData = [
			'attempts' => [
				['timestamp' => '2024-01-01T10:00:00+00:00', 'result' => 'niet_bereikbaar', 'notes' => ''],
			],
		];
		$result = $this->service->addAttempt($taskData, 'bereikt', 'Burger gesproken');

		$this->assertCount(2, $result['attempts']);
		$this->assertSame('niet_bereikbaar', $result['attempts'][0]['result']);
		$this->assertSame('bereikt', $result['attempts'][1]['result']);
	}//end testAddAttemptPreservesExisting()

	/**
	 * Test that addAttempt handles missing attempts key.
	 *
	 * @return void
	 */
	public function testAddAttemptHandlesMissingAttemptsKey(): void {
		$taskData = ['subject' => 'Test'];
		$result = $this->service->addAttempt($taskData, 'niet_bereikbaar');

		$this->assertCount(1, $result['attempts']);
	}//end testAddAttemptHandlesMissingAttemptsKey()

	/**
	 * The task keeps the latest attempt's time and result as plain fields, for the citizen rule to watch.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#scenario-notify-citizen-that-callback-was-attempted
	 *
	 * @return void
	 */
	public function testAddAttemptKeepsTheLatestAttemptAsPlainFields(): void {
		$taskData = [
			'lastAttemptAt' => '2024-01-01T10:00:00+00:00',
			'lastAttemptResult' => 'bereikt',
			'attempts' => [
				['timestamp' => '2024-01-01T10:00:00+00:00', 'result' => 'bereikt', 'notes' => ''],
			],
		];
		$result = $this->service->addAttempt(taskData: $taskData, result: 'niet_bereikbaar');

		$this->assertSame(expected: 'niet_bereikbaar', actual: $result['lastAttemptResult']);
		$this->assertSame(expected: $result['attempts'][1]['timestamp'], actual: $result['lastAttemptAt']);
		$this->assertNotSame(expected: '2024-01-01T10:00:00+00:00', actual: $result['lastAttemptAt']);
	}//end testAddAttemptKeepsTheLatestAttemptAsPlainFields()

	/**
	 * Test threshold reached with 3 unsuccessful attempts.
	 *
	 * @return void
	 */
	public function testIsAttemptThresholdReachedTrue(): void {
		$taskData = [
			'attempts' => [
				['result' => 'niet_bereikbaar'],
				['result' => 'niet_bereikt'],
				['result' => 'geen_gehoor'],
			],
		];

		$this->assertTrue($this->service->isAttemptThresholdReached($taskData));
	}//end testIsAttemptThresholdReachedTrue()

	/**
	 * Test threshold not reached with fewer than 3 unsuccessful attempts.
	 *
	 * @return void
	 */
	public function testIsAttemptThresholdReachedFalse(): void {
		$taskData = [
			'attempts' => [
				['result' => 'niet_bereikbaar'],
				['result' => 'bereikt'],
				['result' => 'niet_bereikt'],
			],
		];

		$this->assertFalse($this->service->isAttemptThresholdReached($taskData));
	}//end testIsAttemptThresholdReachedFalse()

	/**
	 * Test threshold with empty attempts.
	 *
	 * @return void
	 */
	public function testIsAttemptThresholdReachedEmpty(): void {
		$this->assertFalse($this->service->isAttemptThresholdReached(['attempts' => []]));
	}//end testIsAttemptThresholdReachedEmpty()

	/**
	 * Test validateClaim eligible when user is in assigned group.
	 *
	 * @return void
	 */
	public function testValidateClaimEligible(): void {
		$taskData = ['assigneeGroupId' => 'afdeling-burgerzaken', 'assigneeUserId' => null];
		$this->groupManager->method('isInGroup')->with('agent-001', 'afdeling-burgerzaken')->willReturn(true);

		$result = $this->service->validateClaim($taskData);

		$this->assertTrue($result['eligible']);
	}//end testValidateClaimEligible()

	/**
	 * Test validateClaim ineligible when user is not in group.
	 *
	 * @return void
	 */
	public function testValidateClaimNotInGroup(): void {
		$taskData = ['assigneeGroupId' => 'afdeling-vergunningen', 'assigneeUserId' => null];
		$this->groupManager->method('isInGroup')->with('agent-001', 'afdeling-vergunningen')->willReturn(false);

		$result = $this->service->validateClaim($taskData);

		$this->assertFalse($result['eligible']);
		$this->assertStringContainsString('not a member', $result['reason']);
	}//end testValidateClaimNotInGroup()

	/**
	 * Test validateClaim fails when task already claimed.
	 *
	 * @return void
	 */
	public function testValidateClaimAlreadyClaimed(): void {
		$taskData = ['assigneeGroupId' => 'group-1', 'assigneeUserId' => 'other-user'];

		$result = $this->service->validateClaim($taskData);

		$this->assertFalse($result['eligible']);
		$this->assertStringContainsString('already claimed', $result['reason']);
	}//end testValidateClaimAlreadyClaimed()

	/**
	 * Test validateClaim fails when no group assigned.
	 *
	 * @return void
	 */
	public function testValidateClaimNoGroup(): void {
		$taskData = ['assigneeGroupId' => null, 'assigneeUserId' => null];

		$result = $this->service->validateClaim($taskData);

		$this->assertFalse($result['eligible']);
		$this->assertStringContainsString('not assigned to a group', $result['reason']);
	}//end testValidateClaimNoGroup()

	/**
	 * Test valid status transition from open to in_behandeling.
	 *
	 * @return void
	 */
	public function testValidateStatusTransitionValid(): void {
		$result = $this->service->validateStatusTransition('open', 'in_progress');
		$this->assertTrue($result['valid']);
	}//end testValidateStatusTransitionValid()

	/**
	 * Test valid status transition from in_behandeling to afgerond.
	 *
	 * @return void
	 */
	public function testValidateStatusTransitionToAfgerond(): void {
		$result = $this->service->validateStatusTransition('in_progress', 'completed');
		$this->assertTrue($result['valid']);
	}//end testValidateStatusTransitionToAfgerond()

	/**
	 * Test invalid status transition from open to afgerond (skip).
	 *
	 * @return void
	 */
	public function testValidateStatusTransitionInvalid(): void {
		$result = $this->service->validateStatusTransition('open', 'completed');

		$this->assertFalse($result['valid']);
		$this->assertStringContainsString('not allowed', $result['reason']);
	}//end testValidateStatusTransitionInvalid()

	/**
	 * Test valid reopen transition from afgerond to open.
	 *
	 * @return void
	 */
	public function testValidateStatusTransitionReopen(): void {
		$result = $this->service->validateStatusTransition('completed', 'open');
		$this->assertTrue($result['valid']);
	}//end testValidateStatusTransitionReopen()

	/**
	 * Exactly five moves are allowed: open to in progress, in progress to completed
	 * or expired, and a reopen from completed or expired; every other pair is refused.
	 *
	 * @return void
	 */
	public function testExactlyTheDocumentedTransitionsAreAllowed(): void {
		$allowed  = [
			'open>in_progress',
			'in_progress>completed',
			'in_progress>expired',
			'completed>open',
			'expired>open',
		];
		$statuses = ['open', 'in_progress', 'completed', 'expired'];
		$accepted = [];
		foreach ($statuses as $from) {
			foreach ($statuses as $to) {
				if ($this->service->validateStatusTransition($from, $to)['valid'] === true) {
					$accepted[] = $from.'>'.$to;
				}
			}
		}

		$this->assertSame(expected: $allowed, actual: $accepted);
	}//end testExactlyTheDocumentedTransitionsAreAllowed()

	/**
	 * The allowed-transition set is sourced from the Task schema's
	 * x-openregister-lifecycle declaration (ADR-031), not a duplicate PHP map.
	 *
	 * Asserts a transition the schema does NOT declare (open -> verlopen) is
	 * rejected, and that the schema-derived graph equals the documented mirror
	 * constant — proving the declaration drives behavior.
	 *
	 * @return void
	 */
	public function testTransitionGraphIsSourcedFromSchemaDeclaration(): void {
		// open -> verlopen is not declared anywhere; must be rejected.
		$result = $this->service->validateStatusTransition('open', 'expired');
		$this->assertFalse($result['valid']);
		$this->assertStringContainsString('not allowed', $result['reason']);

		// The schema declaration matches the documented mirror constant.
		$graph = (new \OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph(
			settingsDir: __DIR__ . '/../../../lib/Settings'
		))->adjacencyFor(schemaSlug: 'crmTask');
		$this->assertSame(CallbackService::ALLOWED_TRANSITIONS, $graph);
	}//end testTransitionGraphIsSourcedFromSchemaDeclaration()

	/**
	 * Test applyClaim sets current user and updates status.
	 *
	 * @return void
	 */
	public function testApplyClaimSetsUserAndStatus(): void {
		$taskData = ['assigneeGroupId' => 'group-1', 'assigneeUserId' => null, 'status' => 'open'];

		$result = $this->service->applyClaim($taskData);

		$this->assertSame('agent-001', $result['assigneeUserId']);
		$this->assertNull($result['assigneeGroupId']);
		$this->assertSame('in_progress', $result['status']);
	}//end testApplyClaimSetsUserAndStatus()

	/**
	 * Test applyCompletion sets status and timestamps.
	 *
	 * @return void
	 */
	public function testApplyCompletionSetsStatusAndTimestamp(): void {
		$taskData = ['status' => 'in_progress'];

		$result = $this->service->applyCompletion($taskData, 'Burger geinformeerd');

		$this->assertSame('completed', $result['status']);
		$this->assertSame('Burger geinformeerd', $result['resultText']);
		$this->assertArrayHasKey('completedAt', $result);
	}//end testApplyCompletionSetsStatusAndTimestamp()

	/**
	 * Test applyReassignment to user clears group.
	 *
	 * @return void
	 */
	public function testApplyReassignmentToUser(): void {
		$taskData = ['assigneeUserId' => 'old-user', 'assigneeGroupId' => null];

		$result = $this->service->applyReassignment($taskData, 'new-user', 'user');

		$this->assertSame('new-user', $result['assigneeUserId']);
		$this->assertNull($result['assigneeGroupId']);
	}//end testApplyReassignmentToUser()

	/**
	 * Test applyReassignment to group clears user.
	 *
	 * @return void
	 */
	public function testApplyReassignmentToGroup(): void {
		$taskData = ['assigneeUserId' => 'some-user', 'assigneeGroupId' => null];

		$result = $this->service->applyReassignment($taskData, 'new-group', 'group');

		$this->assertNull($result['assigneeUserId']);
		$this->assertSame('new-group', $result['assigneeGroupId']);
	}//end testApplyReassignmentToGroup()

	/**
	 * Golden: every claim refusal and the eligible answer, and the group asked about.
	 *
	 * @return void
	 */
	public function testClaimAnswersExactly(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('agent-1');
		$asked = [];
		$build = function (?\OCP\IUser $sessionUser) use (&$asked): CallbackService {
			$session = $this->createMock(\OCP\IUserSession::class);
			$session->method('getUser')->willReturn($sessionUser);
			$groups = $this->createMock(\OCP\IGroupManager::class);
			$groups->method('isInGroup')->willReturnCallback(
				static function (string $uid, string $group) use (&$asked): bool {
					$asked[] = [$uid, $group];
					return $group === 'kcc';
				}
			);
			return new CallbackService($groups, $session, $this->createMock(\Psr\Log\LoggerInterface::class));
		};

		$this->assertSame(['eligible' => false, 'reason' => 'Task is not assigned to a group'], $build($user)->validateClaim([]));
		$this->assertSame(['eligible' => false, 'reason' => 'Task is not assigned to a group'], $build($user)->validateClaim(['assigneeGroupId' => '']));
		$this->assertSame(['eligible' => false, 'reason' => 'Task is already claimed by a user'], $build($user)->validateClaim(['assigneeGroupId' => 'kcc', 'assigneeUserId' => 'other']));
		$this->assertSame(['eligible' => false, 'reason' => 'No authenticated user'], $build(null)->validateClaim(['assigneeGroupId' => 'kcc']));
		$this->assertSame(['eligible' => false, 'reason' => 'User is not a member of the assigned group'], $build($user)->validateClaim(['assigneeGroupId' => 'sales', 'assigneeUserId' => '']));
		$this->assertSame(['eligible' => true, 'reason' => ''], $build($user)->validateClaim(['assigneeGroupId' => 'kcc']));
		$this->assertSame([['agent-1', 'sales'], ['agent-1', 'kcc']], $asked);
	}//end testClaimAnswersExactly()

	/**
	 * An unreadable schema declaration falls back to the documented transitions.
	 *
	 * @return void
	 */
	public function testAnUnreadableDeclarationFallsBackToTheDocumentedGraph(): void {
		$service = new CallbackService(
			$this->groupManager,
			$this->userSession,
			$this->logger,
			new \OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph(settingsDir: __DIR__ . '/no-such-settings-dir'),
		);

		foreach (CallbackService::ALLOWED_TRANSITIONS as $from => $targets) {
			foreach ($targets as $to) {
				$this->assertTrue($service->validateStatusTransition($from, $to)['valid'], $from . ' -> ' . $to);
			}
		}

		$this->assertFalse($service->validateStatusTransition('open', 'expired')['valid']);
	}//end testAnUnreadableDeclarationFallsBackToTheDocumentedGraph()

	/**
	 * Without a signed-in user a claim changes nothing.
	 *
	 * @return void
	 */
	public function testApplyClaimWithoutAUserLeavesTheTask(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$service = new CallbackService($this->groupManager, $session, $this->logger);
		$task = ['status' => 'open', 'assigneeGroupId' => 'kcc'];

		$this->assertSame($task, $service->applyClaim($task));
	}//end testApplyClaimWithoutAUserLeavesTheTask()
}//end class
