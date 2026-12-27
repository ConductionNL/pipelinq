<?php

/**
 * Pipelinq TimeBillingHandoffService.
 *
 * Real emit side of the shillinq time-approval-workflow handoff
 * (time-billing-handoff-emit). Groups approved, un-billed time entries per
 * client + period into an idempotent intake batch and posts it to shillinq's
 * `POST /apps/shillinq/api/billing/time-intake` (shillinq's
 * time-expense-invoice-intake change), same-instance, in the acting user's
 * session, via the app's established container-resolved cross-app pattern
 * (the same `ContainerInterface->get(FQCN)` seam used for OpenRegister's
 * ObjectService — never a `use` import of a shillinq class, so this class
 * loads cleanly whether or not shillinq is installed).
 *
 * Idempotency: the batch id is a deterministic UUIDv5 over (client UUID,
 * period start/end, sorted entry UUIDs) — the same selection always produces
 * the same batchId, so a re-send after an ambiguous failure replays
 * (`duplicated:true`) instead of double-billing. This mirrors the codebase's
 * deterministic-key precedent, `PosBookkeepingService::computeIdempotencyKey()`
 * (`SHA256(zReport.uuid + reportDate)`).
 *
 * Outcome handling: entries are marked `pending` and stamped with the batchId
 * BEFORE the call. On success every entry becomes `synced` with the returned
 * `billingInvoiceId` (whether or not the response was a `duplicated:true`
 * replay — the same status is stored either way). A 409 (batch in-flight)
 * leaves the entries `pending` for a later retry. A 422 (unresolvable
 * organisationRef/rateRef) is terminal-actionable — surfaced with the
 * unmapped client's name, never blind-retried, and the entries also stay
 * `pending` so a corrected mapping can be re-sent under the same
 * deterministic batchId. A transport/5xx/malformed-payload failure marks the
 * entries `failed` and notifies administrators
 * ({@see BillingHandoffNotifier}); per the orchestrator's binding ruling for
 * this slice, the periodic {@see \OCA\Pipelinq\BackgroundJob\BillingHandoffRetryJob}
 * only re-notifies (it never re-attempts the call itself, since it runs
 * without a Nextcloud session and the intake resolves its tenant from one) —
 * the guaranteed re-send path is the manual "Send to billing" action,
 * re-triggered in session context, which recomputes the identical
 * deterministic batchId for the still-unbilled entries.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/specs/time-approval-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TimeBillingHandoffServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\Pipelinq\Service\Support\BuildsBillingPayload;
use OCA\Pipelinq\Service\Support\ResolvesBillingIntake;
use OCA\Pipelinq\Service\Support\MarksBillingEntries;

/**
 * Batches approved time entries and posts them to shillinq's time-intake.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thin cross-app emit service:
 *  OR ObjectService + shillinq's two services, resolved loosely via the
 *  container, plus the notifier/config/session collaborators.
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class TimeBillingHandoffService implements TimeBillingHandoffServiceInterface {
	use BuildsBillingPayload;
	use ResolvesBillingIntake;
	use MarksBillingEntries;
	use CastingPayloadToArray;

	/**
	 * Fixed namespace UUID (RFC 4122 URL namespace) seeding the deterministic
	 * UUIDv5 batch id. Any fixed constant works — it only needs to be stable
	 * across calls, never re-derived from anything shillinq-owned.
	 *
	 * @var string
	 */
	private const BATCH_NAMESPACE_UUID = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

	/**
	 * The billing model this slice supports (matches shillinq's contract).
	 *
	 * @var string
	 */
	private const BILLING_MODEL = 't_and_m';

	/**
	 * The FQCN of shillinq's intake service, resolved loosely via the
	 * container so this class never `use`-imports a shillinq class.
	 *
	 * @var string
	 */
	private const SHILLINQ_INTAKE_SERVICE = 'OCA\\Shillinq\\Service\\TimeIntakeService';

	/**
	 * The FQCN of shillinq's tenant-context resolver, resolved loosely via
	 * the container (mirrors {@see \OCA\Shillinq\Controller\BillingIntakeController::resolveAdministrationId()}).
	 *
	 * @var string
	 */
	private const SHILLINQ_ADMINISTRATION_CONTEXT_SERVICE = 'OCA\\Shillinq\\Service\\AdministrationContextService';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param IAppManager $appManager The app manager (shillinq install/enabled detection).
	 * @param IUserSession $userSession The user session (acting user id).
	 * @param ContainerInterface $container The DI container (OR ObjectService + shillinq seam lookup).
	 * @param BillingHandoffNotifier $notifier The admin failure notifier.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IAppManager $appManager,
		private IUserSession $userSession,
		private ContainerInterface $container,
		private BillingHandoffNotifier $notifier,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether the shillinq time-intake handoff is available right now.
	 *
	 * True only when the `shillinq_time_intake_enabled` flag is on AND the
	 * shillinq app is installed and enabled for the acting user. When false,
	 * callers keep offering the deep-link handoff to the detected Shillinq app
	 * unchanged.
	 *
	 * @return bool Whether the intake emit may be attempted.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	#[\Override]
	public function handoffAvailable(): bool {
		$flag = $this->appConfig->getValueString(AppIdentity::APP_ID, 'shillinq_time_intake_enabled', 'false');
		if ($flag !== 'true') {
			return false;
		}

		try {
			return $this->appManager->isEnabledForUser('shillinq');
		} catch (Throwable $e) {
			return false;
		}
	}//end handoffAvailable()

	/**
	 * Select the approved, un-billed time entries for a client + period.
	 *
	 * Only `status = approved` entries for the given client, with no
	 * `billingInvoiceId` yet, and a `date` inside `[periodStart, periodEnd]`
	 * (inclusive, ISO 8601 date strings) are selected. Sorted by id so the
	 * selection — and therefore the derived batchId — is deterministic.
	 *
	 * @param string $clientId The client UUID.
	 * @param string $periodStart The period start date (ISO 8601, inclusive).
	 * @param string $periodEnd The period end date (ISO 8601, inclusive).
	 *
	 * @return array<int, array<string, mixed>> The selected time entries.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function selectBatch(string $clientId, string $periodStart, string $periodEnd): array {
		if ($clientId === '') {
			return [];
		}

		$rows = $this->readTimeEntryRows(failureMessage: 'TimeBillingHandoffService: failed to read time entries');
		if ($rows === null) {
			return [];
		}

		$period = new ClientBillingPeriod(clientId: $clientId, periodStart: $periodStart, periodEnd: $periodEnd);
		return $this->filterBillableEntries(rows: $rows, period: $period);
	}//end selectBatch()

	/**
	 * Read every time entry row, or null when the store is unavailable or the read fails.
	 *
	 * @param string $failureMessage The warning logged when the read throws.
	 *
	 * @return array<int, mixed>|null The rows, or null when nothing can be read.
	 */
	private function readTimeEntryRows(string $failureMessage): array|null {
		$objectService = $this->objectService();
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			$rows = $objectService->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema]]);
		} catch (Throwable $e) {
			$this->logger->warning($failureMessage, ['exception' => $e->getMessage()]);
			return null;
		}

		return ($rows ?? []);
	}//end readTimeEntryRows()

	/**
	 * Keep the approved, un-billed entries of a client dated inside the period.
	 *
	 * @param array<int, mixed> $rows The raw time entry rows.
	 * @param ClientBillingPeriod $period The client and period.
	 *
	 * @return array<int, array<string, mixed>> The selected time entries, sorted by id.
	 */
	private function filterBillableEntries(array $rows, ClientBillingPeriod $period): array {
		$selected = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			if ($this->isApprovedUnbilledFor(data: $data, clientId: $period->clientId) === true
				&& $period->contains(date: (string)($data['date'] ?? '')) === true
			) {
				$selected[] = $data;
			}
		}

		usort($selected, static fn (array $a, array $b): int => strcmp((string)($a['id'] ?? ''), (string)($b['id'] ?? '')));

		return $selected;
	}//end filterBillableEntries()

	/**
	 * Whether an entry is approved, belongs to the client and has no invoice yet.
	 *
	 * @param array<string, mixed> $data The time entry data.
	 * @param string $clientId The client UUID.
	 *
	 * @return bool True when the entry is approved and un-billed for the client.
	 */
	private function isApprovedUnbilledFor(array $data, string $clientId): bool {
		if ((string)($data['status'] ?? '') !== 'approved') {
			return false;
		}

		if ((string)($data['client'] ?? '') !== $clientId) {
			return false;
		}

		return (string)($data['billingInvoiceId'] ?? '') === '';
	}//end isApprovedUnbilledFor()

	/**
	 * Send a client's approved, un-billed entries for a period to billing.
	 *
	 * Returns a status array (never throws to the caller):
	 *   - `not-available` — shillinq absent/disabled or the flag is off.
	 *   - `empty`         — nothing approved and un-billed in the period.
	 *   - `synced`        — the batch was accepted (`invoiceId`/`invoiceNumber`/`duplicated`/`entryCount`).
	 *   - `conflict`      — 409, batch in-flight; entries stay `pending`.
	 *   - `unmapped`      — 422, actionable message naming the unmapped client/rate; entries stay `pending`.
	 *   - `failed`        — transport/5xx/malformed payload; entries marked `failed`, admins notified.
	 *
	 * @param string $clientId The client UUID.
	 * @param string $periodStart The period start date (ISO 8601, inclusive).
	 * @param string $periodEnd The period end date (ISO 8601, inclusive).
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	#[\Override]
	public function sendToBilling(string $clientId, string $periodStart, string $periodEnd): array {
		if ($this->handoffAvailable() === false) {
			return ['status' => 'not-available'];
		}

		$entries = $this->selectBatch(clientId: $clientId, periodStart: $periodStart, periodEnd: $periodEnd);
		if (empty($entries) === true) {
			return ['status' => 'empty'];
		}

		return $this->dispatchBatch(
			period: new ClientBillingPeriod(clientId: $clientId, periodStart: $periodStart, periodEnd: $periodEnd),
			entries: $entries
		);
	}//end sendToBilling()

	/**
	 * Notify administrators about every batch currently `failed`.
	 *
	 * The periodic retry job's ONLY job (orchestrator ruling): it never
	 * re-attempts the intake call itself (no Nextcloud session in job
	 * context, and the intake resolves its tenant from one) — it re-notifies
	 * so the failure is not forgotten, grouped once per `billingBatchId` per
	 * run. The guaranteed re-send is the manual "Send to billing" action.
	 *
	 * @return array<int, string> The batch ids that were re-notified.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	#[\Override]
	public function notifyPendingFailures(): array {
		$rows = $this->readTimeEntryRows(failureMessage: 'TimeBillingHandoffService: failed to read failed batches');
		if ($rows === null) {
			return [];
		}

		$byBatch = $this->groupFailedByBatch(rows: $rows);

		$notified = [];
		foreach ($byBatch as $batchId => $clientId) {
			$client = $this->fetchClient(clientId: $clientId);
			$clientName = (string)($client['name'] ?? $clientId);
			$this->notifier->notifyFailure(clientName: $clientName, clientId: $clientId, batchId: $batchId);
			$notified[] = $batchId;
		}

		return $notified;
	}//end notifyPendingFailures()

	/**
	 * Map each failed batch id to its client id, first occurrence wins.
	 *
	 * @param array<int, mixed> $rows The raw time entry rows.
	 *
	 * @return array<string, string> Batch id to client id.
	 */
	private function groupFailedByBatch(array $rows): array {
		$byBatch = [];
		foreach ($rows as $row) {
			$key = $this->failedBatchKey(data: $this->toArray(object: $row));
			if ($key === null) {
				continue;
			}

			if (isset($byBatch[$key[0]]) === false) {
				$byBatch[$key[0]] = $key[1];
			}
		}

		return $byBatch;
	}//end groupFailedByBatch()

	/**
	 * The batch id and client id of a failed entry, or null when it is not a failed, keyed entry.
	 *
	 * @param array<string, mixed> $data The time entry data.
	 *
	 * @return array{0: string, 1: string}|null The batch id and client id.
	 */
	private function failedBatchKey(array $data): array|null {
		if ((string)($data['billingSyncStatus'] ?? '') !== 'failed') {
			return null;
		}

		$batchId = (string)($data['billingBatchId'] ?? '');
		$clientId = (string)($data['client'] ?? '');
		if ($batchId === '' || $clientId === '') {
			return null;
		}

		return [$batchId, $clientId];
	}//end failedBatchKey()

	/**
	 * Build the batch payload and dispatch it to shillinq's intake.
	 *
	 * @param ClientBillingPeriod $period The client and period.
	 * @param array<int, array<string, mixed>> $entries The selected time entries.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function dispatchBatch(ClientBillingPeriod $period, array $entries): array {
		$clientId = $period->clientId;
		$client = $this->fetchClient(clientId: $clientId);
		$clientName = (string)($client['name'] ?? $clientId);
		$organisationRef = (string)($client['shillinqOrganisationRef'] ?? '');

		$batchId = $this->computeBatchId(period: $period, entries: $entries);

		// Mark pending + stamp the batchId BEFORE the call (mark-then-act,
		// the TimeApprovalListener pattern) so a mid-call failure is never
		// ambiguous with "never attempted".
		$entries = $this->markPending(entries: $entries, batchId: $batchId);
		$batch = ['entries' => $entries, 'clientName' => $clientName, 'clientId' => $clientId];

		$intakeService = $this->resolveIntakeService();
		if ($intakeService === null) {
			$outcome = ['status' => 'failed', 'batchId' => $batchId, 'message' => 'The shillinq time-intake service could not be resolved.'];
			return $this->failBatch(batch: $batch, outcome: $outcome);
		}

		$payload = ['batchId' => $batchId, 'organisationRef' => $organisationRef] + $this->buildPayload(period: $period, entries: $entries);

		$outcome = $this->callIntake(intakeService: $intakeService, request: ['payload' => $payload, 'clientName' => $clientName]);
		return $this->settleBatch(outcome: $outcome, batch: $batch);
	}//end dispatchBatch()

	/**
	 * Mark a batch failed, notify administrators and return the failed outcome.
	 *
	 * @param array{entries: array<int, array<string, mixed>>, clientName: string, clientId: string} $batch The batch entries,
	 *                                                                                               the client's name and UUID.
	 * @param array<string, mixed> $outcome The failed outcome carrying the batch id.
	 *
	 * @return array<string, mixed> The failed outcome.
	 */
	private function failBatch(array $batch, array $outcome): array {
		$this->markFailed(entries: $batch['entries']);
		$this->notifier->notifyFailure(clientName: $batch['clientName'], clientId: $batch['clientId'], batchId: $outcome['batchId']);
		return $outcome;
	}//end failBatch()

	/**
	 * Mark every entry in a batch `failed` and persist it.
	 *
	 * @param array<int, array<string, mixed>> $entries The batch entries.
	 *
	 * @return void
	 */
	private function markFailed(array $entries): void {
		foreach ($entries as $entry) {
			$entry['billingSyncStatus'] = 'failed';
			$this->persistEntry(entry: $entry);
		}
	}//end markFailed()

	/**
	 * Fetch a client's data by UUID.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return array<string, mixed>|null The client data, or null when not found.
	 */
	private function fetchClient(string $clientId): ?array {
		$objectService = $this->objectService();
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($clientId === '' || $objectService === null || $register === '' || $schema === '') {
			return null;
		}

		$entity = $this->findClientEntity(clientId: $clientId, options: new ObjectFindOptions(register: $register, schema: $schema));
		if ($entity === null) {
			return null;
		}

		return $this->toArray(object: $entity);
	}//end fetchClient()

	/**
	 * Find the client object, treating any lookup failure as "not found".
	 *
	 * @param string $clientId The client id
	 * @param object $options  The find options (register and schema)
	 *
	 * @return mixed The entity, or null
	 */
	private function findClientEntity(string $clientId, object $options): mixed {
		try {
			return $this->objectService()?->find(id: $clientId, options: $options);
		} catch (Throwable $e) {
			return null;
		}
	}//end findClientEntity()

}//end class
