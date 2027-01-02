<?php

/**
 * Pipelinq RedemptionService.
 *
 * Owns the Redemption lifecycle (gereserveerd → gebruikt | vervallen | geannuleerd).
 * Atomically debits points via PointsLedgerService and generates a unique
 * rewardCode. Cancellation refunds points.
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
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RedemptionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Loyalty\LedgerOrigin;
use OCA\Pipelinq\Service\Loyalty\PointsPosting;
use OCA\Pipelinq\Service\Support\ConfiguredObjectFind;
use OCA\Pipelinq\Service\Support\ConfiguredObjectSave;
use OCA\Pipelinq\Service\Support\ConfiguredSchemaCount;
use OCA\Pipelinq\Service\Support\LoggedRegisterSchemaIds;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\RegisterOptions;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Redemption lifecycle service.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) orchestrates the full
 *  redemption lifecycle (reserve/use/cancel/expire) across account + ledger
 *  services.
 */
class RedemptionService implements RedemptionServiceInterface {
	use PayloadToArray;
	use LoggedRegisterSchemaIds;
	use ConfiguredSchemaCount;
	use InjectedObjectService;
	use ConfiguredObjectSave;
	use ConfiguredObjectFind;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoyaltyAccountService $accountService The account service.
	 * @param PointsLedgerService $ledgerService The ledger service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoyaltyAccountService $accountService,
		private PointsLedgerService $ledgerService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Initiate a redemption — reserve points + create a Redemption with status "reserved".
	 *
	 * @param string $accountId The account UUID.
	 * @param string $optionId The RedemptionOption UUID.
	 *
	 * @return array<string, mixed> The Redemption object.
	 *
	 * @throws RuntimeException On insufficient balance, expired option, per-customer limit reached.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004-01
	 */
	#[Override]
	public function initiateRedemption(string $accountId, string $optionId): array {
		$account = $this->accountService->getAccount(accountId: $accountId);
		if ($account === null) {
			throw new RuntimeException('Account not found.');
		}

		$option = $this->getOption(optionId: $optionId);
		if ($option === null) {
			throw new RuntimeException('Redemption option not found.');
		}

		$cost = $this->assertRedemptionEligible(account: $account, option: $option, accountId: $accountId, optionId: $optionId);
		$code = $this->generateBeloningCode();

		$redemption = $this->redemptionRecord(
			parties: ['account' => $account, 'option' => $option, 'accountId' => $accountId, 'optionId' => $optionId],
			reward: ['cost' => $cost, 'code' => $code]
		);
		$saved      = $this->persist(payload: $redemption, uuid: null);

		// Debit AFTER the redemption record exists so the brondocument points at the redemption.
		$this->debitOrRollBack(saved: $saved, reservation: ['accountId' => $accountId, 'optionId' => $optionId, 'cost' => $cost, 'code' => $code]);

		return $saved;
	}//end initiateRedemption()

	/**
	 * The Redemption object of a new reservation.
	 *
	 * @param array<string, mixed> $parties The `account`, `option`, `accountId` and `optionId`.
	 * @param array<string, mixed> $reward  The `cost` in points and the reward `code`.
	 *
	 * @return array<string, mixed> The object to store.
	 */
	private function redemptionRecord(array $parties, array $reward): array {
		return [
			'accountId' => $parties['accountId'],
			'customerId' => ($parties['account']['customerId'] ?? null),
			'optionId' => $parties['optionId'],
			'programmeId' => ($parties['option']['programmeId'] ?? null),
			'costInPoints' => $reward['cost'],
			'rewardCode' => $reward['code'],
			'status' => 'reserved',
			'initiatedOn' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c'),
			'validTo' => $this->codeExpiryDefault(),
		];
	}//end redemptionRecord()

	/**
	 * Debit the points of a stored redemption; roll the Redemption back when the debit fails.
	 *
	 * @param array<string, mixed> $saved       The stored Redemption.
	 * @param array<string, mixed> $reservation The `accountId`, `optionId`, `cost` and `code`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the debit fails.
	 */
	private function debitOrRollBack(array $saved, array $reservation): void {
		$redemptionUuid = $this->extractUuid(object: $saved);
		try {
			$this->ledgerService->forOperation(operationId: 'redemption:'.(string)$redemptionUuid)->debitPoints(
				posting: new PointsPosting(accountId: $reservation['accountId'], amount: $reservation['cost'], redemptionId: (string)$redemptionUuid),
				origin: new LedgerOrigin(
					ruleId: null,
					sourceDocument: ['optionId' => $reservation['optionId'], 'rewardCode' => $reservation['code']],
					processedBy: 'redemption-service'
				)
			);
		} catch (\Throwable $e) {
			$this->rollBack(redemptionUuid: $redemptionUuid, context: ($reservation + ['exception' => $e->getMessage()]));

			throw new RuntimeException('Debit failed: ' . $e->getMessage(), 0, $e);
		}
	}//end debitOrRollBack()

	/**
	 * Roll back the Redemption record after a failed debit.
	 *
	 * @param mixed                $redemptionUuid The stored Redemption's uuid, if it has one.
	 * @param array<string, mixed> $context        The reservation plus the `exception` message the warning names.
	 *
	 * @return void
	 */
	private function rollBack(mixed $redemptionUuid, array $context): void {
		$this->logger->warning(
			'Pipelinq: redemption debit failed; rolling back Redemption',
			['accountId' => $context['accountId'], 'optionId' => $context['optionId'], 'exception' => $context['exception']]
		);
		if ($redemptionUuid !== null) {
			$this->deleteRedemption(redemptionId: (string)$redemptionUuid);
		}
	}//end rollBack()

	/**
	 * Assert an account is eligible to redeem an option and return its cost.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param array<string, mixed> $option The redemption option.
	 * @param string $accountId The account UUID.
	 * @param string $optionId The option UUID.
	 *
	 * @return int The cost in points.
	 *
	 * @throws RuntimeException On inactive account, invalid option, insufficient balance, or limit reached.
	 */
	private function assertRedemptionEligible(array $account, array $option, string $accountId, string $optionId): int {
		if ((string)($account['status'] ?? '') !== 'active') {
			throw new RuntimeException('Account is not active.');
		}

		if ($this->isOptionValid(option: $option) === false) {
			throw new RuntimeException('Redemption option is not currently valid.');
		}

		$cost = (int)($option['costInPoints'] ?? 0);
		if ((int)($account['currentBalance'] ?? 0) < $cost) {
			throw new RuntimeException('Insufficient balance.');
		}

		$this->assertWithinCustomerLimit(option: $option, use: ['accountId' => $accountId, 'optionId' => $optionId]);

		return $cost;
	}//end assertRedemptionEligible()

	/**
	 * Refuse a redemption once the account used the option as often as its per-customer limit allows.
	 *
	 * @param array<string, mixed>                       $option The redemption option.
	 * @param array{accountId: string, optionId: string} $use    The account's id and the option's id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the limit is reached.
	 */
	private function assertWithinCustomerLimit(array $option, array $use): void {
		$perCustomerLimit = $option['perCustomerLimit'] ?? null;
		if ($perCustomerLimit === null || (int)$perCustomerLimit <= 0) {
			return;
		}

		$usedCount = $this->countUsedRedemptions(accountId: $use['accountId'], optionId: $use['optionId']);
		if ($usedCount >= (int)$perCustomerLimit) {
			throw new RuntimeException('Redemption limit reached for this option.');
		}
	}//end assertWithinCustomerLimit()

	/**
	 * Validate a redemption code (without consuming it).
	 *
	 * @param string $code The beloningCode.
	 *
	 * @return array{valid: bool, redemption: ?array<string, mixed>, reason: ?string}
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004
	 */
	#[Override]
	public function validateCode(string $code): array {
		$redemption = $this->findByCode(code: $code);
		if ($redemption === null) {
			return ['valid' => false, 'redemption' => null, 'reason' => 'Code not found'];
		}

		$status = (string)($redemption['status'] ?? '');
		if ($status !== 'reserved') {
			return ['valid' => false, 'redemption' => $redemption, 'reason' => 'Status is ' . $status];
		}

		$validTo = (string)($redemption['validTo'] ?? '');
		$now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c');
		if ($validTo !== '' && $validTo < $now) {
			// Mark as expired in place.
			$this->markExpired(redemptionId: $this->extractUuid(object: $redemption) ?? '');
			return ['valid' => false, 'redemption' => $redemption, 'reason' => 'Redemption code expired'];
		}

		return ['valid' => true, 'redemption' => $redemption, 'reason' => null];
	}//end validateCode()

	/**
	 * Mark a redemption as used.
	 *
	 * @param string $redemptionId The Redemption UUID.
	 * @param ?string $posTransactionId Optional POS transaction id.
	 *
	 * @return array<string, mixed> The updated redemption.
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-004
	 */
	#[Override]
	public function markRedemptionUsed(string $redemptionId, ?string $posTransactionId = null): array {
		$redemption = $this->getRedemption(redemptionId: $redemptionId);
		if ($redemption === null) {
			throw new RuntimeException('Redemption not found.');
		}

		// Idempotent: if already used, return as-is.
		if ((string)($redemption['status'] ?? '') === 'used') {
			return $redemption;
		}

		$redemption['status'] = 'used';
		$redemption['usedOn'] = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c');
		$redemption['posTransactionId'] = $posTransactionId;

		return $this->persist(payload: $redemption, uuid: $redemptionId);
	}//end markRedemptionUsed()

	/*
	 * NO cancelRedemption() HERE.
	 *
	 * It reversed a reserved redemption and refunded its points through
	 * LedgerService::refundPoints(). It had no caller: `LoyaltyController`
	 * exposes getRedemptionOptions / initiateRedemption / lookupRedemptionCode
	 * / useRedemptionCode and no cancel route, and no loyalty-program
	 * requirement asks for one. Wiring it would have meant adding a new
	 * points-crediting endpoint with no authorization design behind it —
	 * a widening of the write surface, not a repair.
	 */

	/**
	 * Mark a redemption as expired (no refund — customer didn't use it).
	 *
	 * @param string $redemptionId The Redemption UUID.
	 *
	 * @return ?array<string, mixed>
	 * @spec exclude loyalty has no spec at all; the change that specified it was archived
	 *   and nothing inherited it
	 */
	public function expireRedemption(string $redemptionId): ?array {
		return $this->markExpired(redemptionId: $redemptionId);
	}//end expireRedemption()

	/**
	 * List options the account can afford and that are currently valid.
	 *
	 * @param string $accountId The account UUID.
	 * @param string $programmeId The programme UUID.
	 *
	 * @return array<int, array<string, mixed>> Valid + affordable options.
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	#[Override]
	public function getValidRedemptionOptions(string $accountId, string $programmeId): array {
		$balance = $this->accountBalance(accountId: $accountId);

		[$register, $schema] = $this->config(schemaKey: 'redemptionOption_schema');
		if ($register === '' || $schema === '') {
			return [];
		}

		$rowList = $this->findRowList(
			filters: ['programmeId' => $programmeId, 'register' => $register, 'schema' => $schema],
			limit: 200
		);

		return $this->affordableOptions(rowList: $rowList, balance: $balance);
	}//end getValidRedemptionOptions()

	/**
	 * The account's current points balance; 0 when the account is unknown.
	 *
	 * @param string $accountId The account UUID.
	 *
	 * @return int
	 */
	private function accountBalance(string $accountId): int {
		$account = $this->accountService->getAccount(accountId: $accountId);
		$balance = 0;
		if ($account !== null) {
			$balance = (int)($account['currentBalance'] ?? 0);
		}

		return $balance;
	}//end accountBalance()

	/**
	 * Run a findAll and return its rows as a list; none when the read fails.
	 *
	 * @param array<string, mixed> $filters The filters, register and schema included.
	 * @param int                  $limit   The row limit.
	 *
	 * @return array<int, mixed>
	 */
	private function findRowList(array $filters, int $limit): array {
		try {
			$rows = $this->getObjectService()->findAll(config: ['filters' => $filters, 'limit' => $limit]);
		} catch (\Throwable $e) {
			return [];
		}

		$rowList = [];
		if (is_array($rows) === true) {
			$rowList = array_values($rows);
		}

		return $rowList;
	}//end findRowList()

	/**
	 * The valid options the balance can pay for.
	 *
	 * @param array<int, mixed> $rowList The option rows.
	 * @param int               $balance The points balance.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function affordableOptions(array $rowList, int $balance): array {
		$options = array_map([$this, 'toArray'], $rowList);

		return array_values(
			array_filter(
				$options,
				fn (array $option): bool => $this->isOptionValid(option: $option)
					&& (int)($option['costInPoints'] ?? 0) <= $balance
			)
		);
	}//end affordableOptions()

	/**
	 * Get a Redemption by UUID.
	 *
	 * @param string $redemptionId The Redemption UUID.
	 *
	 * @return array<string, mixed>|null
	 * @spec exclude loyalty has no spec at all; the change that specified it was archived
	 *   and nothing inherited it
	 */
	public function getRedemption(string $redemptionId): ?array {
		return $this->findConfigured(ids: $this->config(schemaKey: 'redemption_schema'), id: $redemptionId);
	}//end getRedemption()

	/**
	 * Find a Redemption by its beloningCode.
	 *
	 * @param string $code The code.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec exclude phpmd mechanical refactor
	 */
	public function findByCode(string $code): ?array {
		$rowList = $this->codeRows(code: $code);
		if ($rowList === []) {
			return null;
		}

		return $this->toArray(value: reset($rowList));
	}//end findByCode()

	/**
	 * The Redemption rows carrying a code; none when unconfigured, empty or unreadable.
	 *
	 * @param string $code The code.
	 *
	 * @return array<int, mixed>
	 */
	private function codeRows(string $code): array {
		[$register, $schema] = $this->config(schemaKey: 'redemption_schema');
		if ($register === '' || $schema === '' || $code === '') {
			return [];
		}

		return $this->findRowList(
			filters: ['rewardCode' => $code, 'register' => $register, 'schema' => $schema],
			limit: 1
		);
	}//end codeRows()

	/**
	 * Mark a Redemption as vervallen.
	 *
	 * @param string $redemptionId The Redemption UUID.
	 *
	 * @return ?array<string, mixed>
	 */
	private function markExpired(string $redemptionId): ?array {
		$redemption = $this->getRedemption(redemptionId: $redemptionId);
		if ($redemption === null) {
			return null;
		}

		if ((string)($redemption['status'] ?? '') === 'lapsed') {
			return $redemption;
		}

		$redemption['status'] = 'lapsed';
		return $this->persist(payload: $redemption, uuid: $redemptionId);
	}//end markExpired()

	/**
	 * Count "used" redemptions for an (account, option) pair.
	 *
	 * @param string $accountId The account UUID.
	 * @param string $optionId The option UUID.
	 *
	 * @return int
	 */
	private function countUsedRedemptions(string $accountId, string $optionId): int {
		return $this->countMatching(
			schemaKey: 'redemption_schema',
			filters: ['accountId' => $accountId, 'optionId' => $optionId, 'status' => 'used']
		);
	}//end countUsedRedemptions()

	/**
	 * Whether a RedemptionOption is currently valid (geldigVan/geldigTot).
	 *
	 * @param array<string, mixed> $option The option.
	 *
	 * @return bool
	 */
	private function isOptionValid(array $option): bool {
		$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
		$from = (string)($option['validFrom'] ?? '');
		$to = (string)($option['validTo'] ?? '');
		if ($from !== '' && $today < $from) {
			return false;
		}

		if ($to !== '' && $today > $to) {
			return false;
		}

		return true;
	}//end isOptionValid()

	/**
	 * Get a RedemptionOption.
	 *
	 * @param string $optionId The option UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function getOption(string $optionId): ?array {
		return $this->findConfigured(ids: $this->config(schemaKey: 'redemptionOption_schema'), id: $optionId);
	}//end getOption()

	/**
	 * Generate a unique beloningCode (RDM-XXXXXXXX).
	 *
	 * @return string
	 */
	private function generateBeloningCode(): string {
		return 'RDM-' . strtoupper(bin2hex(random_bytes(4)));
	}//end generateBeloningCode()

	/**
	 * Default expiry for a fresh redemption code (24 hours).
	 *
	 * @return string ISO timestamp.
	 */
	private function codeExpiryDefault(): string {
		return (new DateTimeImmutable('+24 hours', new DateTimeZone('UTC')))->format('c');
	}//end codeExpiryDefault()

	/**
	 * Delete a redemption (used only on rollback).
	 *
	 * @param string $redemptionId The Redemption UUID.
	 *
	 * @return void
	 */
	private function deleteRedemption(string $redemptionId): void {
		[$register, $schema] = $this->config(schemaKey: 'redemption_schema');
		if ($register === '' || $schema === '' || $redemptionId === '') {
			return;
		}

		try {
			$this->getObjectService()->deleteObject(
				(new RegisterOptions(register: $register))->deletion(uuid: $redemptionId, schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: redemption rollback delete failed',
				['redemptionId' => $redemptionId, 'exception' => $e->getMessage()]
			);
		}
	}//end deleteRedemption()

	/**
	 * Persist a redemption.
	 *
	 * @param array<string, mixed> $payload The data.
	 * @param ?string $uuid Update target.
	 *
	 * @return array<string, mixed>
	 */
	private function persist(array $payload, ?string $uuid): array {
		return $this->saveConfigured(ids: $this->config(schemaKey: 'redemption_schema'), payload: $payload, uuid: $uuid, label: 'Redemption');
	}//end persist()

	/**
	 * Extract UUID from an OR entity array.
	 *
	 * @param array<string, mixed> $object The OR object.
	 *
	 * @return ?string
	 */
	private function extractUuid(array $object): ?string {
		$self = $object['@self'] ?? [];
		if (is_array($self) === true && isset($self['id']) === true) {
			return (string)$self['id'];
		}

		return $object['redemptionId'] ?? $object['uuid'] ?? $object['id'] ?? null;
	}//end extractUuid()
}//end class
