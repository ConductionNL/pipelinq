<?php

/**
 * Pipelinq PointsLedgerService.
 *
 * Append-only ledger for CustomerLoyaltyAccount points movements (credit, debit,
 * expiry, adjustment, refund). Ledger entries are immutable after creation; this
 * service NEVER calls updateObject on a PointsLedgerEntry. Account balance is
 * derived from the ledger and denormalised onto CustomerLoyaltyAccount via
 * LoyaltyAccountService::updateBalances.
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
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PointsLedgerServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Loyalty\LedgerMovement;
use OCA\Pipelinq\Service\Loyalty\LedgerOrigin;
use OCA\Pipelinq\Service\Support\ConfiguredObjectSave;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Append-only points ledger.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) owns every ledger
 *  movement type (credit/debit/expiry/adjustment/refund) plus balance/history
 *  reads as small, single-purpose methods delegating to one shared
 *  append-and-update core.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Measured 13, threshold 13.
 *  Same cause as above: one class owns every movement type, so it names each
 *  movement's request/result type once. Splitting by movement would duplicate
 *  the append-and-update core five times.
 */
class PointsLedgerService implements PointsLedgerServiceInterface {
	use PayloadToArray;
	use InjectedObjectService;
	use ConfiguredObjectSave;

	/**
	 * The operation id the next movement carries; '' for none.
	 *
	 * @var string
	 */
	private string $operationId = '';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoyaltyAccountService $accountService The loyalty account service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-084).
	 * @param AggregationRunner $aggregationRunner Runs the balance aggregations.
	 * @param ILockingProvider $locking Serialises the movements on one account.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoyaltyAccountService $accountService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly AggregationRunner $aggregationRunner,
		private readonly ILockingProvider $locking,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * This service for one operation: the next movement carries the
	 * operation id, and a repeat of it returns the first entry.
	 *
	 * The caller picks the id and passes the same id on every retry. An
	 * empty id is no id: the movement is appended as always.
	 *
	 * @param string $operationId The operation id, unique per account.
	 *
	 * @return static The service for that operation.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-a-retried-movement-is-written-once-req-loy-011
	 */
	public function forOperation(string $operationId): static {
		$ledger = clone $this;
		$ledger->operationId = $operationId;
		return $ledger;
	}//end forOperation()

	/**
	 * Credit points to an account (atomic ledger entry + balance update).
	 *
	 * @param string $accountId The account UUID.
	 * @param int $amount Positive integer points to credit.
	 * @param ?string $ruleId The PointsRule UUID that produced the credit.
	 * @param array<string, mixed> $sourceDocument Source linkage (transactionId etc.).
	 * @param string $processedBy Who/what processed it (POS terminal id, system).
	 *
	 * @return array<string, mixed> The created PointsLedgerEntry.
	 *
	 * @throws RuntimeException When amount is non-positive or account missing.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002-01
	 */
	public function creditPoints(
		string $accountId,
		int $amount,
		?string $ruleId,
		array $sourceDocument,
		string $processedBy,
	): array {
		self::assertPositive(amount: $amount, message: 'Credit amount must be positive.');

		return $this->appendOnce(
			movement: new LedgerMovement(accountId: $accountId, type: 'credit', signedCount: $amount, lifetimeDelta: $amount),
			origin: new LedgerOrigin(ruleId: $ruleId, sourceDocument: $sourceDocument, processedBy: $processedBy)
		);
	}//end creditPoints()

	/**
	 * Debit points (redemption-style).
	 *
	 * @param string $accountId The account UUID.
	 * @param int $amount Positive integer points to debit.
	 * @param string $redemptionId The Redemption UUID.
	 * @param array<string, mixed> $sourceDocument Source linkage.
	 * @param string $processedBy Who/what processed it.
	 *
	 * @return array<string, mixed> The PointsLedgerEntry.
	 *
	 * @throws RuntimeException When amount non-positive or balance insufficient.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004-01
	 */
	public function debitPoints(
		string $accountId,
		int $amount,
		string $redemptionId,
		array $sourceDocument,
		string $processedBy,
	): array {
		self::assertPositive(amount: $amount, message: 'Debit amount must be positive.');

		$movement = new LedgerMovement(accountId: $accountId, type: 'debit', signedCount: -$amount, lifetimeDelta: 0);
		$sourceDocument['redemptionId'] = $redemptionId;
		$origin = new LedgerOrigin(ruleId: null, sourceDocument: $sourceDocument, processedBy: $processedBy);

		return $this->underAccountLock(
			accountId: $accountId,
			write: fn (): array => $this->debitOnce(movement: $movement, origin: $origin)
		);
	}//end debitPoints()

	/**
	 * The first entry of this debit, or a new entry when the account holds enough points.
	 *
	 * @param LedgerMovement $movement The debit; its signed count is minus the amount.
	 * @param LedgerOrigin   $origin   The rule, source document and processor.
	 *
	 * @return array<string, mixed> The ledger entry.
	 *
	 * @throws RuntimeException When the account is missing or its balance is insufficient.
	 */
	private function debitOnce(LedgerMovement $movement, LedgerOrigin $origin): array {
		$first = $this->firstEntryOf(movement: $movement);
		if ($first !== null) {
			return $first;
		}

		$account = $this->accountService->getAccount(accountId: $movement->accountId);
		if ($account === null) {
			throw new RuntimeException('Account not found.');
		}

		if ((int)($account['currentBalance'] ?? 0) < -$movement->signedCount) {
			throw new RuntimeException('Insufficient balance.');
		}

		return $this->appendAndUpdate(movement: $movement, origin: $origin);
	}//end debitOnce()

	/**
	 * Expire points (system-initiated by PointsExpiryBatchJob).
	 *
	 * @param string $accountId The account UUID.
	 * @param int $amount Positive integer to expire.
	 * @param string $reason Expiry reason (e.g. "12m inactivity").
	 *
	 * @return array<string, mixed> The ledger entry.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-005-01
	 */
	public function expirePoints(string $accountId, int $amount, string $reason): array {
		self::assertPositive(amount: $amount, message: 'Expiry amount must be positive.');

		return $this->appendOnce(
			movement: new LedgerMovement(accountId: $accountId, type: 'expiry', signedCount: -$amount, lifetimeDelta: 0),
			origin: new LedgerOrigin(ruleId: null, sourceDocument: ['expiryPolicyRef' => $reason], processedBy: 'system:expiry-batch')
		);
	}//end expirePoints()

	/**
	 * Manual adjustment (signed delta).
	 *
	 * @param string $accountId The account UUID.
	 * @param int $delta Signed delta.
	 * @param string $reason Reason.
	 * @param string $processedBy Who processed.
	 *
	 * @return array<string, mixed> The ledger entry.
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
	 */
	public function adjustPoints(string $accountId, int $delta, string $reason, string $processedBy): array {
		if ($delta === 0) {
			throw new RuntimeException('Adjustment delta cannot be zero.');
		}

		return $this->appendOnce(
			movement: new LedgerMovement(accountId: $accountId, type: 'adjustment', signedCount: $delta, lifetimeDelta: max(0, $delta)),
			origin: new LedgerOrigin(ruleId: null, sourceDocument: ['reason' => $reason], processedBy: $processedBy)
		);
	}//end adjustPoints()

	/**
	 * Refund a previous debit (e.g. redemption cancellation).
	 *
	 * @param string $accountId The account UUID.
	 * @param int $amount Positive amount to credit back.
	 * @param string $redemptionId The cancelled Redemption UUID.
	 * @param string $processedBy Who processed.
	 *
	 * @return array<string, mixed> The ledger entry.
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
	 */
	public function refundPoints(
		string $accountId,
		int $amount,
		string $redemptionId,
		string $processedBy,
	): array {
		self::assertPositive(amount: $amount, message: 'Refund amount must be positive.');

		return $this->appendOnce(
			movement: new LedgerMovement(accountId: $accountId, type: 'refund', signedCount: $amount, lifetimeDelta: 0),
			origin: new LedgerOrigin(
				ruleId: null,
				sourceDocument: ['redemptionId' => $redemptionId, 'reason' => 'redemption cancelled'],
				processedBy: $processedBy
			)
		);
	}//end refundPoints()

	/**
	 * Compute the live balance from the ledger (source of truth).
	 *
	 * @param string $accountId The account UUID.
	 *
	 * @return int The sum of all ledger entry amounts.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is OpenRegister's documented query-builder factory, not app state
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
	 */
	public function getAccountBalance(string $accountId): int {
		[$register, $schema] = $this->config();
		if ($register === '' || $schema === '' || $accountId === '') {
			return 0;
		}

		// Push the full-ledger balance SUM down into OpenRegister: SUM over the
		// signed `aantal` column across every ledger entry for the account.
		// There is NO date window here, so the SQL SUM is exactly the prior PHP
		// sum over the unfiltered ledger history (verified live). On an empty
		// ledger the runner returns null, which casts to 0 — matching the prior
		// "no entries" result. Degrades to 0 when OpenRegister is unavailable,
		// mirroring getLedgerHistory()'s findAll-failure path.
		try {
			$query = AggregationQuery::create(
				metric: 'sum',
				field: 'count',
				filter: ['accountId' => $accountId],
			);
			$result = $this->getAggregationRunner()->runAdhocByRef(
				registerRef: $register,
				schemaRef: $schema,
				query: $query
			);
		} catch (\Throwable $e) {
			$this->logger->debug('Pipelinq: ledger balance aggregation failed', ['exception' => $e->getMessage()]);
			return 0;
		}

		return (int)round((float)($result['value'] ?? 0));
	}//end getAccountBalance()

	/**
	 * Fetch the ledger history for an account, optionally bounded by date.
	 *
	 * @param string $accountId The account UUID.
	 * @param ?string $from ISO-8601 lower bound (inclusive) on timestamp.
	 * @param ?string $to ISO-8601 upper bound (inclusive) on timestamp.
	 *
	 * @return array<int, array<string, mixed>> The ledger entries, oldest first.
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	public function getLedgerHistory(string $accountId, ?string $from = null, ?string $to = null): array {
		return $this->historyIn(accountId: $accountId, window: ['from' => $from, 'to' => $to]);
	}//end getLedgerHistory()

	/**
	 * The ledger history of an account within an optional window, oldest first.
	 *
	 * @param string                                  $accountId The account UUID.
	 * @param array{from: string|null, to: string|null} $window    ISO-8601 inclusive bounds on the timestamp, or null.
	 *
	 * @return array<int, array<string, mixed>> The ledger entries, oldest first.
	 */
	private function historyIn(string $accountId, array $window): array {
		$rows = $this->accountEntries(accountId: $accountId);

		$filtered = array_filter(
			$rows,
			fn (array $entry): bool => self::isWithinWindow(entry: $entry, window: $window)
		);

		return self::oldestFirst(entries: $filtered);
	}//end historyIn()

	/**
	 * Refuse an amount that is not positive.
	 *
	 * @param int    $amount  The amount.
	 * @param string $message The refusal.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the amount is zero or negative.
	 */
	private static function assertPositive(int $amount, string $message): void {
		if ($amount <= 0) {
			throw new RuntimeException($message);
		}
	}//end assertPositive()

	/**
	 * The entries ordered by timestamp, oldest first, as a list.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function oldestFirst(array $entries): array {
		usort(
			$entries,
			static fn (array $a, array $b): int => strcmp((string)($a['timestamp'] ?? ''), (string)($b['timestamp'] ?? ''))
		);

		return $entries;
	}//end oldestFirst()

	/**
	 * Every ledger entry of an account as an array; none when unconfigured, no account is given or the read fails.
	 *
	 * @param string $accountId The account UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function accountEntries(string $accountId): array {
		[$register, $schema] = $this->config();
		if ($register === '' || $schema === '' || $accountId === '') {
			return [];
		}

		$rows = $this->findAccountRows(accountId: $accountId, filters: ['register' => $register, 'schema' => $schema]);

		$rowsToMap = [];
		if (is_array($rows) === true) {
			$rowsToMap = array_values($rows);
		}

		return array_map([$this, 'toArray'], $rowsToMap);
	}//end accountEntries()

	/**
	 * Find an account's ledger rows, or none when the read fails.
	 *
	 * @param string                $accountId The account UUID.
	 * @param array<string, string> $filters   The register and schema filters.
	 *
	 * @return mixed The findAll result.
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	private function findAccountRows(string $accountId, array $filters) {
		try {
			return $this->getObjectService()->findAll(
				config: [
					'filters' => ['accountId' => $accountId] + $filters,
					'limit' => 10000,
				]
			);
		} catch (\Throwable $e) {
			$this->logger->debug('Pipelinq: ledger findAll failed', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end findAccountRows()

	/**
	 * Whether a ledger entry's timestamp falls within an optional [from, to] window.
	 *
	 * @param array<string, mixed>                      $entry  The ledger entry.
	 * @param array{from: string|null, to: string|null} $window ISO-8601 inclusive bounds, or null.
	 *
	 * @return bool
	 */
	private static function isWithinWindow(array $entry, array $window): bool {
		$timestamp = (string)($entry['timestamp'] ?? '');
		if ($window['from'] !== null && $timestamp < $window['from']) {
			return false;
		}

		if ($window['to'] !== null && $timestamp > $window['to']) {
			return false;
		}

		return true;
	}//end isWithinWindow()

	/**
	 * Get ledger entries for a programme in a window (used by reporting).
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $type The entry type filter (credit/debit/expiry/etc.).
	 * @param ?string $from ISO-8601 lower bound on timestamp (inclusive).
	 * @param ?string $to ISO-8601 upper bound (inclusive).
	 *
	 * @return array<int, array<string, mixed>>
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
	 */
	public function getLedgerEntriesForProgramme(
		string $programmeId,
		string $type,
		?string $from = null,
		?string $to = null,
	): array {
		// Collect all accounts for the programme then fetch their ledgers.
		$accounts = $this->accountService->listAccountsForProgramme(programmeId: $programmeId, limit: 10000);

		return $this->entriesOfAccounts(accounts: $accounts, filter: ['type' => $type, 'from' => $from, 'to' => $to]);
	}//end getLedgerEntriesForProgramme()

	/**
	 * The ledger entries of one type within a window, account by account.
	 *
	 * @param array<int, array<string, mixed>>                        $accounts The accounts.
	 * @param array{type: string, from: string|null, to: string|null} $filter   The entry type and the ISO-8601 inclusive bounds.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entriesOfAccounts(array $accounts, array $filter): array {
		$window = ['from' => $filter['from'], 'to' => $filter['to']];
		$entries = [];
		foreach ($accounts as $account) {
			$accountId = (string)($account['accountId'] ?? $account['@self']['id'] ?? $account['uuid'] ?? '');
			if ($accountId !== '') {
				$history = $this->historyIn(accountId: $accountId, window: $window);
				array_push($entries, ...self::ofType(entries: $history, type: $filter['type']));
			}
		}

		return $entries;
	}//end entriesOfAccounts()

	/**
	 * The entries of one type, in their order.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries.
	 * @param string                           $type    The entry type.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function ofType(array $entries, string $type): array {
		return array_values(
			array_filter($entries, static fn (array $entry): bool => (string)($entry['type'] ?? '') === $type)
		);
	}//end ofType()

	/**
	 * The first entry of this operation, or a new entry and balance update.
	 *
	 * @param LedgerMovement $movement The account, type, signed count and lifetime contribution.
	 * @param LedgerOrigin   $origin   The rule, source document and processor.
	 *
	 * @return array<string, mixed> The ledger entry.
	 */
	private function appendOnce(LedgerMovement $movement, LedgerOrigin $origin): array {
		return $this->underAccountLock(
			accountId: $movement->accountId,
			write: function () use ($movement, $origin): array {
				$first = $this->firstEntryOf(movement: $movement);
				if ($first !== null) {
					return $first;
				}

				return $this->appendAndUpdate(movement: $movement, origin: $origin);
			}
		);
	}//end appendOnce()

	/**
	 * Run one read-check-write of an account's balance while holding that account's exclusive lock.
	 *
	 * @param string                        $accountId The account UUID.
	 * @param callable(): array<string, mixed> $write  The read, check and write.
	 *
	 * @return array<string, mixed> What the write returns.
	 *
	 * @throws RuntimeException When another movement on the account holds the lock.
	 */
	private function underAccountLock(string $accountId, callable $write): array {
		$key = AppIdentity::APP_ID . '/loyalty-account/' . $accountId;
		try {
			$this->locking->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException $e) {
			throw new RuntimeException('Another points movement on this account is in progress; try again.', 0, $e);
		}

		try {
			return $write();
		} finally {
			$this->locking->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}//end underAccountLock()

	/**
	 * The account's entry with this service's operation id, or null.
	 *
	 * Null without an operation id, or when the account has no entry with it.
	 * An entry with another type or count means the id was reused for another
	 * movement: that is refused, as is an id the ledger cannot be asked about.
	 *
	 * @param LedgerMovement $movement The movement about to be written.
	 *
	 * @return array<string, mixed>|null The stored entry.
	 *
	 * @throws RuntimeException When the id belongs to another movement or cannot be checked.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-a-retried-movement-is-written-once-req-loy-011
	 */
	private function firstEntryOf(LedgerMovement $movement): ?array {
		if ($this->operationId === '') {
			return null;
		}

		$rows = $this->operationRows(movement: $movement);
		if ($rows === []) {
			return null;
		}

		return $this->matchingFirst(movement: $movement, rows: $rows);
	}//end firstEntryOf()

	/**
	 * The stored entries of the account that carry the current operation id.
	 *
	 * @param LedgerMovement $movement The movement about to be written.
	 *
	 * @return mixed The findAll result.
	 *
	 * @throws RuntimeException When the schema is not configured or the ledger cannot be read.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-a-retried-movement-is-written-once-req-loy-011
	 */
	private function operationRows(LedgerMovement $movement) {
		[$register, $schema] = $this->config();
		if ($register === '' || $schema === '') {
			throw new RuntimeException('PointsLedgerEntry schema is not configured.');
		}

		try {
			return $this->getObjectService()->findAll(
				config: $this->operationQuery(movement: $movement, target: [$register, $schema])
			);
		} catch (\Throwable $e) {
			throw new RuntimeException('Operation '.$this->operationId.' could not be checked against the ledger.', 0, $e);
		}
	}//end operationRows()

	/**
	 * The query for the first entry of the account with the current operation id.
	 *
	 * @param LedgerMovement              $movement The movement about to be written.
	 * @param array{0: string, 1: string} $target   The register id and the ledger schema id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-a-retried-movement-is-written-once-req-loy-011
	 */
	private function operationQuery(LedgerMovement $movement, array $target): array {
		return [
			'filters' => [
				'accountId' => $movement->accountId,
				'operationId' => $this->operationId,
				'register' => $target[0],
				'schema' => $target[1],
			],
			'limit' => 1,
		];
	}//end operationQuery()

	/**
	 * The first stored entry, when it is the same movement.
	 *
	 * @param LedgerMovement $movement The movement about to be written.
	 * @param mixed $rows The stored entries with the operation id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the id belongs to another movement.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-a-retried-movement-is-written-once-req-loy-011
	 */
	private function matchingFirst(LedgerMovement $movement, $rows): array {
		$first = $this->toArray(value: reset($rows));
		if (($first['type'] ?? null) !== $movement->type || (int)($first['count'] ?? 0) !== $movement->signedCount) {
			throw new RuntimeException('Operation '.$this->operationId.' was already used for another movement.');
		}

		return $first;
	}//end matchingFirst()

	/**
	 * Append a ledger entry and atomically update the account balance.
	 *
	 * Atomicity: ledger entry is created first; on success the account is
	 * updated. If the account update fails we log the inconsistency but do NOT
	 * roll back the ledger (ledger is the source of truth — denormalised
	 * balance can be recomputed via getAccountBalance).
	 *
	 * @param LedgerMovement $movement The account, type, signed count and lifetime contribution.
	 * @param LedgerOrigin   $origin   The rule, source document and processor.
	 *
	 * @return array<string, mixed> The ledger entry.
	 */
	private function appendAndUpdate(LedgerMovement $movement, LedgerOrigin $origin): array {
		$account = $this->accountService->getAccount(accountId: $movement->accountId);
		if ($account === null) {
			throw new RuntimeException('Account not found.');
		}

		$entry = [
			'accountId' => $movement->accountId,
			'customerId' => $account['customerId'] ?? null,
			'type' => $movement->type,
			'count' => $movement->signedCount,
			'balanceAfter' => (int)($account['currentBalance'] ?? 0) + $movement->signedCount,
			'sourceDocument' => $origin->sourceDocument,
			'ruleId' => $origin->ruleId,
			'timestamp' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c'),
			'processedBy' => $origin->processedBy,
		];
		if ($this->operationId !== '') {
			$entry['operationId'] = $this->operationId;
		}

		$saved = $this->persist(payload: $entry);
		$this->updateBalance(movement: $movement, entry: $entry);

		return $saved;
	}//end appendAndUpdate()

	/**
	 * Set the account's balance to the entry's balance after; a failure is logged, the entry stays.
	 *
	 * @param LedgerMovement       $movement The movement, for its account and lifetime contribution.
	 * @param array<string, mixed> $entry    The saved ledger entry, for its balance after and timestamp.
	 *
	 * @return void
	 */
	private function updateBalance(LedgerMovement $movement, array $entry): void {
		try {
			$this->accountService->updateBalances(
				accountId: $movement->accountId,
				newCurrentBalance: $entry['balanceAfter'],
				lifetimeDelta: $movement->lifetimeDelta,
				lastActivityDate: $entry['timestamp']
			);
		} catch (\Throwable $e) {
			// Ledger is source of truth; log inconsistency for reconciliation.
			$this->logger->error(
				'Pipelinq: account balance denorm update failed; ledger entry retained',
				['accountId' => $movement->accountId, 'exception' => $e->getMessage()]
			);
		}
	}//end updateBalance()

	/**
	 * Persist a ledger entry (always create, never update — immutable).
	 *
	 * @param array<string, mixed> $payload The ledger entry payload.
	 *
	 * @return array<string, mixed> The saved entry.
	 */
	private function persist(array $payload): array {
		return $this->saveConfigured(ids: $this->config(), payload: $payload, uuid: null, label: 'PointsLedgerEntry');
	}//end persist()

	/**
	 * Resolve register + ledger schema IDs.
	 *
	 * Fails closed: '' on either id means "unconfigured", and every caller
	 * refuses the OpenRegister call on it. An empty id must never be handed to
	 * OpenRegister — ObjectService skips setRegister()/setSchema() for an empty
	 * value, so the query silently inherits whatever context an earlier call in
	 * the same request left on the shared service instance. The empty case is
	 * logged so an unprovisioned instance is visible rather than silent.
	 *
	 * @return array{0: string, 1: string} The [register, schema] ids, each ''
	 *                                     when unconfigured.
	 */
	private function config(): array {
		$registerId = $this->registerResolver->resolve();
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pointsLedgerEntry_schema', '');
		if ($registerId === '' || $schemaId === '') {
			$this->logger->warning(
				'Pipelinq: register/pointsLedgerEntry_schema not configured; OpenRegister calls are refused, not run unscoped'
			);
		}

		return [$registerId, $schemaId];
	}//end config()

	/**
	 * Get the OpenRegister ad-hoc AggregationRunner.
	 *
	 * Constructor-injected the same way ObjectService is, so the full-ledger
	 * balance SUM is computed by OpenRegister (ADR-022) instead of hydrating the
	 * whole ledger and reducing in PHP. It was formerly resolved from the DI
	 * container inside a try/catch; since the migration to injection that catch
	 * was unreachable — phpstan reports it as a dead catch.
	 *
	 * @return object The aggregation runner.
	 */
	private function getAggregationRunner(): object {
		return $this->aggregationRunner;
	}//end getAggregationRunner()
}//end class
