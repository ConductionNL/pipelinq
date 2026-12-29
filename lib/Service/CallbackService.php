<?php

/**
 * Pipelinq CallbackService.
 *
 * Service for callback request (terugbelverzoek) business logic.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTime;
use OCA\Pipelinq\Kernel\Contracts\CallbackServiceInterface;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Service for callback request operations.
 *
 * Handles attempt logging, claim validation, status transitions,
 * and attempt threshold checks for terugbelverzoeken.
 *
 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
 */
class CallbackService implements CallbackServiceInterface {
	/**
	 * Maximum unsuccessful attempts before suggesting closure.
	 *
	 * @var int
	 */
	public const ATTEMPT_THRESHOLD = 3;

	/**
	 * Schema slug whose `x-openregister-lifecycle` declares the Task status graph.
	 *
	 * @var string
	 */
	private const TASK_SCHEMA_SLUG = 'crmTask';

	/**
	 * Fallback status-transition graph used only when the schema declaration is
	 * unreadable. The canonical source of truth is the Task schema's
	 * `x-openregister-lifecycle` annotation (ADR-031); this constant must mirror it.
	 *
	 * Keys are current statuses, values are arrays of allowed target statuses.
	 *
	 * @var array<string, array<string>>
	 */
	public const ALLOWED_TRANSITIONS = [
		'open' => ['in_progress'],
		'in_progress' => ['completed', 'expired'],
		'completed' => ['open'],
		'expired' => ['open'],
	];

	/**
	 * Results considered unsuccessful for threshold counting.
	 *
	 * @var array<string>
	 */
	private const UNSUCCESSFUL_RESULTS = [
		'niet_bereikbaar',
		'niet_bereikt',
		'geen_gehoor',
		'voicemail',
	];

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager The group manager.
	 * @param IUserSession $userSession The user session.
	 * @param LoggerInterface $logger The logger.
	 * @param SchemaLifecycleGraph $lifecycleGraph Reads the Task status graph from its schema.
	 */
	public function __construct(
		private IGroupManager $groupManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private SchemaLifecycleGraph $lifecycleGraph = new SchemaLifecycleGraph(),
	) {
	}//end __construct()

	/**
	 * Resolve the Task status-transition graph from the schema declaration.
	 *
	 * The graph lives in the Task schema's `x-openregister-lifecycle` annotation
	 * (ADR-031), which OpenRegister's LifecycleValidationListener also enforces on
	 * save. Falls back to {@see ALLOWED_TRANSITIONS} only when the declaration is
	 * unreadable, so a broken register file never regresses behavior.
	 *
	 * @return array<string, array<int, string>> The `from => [to, ...]` map.
	 */
	private function transitionGraph(): array {
		$graph = $this->lifecycleGraph->adjacencyFor(schemaSlug: self::TASK_SCHEMA_SLUG);
		if ($graph === []) {
			return self::ALLOWED_TRANSITIONS;
		}

		return $graph;
	}//end transitionGraph()

	/**
	 * Add a callback attempt to a task's attempts array.
	 *
	 * The task also keeps the latest attempt's time and result as plain fields,
	 * so a notification rule can watch them (an array field cannot be watched).
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 * @param string $result The attempt result.
	 * @param string $notes Optional attempt notes.
	 *
	 * @return array<string, mixed> The modified task data with the new attempt.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 * @spec openspec/changes/callback-citizen-notifications/tasks.md#task-1.2
	 */
	#[\Override]
	public function addAttempt(array $taskData, string $result, string $notes = ''): array {
		$attempt = $this->attempt(result: $result, notes: $notes);
		$attempts = $taskData['attempts'] ?? [];
		$attempts[] = $attempt;
		$taskData['attempts'] = $attempts;
		$taskData['lastAttemptAt'] = $attempt['timestamp'];
		$taskData['lastAttemptResult'] = $attempt['result'];

		return $taskData;
	}//end addAttempt()

	/**
	 * One callback attempt, made now by the current user ('system' without one).
	 *
	 * @param string $result The attempt result.
	 * @param string $notes  The attempt notes.
	 *
	 * @return array{timestamp: string, result: string, notes: string, agentUserId: string} The attempt.
	 */
	private function attempt(string $result, string $notes): array {
		$user = $this->userSession->getUser();
		$agentUserId = 'system';
		if ($user !== null) {
			$agentUserId = $user->getUID();
		}

		return [
			'timestamp' => (new DateTime())->format(DateTime::ATOM),
			'result' => $result,
			'notes' => $notes,
			'agentUserId' => $agentUserId,
		];
	}//end attempt()

	/**
	 * Check if the attempt threshold has been reached for a task.
	 *
	 * Counts only unsuccessful attempts (niet_bereikbaar, etc.).
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 *
	 * @return bool True if the threshold has been reached.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function isAttemptThresholdReached(array $taskData): bool {
		$attempts = $taskData['attempts'] ?? [];
		$unsuccessfulCount = 0;

		foreach ($attempts as $attempt) {
			if (in_array($attempt['result'] ?? '', self::UNSUCCESSFUL_RESULTS, true) === true) {
				$unsuccessfulCount++;
			}
		}

		return $unsuccessfulCount >= self::ATTEMPT_THRESHOLD;
	}//end isAttemptThresholdReached()

	/**
	 * Validate whether the current user can claim a group-assigned task.
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 *
	 * @return array{eligible: bool, reason: string} Validation result.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function validateClaim(array $taskData): array {
		$reason = $this->claimRefusal(taskData: $taskData);
		return [
			'eligible' => $reason === '',
			'reason' => $reason,
		];
	}//end validateClaim()

	/**
	 * Why the current user may not claim the task, or '' when they may.
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 *
	 * @return string The refusal reason.
	 */
	private function claimRefusal(array $taskData): string {
		$groupId = $taskData['assigneeGroupId'] ?? null;
		if (empty($groupId) === true) {
			return 'Task is not assigned to a group';
		}

		if (empty($taskData['assigneeUserId']) === false) {
			return 'Task is already claimed by a user';
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'No authenticated user';
		}

		if ($this->groupManager->isInGroup($user->getUID(), $groupId) === false) {
			return 'User is not a member of the assigned group';
		}

		return '';
	}//end claimRefusal()

	/**
	 * Validate whether a status transition is allowed.
	 *
	 * @param string $currentStatus The current task status.
	 * @param string $targetStatus The target task status.
	 *
	 * @return array{valid: bool, reason: string} Validation result.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function validateStatusTransition(string $currentStatus, string $targetStatus): array {
		$graph = $this->transitionGraph();
		$allowed = $graph[$currentStatus] ?? [];

		if (in_array($targetStatus, $allowed, true) === false) {
			return [
				'valid' => false,
				'reason' => "Transition from '{$currentStatus}' to '{$targetStatus}' is not allowed",
			];
		}

		return [
			'valid' => true,
			'reason' => '',
		];
	}//end validateStatusTransition()

	/**
	 * Apply a claim to a task: set the current user as assignee and update status.
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 *
	 * @return array<string, mixed> The modified task data.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function applyClaim(array $taskData): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $taskData;
		}

		$taskData['assigneeUserId'] = $user->getUID();
		$taskData['assigneeGroupId'] = null;
		$taskData['status'] = 'in_progress';

		return $taskData;
	}//end applyClaim()

	/**
	 * Apply completion to a task: set status, completedAt, and resultText.
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 * @param string $resultText The completion result text.
	 *
	 * @return array<string, mixed> The modified task data.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function applyCompletion(array $taskData, string $resultText): array {
		$taskData['status'] = 'completed';
		$taskData['completedAt'] = (new DateTime())->format(DateTime::ATOM);
		$taskData['resultText'] = $resultText;

		return $taskData;
	}//end applyCompletion()

	/**
	 * Apply reassignment to a task.
	 *
	 * @param array<string, mixed> $taskData The task data array.
	 * @param string $assignee The new assignee ID.
	 * @param string $assigneeType The assignee type (user or group).
	 *
	 * @return array<string, mixed> The modified task data.
	 *
	 * @spec openspec/changes/archive/2026-05-31-callback-management/tasks.md#task-1.1
	 */
	#[\Override]
	public function applyReassignment(array $taskData, string $assignee, string $assigneeType): array {
		return array_replace($taskData, self::assigneeFields(assignee: $assignee, assigneeType: $assigneeType));
	}//end applyReassignment()

	/**
	 * The assignee fields of a reassignment: the new assignee set, the other kind cleared.
	 *
	 * @param string $assignee     The new assignee ID.
	 * @param string $assigneeType The assignee type (user or group).
	 *
	 * @return array<string, string|null> The fields, in the order they are written.
	 */
	private static function assigneeFields(string $assignee, string $assigneeType): array {
		if ($assigneeType === 'user') {
			return ['assigneeUserId' => $assignee, 'assigneeGroupId' => null];
		}

		return ['assigneeGroupId' => $assignee, 'assigneeUserId' => null];
	}//end assigneeFields()
}//end class
