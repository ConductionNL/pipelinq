<?php

/**
 * Pipelinq BudgetService.
 *
 * Per-tenant, per-provider send-budget enforcement for messaging
 * channels (WhatsApp / SMS). canSend() is the gate placed in front of
 * every outbound provider call; recordSend() advances the running
 * counters; the daily BudgetPeriodResetJob rolls the period
 * boundary.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BudgetServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCA\Pipelinq\Service\Support\SchemaRowArrays;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * BudgetService — hard-stop / alert-only budget enforcement.
 *
 * Public entry points:
 * - canSend(tenantId, providerId, estimatedCostEur) — boolean
 *   gate; returns false only when a hardStop budget would be
 *   breached by this send.
 * - recordSend(tenantId, providerId, costEur) — advances counters
 *   post-provider success and fires the one-per-period soft-alert
 *   when crossing alertThresholdPct.
 * - resetPeriods() — invoked by BudgetPeriodResetJob; rolls every
 *   budget row whose periodResetAt has passed.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Budget gating spans many period/threshold branches; complexity is inherent.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The budget row, its alert and the cost it counts are its whole job.
 */
class BudgetService implements BudgetServiceInterface {
	use PayloadToArray;
	use ConfiguredRegisterSlug;
	use SavedPayloadId;
	use ContainerObjectService;
	use SchemaRowArrays;

	/**
	 * Default messageSendBudget schema slug.
	 */
	private const DEFAULT_SCHEMA_SLUG = 'messageSendBudget';

	/**
	 * Default pipelinq register slug.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig App config.
	 * @param NotificationService $notificationService Admin notifications.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private NotificationService $notificationService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether a send may proceed under the budget for this provider.
	 *
	 * @param string $tenantId Tenant id.
	 * @param string $providerId Provider UUID.
	 * @param float $estimatedCostEur Estimated cost in EUR (may be 0).
	 *
	 * @return bool True when allowed (no budget, soft-limit, or
	 *              hard-limit not yet reached).
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function canSend(string $tenantId, string $providerId, float $estimatedCostEur = 0.0): bool {
		$budget = $this->loadBudget(tenantId: $tenantId, providerId: $providerId);
		if ($budget === null) {
			return true;
		}

		$hardStop = (bool)($budget['hardStop'] ?? false);
		if ($hardStop === false) {
			return true;
		}

		$maxMessages = (int)($budget['maxMessages'] ?? 0);
		$currentMsgs = (int)($budget['currentPeriodMessages'] ?? 0);
		$maxCostEur = (float)($budget['maxCostEur'] ?? 0);
		$currentEur = (float)($budget['currentPeriodCostEur'] ?? 0);

		if (self::exceeds(limit: $maxMessages, after: ($currentMsgs + 1)) === true) {
			return false;
		}

		return self::exceeds(limit: $maxCostEur, after: ($currentEur + $estimatedCostEur)) === false;
	}//end canSend()

	/**
	 * Whether an amount after sending goes over a limit; a limit of zero or less means no limit.
	 *
	 * @param int|float $limit The limit for the period.
	 * @param int|float $after The amount for the period after this message.
	 *
	 * @return bool True when the limit is set and would be exceeded.
	 */
	private static function exceeds(int|float $limit, int|float $after): bool {
		return $limit > 0 && $after > $limit;
	}//end exceeds()

	/**
	 * Record a successful send against the budget.
	 *
	 * Advances `currentPeriodMessages` and `currentPeriodCostEur`,
	 * fires the one-per-period soft-alert when crossing
	 * `alertThresholdPct`, and persists the updated row.
	 *
	 * @param string $tenantId Tenant id.
	 * @param string $providerId Provider UUID.
	 * @param float $costEur Realised cost in EUR (may be 0).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function recordSend(string $tenantId, string $providerId, float $costEur = 0.0): void {
		$budget = $this->loadBudget(tenantId: $tenantId, providerId: $providerId);
		if ($budget === null) {
			return;
		}

		$newMessages = ((int)($budget['currentPeriodMessages'] ?? 0)) + 1;
		$newCost = ((float)($budget['currentPeriodCostEur'] ?? 0)) + $costEur;

		$payload = $budget;
		$payload['currentPeriodMessages'] = $newMessages;
		$payload['currentPeriodCostEur'] = $newCost;

		if ($this->crossesAlertThreshold(budget: $budget, newMessages: $newMessages, newCost: $newCost) === true) {
			$payload['alertedAtPeriodStart'] = $this->nowIso();
			$this->fireAlert(tenantId: $tenantId, providerId: $providerId, budget: $payload);
		}

		$this->saveObject(payload: $payload, id: $this->extractId(payload: $budget));
	}//end recordSend()

	/**
	 * Add a delivered message's realised cost to the provider's budget.
	 *
	 * The message itself was counted when it was sent, so only
	 * `currentPeriodCostEur` grows here. The soft-alert fires once per period,
	 * as for a send.
	 *
	 * @param ProviderCost $charge The tenant, provider and EUR cost.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function recordCost(ProviderCost $charge): void {
		$budget = $this->loadBudget(tenantId: $charge->tenantId, providerId: $charge->providerId);
		if ($budget === null || $charge->costEur <= 0.0) {
			return;
		}

		$payload = $budget;
		$payload['currentPeriodCostEur'] = (((float)($budget['currentPeriodCostEur'] ?? 0)) + $charge->costEur);
		$this->saveObject(payload: $this->withAlert(charge: $charge, payload: $payload), id: $this->extractId(payload: $budget));
	}//end recordCost()

	/**
	 * The budget row, stamped as alerted (and the alert fired) when its cost crosses the threshold.
	 *
	 * @param ProviderCost         $charge  The cost just added.
	 * @param array<string, mixed> $payload The budget row with the cost added.
	 *
	 * @return array<string, mixed> The row to save.
	 */
	private function withAlert(ProviderCost $charge, array $payload): array {
		$messages = (int)($payload['currentPeriodMessages'] ?? 0);
		if ($this->crossesAlertThreshold(budget: $payload, newMessages: $messages, newCost: (float)$payload['currentPeriodCostEur']) === false) {
			return $payload;
		}

		$payload['alertedAtPeriodStart'] = $this->nowIso();
		$this->fireAlert(tenantId: $charge->tenantId, providerId: $charge->providerId, budget: $payload);
		return $payload;
	}//end withAlert()

	/**
	 * Whether this send crosses the alert threshold (messages or cost) for the first time this period.
	 *
	 * Soft-alert: fire exactly once per period when crossing the
	 * threshold (either messages or cost).
	 *
	 * @param array<string, mixed> $budget The budget before this send.
	 * @param int $newMessages The message count including this send.
	 * @param float $newCost The cost including this send.
	 *
	 * @return bool True when the alert should fire.
	 */
	private function crossesAlertThreshold(array $budget, int $newMessages, float $newCost): bool {
		$maxMessages = (int)($budget['maxMessages'] ?? 0);
		$maxCost = (float)($budget['maxCostEur'] ?? 0);
		$thresholdPct = (float)($budget['alertThresholdPct'] ?? 0.8);
		$alertedAt = (string)($budget['alertedAtPeriodStart'] ?? '');
		if ($alertedAt !== '') {
			return false;
		}

		if ($maxMessages > 0 && $newMessages >= (int)ceil((float)$maxMessages * $thresholdPct)) {
			return true;
		}

		return $maxCost > 0 && $newCost >= ($maxCost * $thresholdPct);
	}//end crossesAlertThreshold()

	/**
	 * Roll every budget row whose period has passed.
	 *
	 * Resets `currentPeriodMessages` / `currentPeriodCostEur` to 0,
	 * clears `alertedAtPeriodStart` and advances `periodResetAt` by
	 * the period.
	 *
	 * @return int Number of rows reset.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	#[Override]
	public function resetPeriods(): int {
		$rows = $this->loadAllBudgets();
		if ($rows === []) {
			return 0;
		}

		$reset = 0;
		$now = gmdate('Y-m-d\TH:i:s\Z');
		foreach ($rows as $row) {
			$resetAt = (string)($row['periodResetAt'] ?? '');
			if ($this->isDue(resetAt: $resetAt, now: $now) === false) {
				continue;
			}

			$this->rollPeriod(row: $row, resetAt: $resetAt);
			$reset++;
		}

		return $reset;
	}//end resetPeriods()

	/**
	 * Whether a budget period has reached its reset time.
	 *
	 * @param string $resetAt When the period resets, or '' when it never does.
	 * @param string $now     The current UTC time in the same format.
	 *
	 * @return bool True when the period is due.
	 */
	private function isDue(string $resetAt, string $now): bool {
		return $resetAt !== '' && strcmp($resetAt, $now) <= 0;
	}//end isDue()

	/**
	 * Zero one budget row's period counters and move its reset date on.
	 *
	 * @param array<string, mixed> $row     The budget row whose period has passed.
	 * @param string               $resetAt The row's current reset date.
	 *
	 * @return void
	 */
	private function rollPeriod(array $row, string $resetAt): void {
		$payload = $row;
		$payload['currentPeriodMessages'] = 0;
		$payload['currentPeriodCostEur'] = 0;
		$payload['alertedAtPeriodStart'] = '';
		$payload['periodResetAt'] = $this->advancePeriod(
			from: $resetAt,
			period: (string)($row['period'] ?? 'monthly'),
		);

		$this->saveObject(payload: $payload, id: $this->extractId(payload: $row));
	}//end rollPeriod()

	/**
	 * Load the active budget row for a tenant + provider pair.
	 *
	 * @param string $tenantId Tenant id.
	 * @param string $providerId Provider UUID.
	 *
	 * @return array<string, mixed>|null Budget row or null.
	 */
	private function loadBudget(string $tenantId, string $providerId): ?array {
		if ($tenantId === '' || $providerId === '') {
			return null;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		return $this->firstBudget(rows: $this->findBudgetRows(objectService: $objectService, tenantId: $tenantId, providerId: $providerId));
	}//end loadBudget()

	/**
	 * Read the budget rows of a tenant and provider; null (logged) when the read fails.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $tenantId The tenant id.
	 * @param string $providerId The provider id.
	 *
	 * @return mixed The rows, or null.
	 */
	private function findBudgetRows(object $objectService, string $tenantId, string $providerId) {
		return $this->findSchemaRows(
			objectService: $objectService,
			filters: ['tenantId' => $tenantId, 'providerId' => $providerId],
			failure: 'BudgetService.loadBudget: findAll failed',
			context: ['tenantId' => $tenantId, 'providerId' => $providerId]
		);
	}//end findBudgetRows()

	/**
	 * The first budget row as an array, or null when there is none.
	 *
	 * @param mixed $rows The rows.
	 *
	 * @return array<string, mixed>|null The budget.
	 */
	private function firstBudget($rows): array|null {
		if ($rows === null || $rows === []) {
			return null;
		}

		$first = $rows[0];
		return $this->toArray(value: $first);
	}//end firstBudget()

	/**
	 * Load every budget row.
	 *
	 * @return array<int, array<string, mixed>> All budgets.
	 */
	private function loadAllBudgets(): array {
		return $this->schemaRowArrays(filters: [], failure: 'BudgetService.loadAllBudgets: findAll failed', context: []);
	}//end loadAllBudgets()

	/**
	 * The save options for the budget schema, targeting an existing row when an id is given.
	 *
	 * @param string $id Existing id or empty.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(string $id): ObjectSaveOptions {
		$saveUuid = null;
		if ($id !== '') {
			$saveUuid = $id;
		}

		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $this->getRegisterSlug(), schema: $this->getSchemaSlug()),
			uuid: $saveUuid
		);
	}//end saveOptions()

	/**
	 * Persist a budget payload.
	 *
	 * Return value is available for callers that need the saved row (e.g. to
	 * read back the auto-assigned id); the two current call sites discard it.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @param string $id Existing id or empty.
	 *
	 * @return array<string, mixed>|null Saved row.
	 *
	 * @psalm-suppress UnusedReturnValue — callers at saveBudget / applyPeriodReset
	 *   intentionally discard the saved row; the return type is kept for future callers.
	 */
	private function saveObject(array $payload, string $id = ''): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$saved = $objectService->saveObject(object: $payload, options: $this->saveOptions(id: $id));
		} catch (Throwable $e) {
			$this->logger->warning(
				'BudgetService.saveObject: save failed',
				['id' => $id, 'exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(value: $saved);
	}//end saveObject()

	/**
	 * Fire the soft-alert (one per period) to admins.
	 *
	 * @param string $tenantId Tenant id.
	 * @param string $providerId Provider UUID.
	 * @param array<string, mixed> $budget Budget snapshot.
	 *
	 * @return void
	 */
	private function fireAlert(string $tenantId, string $providerId, array $budget): void {
		try {
			$this->notificationService->sendNotification(
				userId: 'admin',
				subject: 'messaging_budget_threshold',
				parameters: [
					'tenantId' => $tenantId,
					'providerId' => $providerId,
					'period' => (string)($budget['period'] ?? 'monthly'),
					'messages' => (int)($budget['currentPeriodMessages'] ?? 0),
					'costEur' => (float)($budget['currentPeriodCostEur'] ?? 0),
				],
				objectType: 'messageSendBudget',
				objectId: $this->extractId(payload: $budget),
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BudgetService.fireAlert: notification failed',
				['tenantId' => $tenantId, 'exception' => $e->getMessage()]
			);
		}
	}//end fireAlert()

	/**
	 * Advance an ISO 8601 timestamp by a period.
	 *
	 * @param string $from Current periodResetAt.
	 * @param string $period `daily` / `weekly` / `monthly`.
	 *
	 * @return string Next periodResetAt.
	 */
	private function advancePeriod(string $from, string $period): string {
		$modifier = match ($period) {
			'daily' => '+1 day',
			'weekly' => '+1 week',
			default => '+1 month',
		};

		try {
			$dateTime = new DateTimeImmutable($from, new DateTimeZone('UTC'));
			return $dateTime->modify($modifier)->format('Y-m-d\TH:i:s\Z');
		} catch (Throwable $e) {
			$this->logger->warning(
				'BudgetService.advancePeriod: parse failed',
				['from' => $from, 'period' => $period, 'exception' => $e->getMessage()]
			);
			return gmdate('Y-m-d\TH:i:s\Z', (time() + (30 * 86400)));
		}
	}//end advancePeriod()

	/**
	 * Schema slug (app-config overridable).
	 *
	 * @return string Slug.
	 */
	private function getSchemaSlug(): string {
		$slug = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'messageSendBudget_schema',
			''
		);

		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_SCHEMA_SLUG;
	}//end getSchemaSlug()

	/**
	 * Current ISO 8601 UTC timestamp.
	 *
	 * @return string Timestamp.
	 */
	private function nowIso(): string {
		return gmdate('Y-m-d\TH:i:s\Z');
	}//end nowIso()
}//end class
