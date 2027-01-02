<?php

/**
 * Pipelinq PosTenderService.
 *
 * Business logic for POS split-tender payments: configurable tender-type
 * registry (Contant / Betaalpas / Cadeaubon / ...), per-tender add / remove /
 * list operations on a posTransaction, server-authoritative tender-sum
 * validation against the transaction total, change calculation for cash
 * overpayment, and CloudEvent emission to Shillinq on settlement so each
 * tender posts to its configured GL account.
 *
 * Monetary invariant: the sum of posTender.amount on a posTransaction MUST
 * equal posTransaction.total before settlement. The service rejects with
 * an InvalidTenderException carrying HTTP 409 on mismatch, so a transaction
 * cannot transition to `settled` until tenders balance. Change for a CASH
 * tender that overpays is recorded on the tender (does not adjust the
 * stored amount).
 *
 * Per ADR-031, lifecycle transitions are owned by PosTransactionService /
 * TransitionEngine — this service is the tender-domain helper, not a
 * lifecycle owner. It is called from PosTenderController for tender CRUD
 * and from PosTransactionService::settleTransaction() for the pre-settle
 * gate + the post-settle CloudEvent emission.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-002
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-003
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-004
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-005
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-006
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Event\TenderPostedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PosTenderServiceInterface;
use OCA\Pipelinq\Service\Support\RandomUuid;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Tender-domain service for POS split-tender payments.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   The collaborators are the ones a
 *  tender service legitimately needs: OR container (ObjectService + WebhookService),
 *  IAppConfig for schema-key resolution, IEventDispatcher for TenderPostedEvent
 *  emission and logger. Splitting them would scatter one cohesive concern.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The public surface mirrors
 *  REQ-PST-001..006 plus the schema-key lookups exposed for the retry job /
 *  controller. Each method is unit-tested independently.
 * @SuppressWarnings(PHPMD.TooManyMethods)           See TooManyPublicMethods
 *  rationale above; private helpers keep each public method small.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     One cohesive tender-domain
 *  service (REQ-PST-001..006); splitting would fragment a single monetary invariant.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complexity mirrors the six
 *  REQ-PST requirements; each is independently unit-tested.
 *
 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
 */
class PosTenderService implements PosTenderServiceInterface {
	use ResolvesRegister;
	use RandomUuid;

	/**
	 * Money comparison tolerance: floating-point amounts within this epsilon
	 * are treated as exactly equal. €0.005 = half a cent; below the rounding
	 * resolution of a NL POS line so any real mismatch will be greater.
	 *
	 * @var float
	 */
	public const MONEY_EPSILON = 0.005;

	/**
	 * CloudEvent type emitted per tender on settlement.
	 *
	 * @var string
	 */
	public const EVENT_TENDER_POSTED = 'nl.pipelinq.pos.tender.posted';

	/**
	 * CloudEvent source identifier for tender events.
	 *
	 * @var string
	 */
	public const EVENT_SOURCE = '/apps/pipelinq/pos/tender';

	/**
	 * Max number of GL-post emission attempts before the retry job soft-fails.
	 *
	 * @var int
	 */
	public const MAX_GL_POST_ATTEMPTS = 10;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (resolves OR services).
	 * @param IAppConfig $appConfig App configuration (schema-key + register lookups).
	 * @param IEventDispatcher $eventDispatcher Event dispatcher for TenderPostedEvent.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private IEventDispatcher $eventDispatcher,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	// ---------------------------------------------------------------------
	// Tender-type registry (REQ-PST-001).
	// ---------------------------------------------------------------------

	/**
	 * List all configured tender types.
	 *
	 * @param bool $activeOnly When true, filter to isActive=true.
	 *
	 * @return array<int, array<string, mixed>> The tender types sorted by sortOrder.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) public API consumed positionally
	 *  by PosTenderController and the retry job; changing the signature is out of
	 *  scope for this mechanical pass
	 */
	#[Override]
	public function listTenderTypes(bool $activeOnly = false): array {
		[$register, $schema] = $this->config(schemaKey: 'posTenderType_schema');

		$types = $this->readRows(
			filters: ['register' => $register, 'schema' => $schema],
			failure: ['message' => 'Pipelinq POS tender: failed to list tender types', 'context' => []]
		);
		if ($activeOnly === true) {
			$types = array_values(array_filter($types, static fn (array $row): bool => ($row['isActive'] ?? true) === true));
		}

		return self::bySortOrder(rows: $types);
	}//end listTenderTypes()

	/**
	 * Read the rows a filter selects; none, with a warning, when the read fails.
	 *
	 * @param array<string, string>      $filters The OpenRegister filters.
	 * @param array{message: string, context: array<string, mixed>} $failure What to log when the read fails.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function readRows(array $filters, array $failure): array {
		try {
			$results = $this->getObjectService()->findAll(config: ['filters' => $filters]);
		} catch (Throwable $e) {
			$this->logger->warning($failure['message'], $failure['context'] + ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->resultRows(result: $results);
	}//end readRows()

	/**
	 * The rows in the order of their sortOrder.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>> The sorted rows.
	 */
	private static function bySortOrder(array $rows): array {
		usort($rows, static fn (array $a, array $b): int => ((int)($a['sortOrder'] ?? 0)) <=> ((int)($b['sortOrder'] ?? 0)));
		return $rows;
	}//end bySortOrder()

	/**
	 * Look up a tender type by its UUID.
	 *
	 * @param string $id The tender type UUID.
	 *
	 * @return array<string, mixed> The tender type.
	 *
	 * @throws TenderTypeNotFoundException When the id does not resolve.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 */
	#[Override]
	public function getTenderTypeById(string $id): array {
		if ($id === '') {
			throw new TenderTypeNotFoundException('Tender type not found');
		}

		[$register, $schema] = $this->config(schemaKey: 'posTenderType_schema');

		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$object = null;
		}

		if ($object === null) {
			throw new TenderTypeNotFoundException('Tender type not found');
		}

		return $this->toArray(object: $object);
	}//end getTenderTypeById()

	/**
	 * Look up a tender type by its machine-readable code (CASH / CARD / VOUCHER / ...).
	 *
	 * @param string $code The tender type code.
	 *
	 * @return array<string, mixed> The tender type.
	 *
	 * @throws TenderTypeNotFoundException When the code does not resolve.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 */
	public function getTenderTypeByCode(string $code): array {
		if ($code === '') {
			throw new TenderTypeNotFoundException('Tender type code is required');
		}

		foreach ($this->listTenderTypes(activeOnly: false) as $type) {
			if ((string)($type['code'] ?? '') === $code) {
				return $type;
			}
		}

		throw new TenderTypeNotFoundException(sprintf('Tender type "%s" not found', $code));
	}//end getTenderTypeByCode()

	/**
	 * Create a new tender type (admin path).
	 *
	 * @param array<string, mixed> $data The tender type payload.
	 *
	 * @return array<string, mixed> The persisted tender type.
	 *
	 * @throws OCSBadRequestException When required fields are missing or the code is not unique.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 */
	#[Override]
	public function createTenderType(array $data): array {
		$payload = $this->validateTenderTypePayload(data: $data, allowMissingCode: false);

		// Code uniqueness — controller-level admin path; enforce server-side.
		try {
			$existing = $this->getTenderTypeByCode(code: $payload['code']);
			if ($existing !== []) {
				throw new OCSBadRequestException(sprintf('Tender type code "%s" already exists', $payload['code']));
			}
		} catch (TenderTypeNotFoundException $e) {
			// Expected — code is free.
		}

		return $this->saveTenderType(id: '', payload: $payload);
	}//end createTenderType()

	/**
	 * Update an existing tender type (admin path). The `code` is preserved
	 * (immutable after creation).
	 *
	 * @param string $id The tender type UUID.
	 * @param array<string, mixed> $data The patch payload.
	 *
	 * @return array<string, mixed> The updated tender type.
	 *
	 * @throws TenderTypeNotFoundException When the id does not resolve.
	 * @throws OCSBadRequestException When required fields are missing.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 */
	#[Override]
	public function updateTenderType(string $id, array $data): array {
		$current = $this->getTenderTypeById(id: $id);
		$merged = array_merge($current, $data);
		$merged['code'] = (string)($current['code'] ?? '');
		$payload = $this->validateTenderTypePayload(data: $merged, allowMissingCode: true);

		return $this->saveTenderType(id: $id, payload: $payload);
	}//end updateTenderType()

	/**
	 * Delete a tender type (admin path). Rejects when active tenders reference it.
	 *
	 * @param string $id The tender type UUID.
	 *
	 * @return void
	 *
	 * @throws TenderTypeNotFoundException When the id does not resolve.
	 * @throws OCSBadRequestException When active tenders reference this type.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-001
	 */
	#[Override]
	public function deleteTenderType(string $id): void {
		// Resolve to confirm existence + carry a 404 when missing.
		$this->getTenderTypeById(id: $id);

		$count = $this->countTendersForType(tenderTypeId: $id);
		if ($count > 0) {
			throw new OCSBadRequestException(
				sprintf('Cannot delete tender type with active references (%d active tenders)', $count)
			);
		}

		[$register, $schema] = $this->config(schemaKey: 'posTenderType_schema');

		try {
			// The parameter is `$uuid`; `id:` is `Error: Unknown named parameter`.
			$this->getObjectService()->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to delete tender type',
				['id' => $id, 'exception' => $e->getMessage()]
			);
			throw new OCSBadRequestException('Failed to delete tender type');
		}
	}//end deleteTenderType()

	// ---------------------------------------------------------------------
	// Tender CRUD on a transaction (REQ-PST-002 / REQ-PST-003).
	// ---------------------------------------------------------------------

	/**
	 * List all tenders attached to a transaction, sorted by sortOrder.
	 *
	 * `register` / `schema` MUST sit inside `filters`. OpenRegister's
	 * `ObjectService::prepareFindAllConfig()` resolves the query context from
	 * `$config['filters']['register']` / `['schema']` and from nowhere else,
	 * even though `findAll()`'s own docblock lists them as top-level keys. A
	 * top-level pair leaves `currentRegister` / `currentSchema` untouched, so
	 * `MagicMapper::findAll()` logs a warning and returns `[]` (pipelinq#793).
	 *
	 * That made this one line behave differently per endpoint: reached through
	 * `addTender()` a preceding `saveObject()` had already pinned the posTender
	 * context and the read worked, while `settle` — which is preceded only by a
	 * `find()`, and `find()` restores the context it borrowed — read nothing,
	 * so `assertBalancedForSettle()` saw `tenderSum = 0` and rejected every
	 * non-zero transaction with a 409 underpayment (pipelinq#799).
	 *
	 * @param string $transactionId The posTransaction UUID.
	 *
	 * @return array<int, array<string, mixed>> The tenders.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-002
	 */
	#[Override]
	public function getTendersForTransaction(string $transactionId): array {
		if ($transactionId === '') {
			return [];
		}

		[$register, $schema] = $this->config(schemaKey: 'posTender_schema');

		$rows = $this->readRows(
			filters: ['transaction' => $transactionId, 'register' => $register, 'schema' => $schema],
			failure: ['message' => 'Pipelinq POS tender: failed to list tenders', 'context' => ['transactionId' => $transactionId]]
		);
		// OR filters can be approximate; double-check the link in PHP.
		$linked = array_filter($rows, static fn (array $row): bool => (string)($row['transaction'] ?? '') === $transactionId);

		return self::bySortOrder(rows: array_values($linked));
	}//end getTendersForTransaction()

	/**
	 * Add a tender to a transaction.
	 *
	 * Validates: transaction exists; transaction status is NOT `settled`;
	 * tender amount >= 0.01; tenderType id resolves and is active; if the
	 * type requires a reference, `reference` is non-empty. Copies the type's
	 * glAccount onto the tender. Computes change for CASH overpayment.
	 *
	 * @param string $transactionId The posTransaction UUID.
	 * @param array<string, mixed> $payload The tender payload (tenderType, amount, reference?).
	 *
	 * @return array<string, mixed> The created tender.
	 *
	 * @throws OCSNotFoundException When the transaction is not found.
	 * @throws TenderTypeNotFoundException When the tender type is not found.
	 * @throws InvalidTenderException When the tender fails its validation invariant.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-002
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-005
	 */
	#[Override]
	public function addTender(string $transactionId, array $payload): array {
		$transaction = $this->fetchTransaction(id: $transactionId);
		[$tenderTypeId, $type, $amount, $reference] = $this->validateTenderInput(transaction: $transaction, payload: $payload);

		$tender = [
			'transaction' => $transactionId,
			'tenderType' => $tenderTypeId,
			'amount' => round($amount, 2),
			'reference' => $reference,
			'glAccount' => (string)($type['glAccount'] ?? ''),
			'change' => round($this->tenderChange(type: $type, amount: $amount, transaction: $transaction), 2),
			'notes' => (string)($payload['notes'] ?? ''),
			'sortOrder' => (int)($payload['sortOrder'] ?? (count($this->getTendersForTransaction(transactionId: $transactionId)) + 1)),
			'glPosted' => false,
			'glPostAttempts' => 0,
		];

		return $this->saveTender(id: '', payload: $tender);
	}//end addTender()

	/**
	 * Validate a new tender against its transaction and tender type.
	 *
	 * @param array<string, mixed> $transaction The transaction.
	 * @param array<string, mixed> $payload The tender payload.
	 *
	 * @return array{0: string, 1: array<string, mixed>, 2: float, 3: string} Tender type id, type, amount and reference.
	 *
	 * @throws InvalidTenderException On a settled transaction or invalid tender input.
	 */
	private function validateTenderInput(array $transaction, array $payload): array {
		$status = (string)($transaction['status'] ?? '');
		if ($status === 'settled') {
			throw new InvalidTenderException(
				'Cannot add tenders to a settled transaction',
				statusCode: 409
			);
		}

		$tenderTypeId = (string)($payload['tenderType'] ?? '');
		$type = $this->activeTenderType(tenderTypeId: $tenderTypeId);
		$amount = $this->tenderAmount(payload: $payload);
		$reference = $this->tenderReference(payload: $payload, type: $type);

		return [$tenderTypeId, $type, $amount, $reference];
	}//end validateTenderInput()

	/**
	 * Load the tender type, requiring an id and an active type.
	 *
	 * @param string $tenderTypeId The tender type id.
	 *
	 * @return array<string, mixed> The tender type.
	 *
	 * @throws InvalidTenderException When the id is missing or the type is inactive.
	 */
	private function activeTenderType(string $tenderTypeId): array {
		if ($tenderTypeId === '') {
			throw new InvalidTenderException('Tender type is required', statusCode: 400);
		}

		$type = $this->getTenderTypeById(id: $tenderTypeId);

		if (($type['isActive'] ?? true) !== true) {
			throw new InvalidTenderException(
				sprintf('Tender type "%s" is not active', (string)($type['code'] ?? '')),
				statusCode: 400
			);
		}

		return $type;
	}//end activeTenderType()

	/**
	 * The tender amount, at least €0.01.
	 *
	 * @param array<string, mixed> $payload The tender payload.
	 *
	 * @return float The amount.
	 *
	 * @throws InvalidTenderException When the amount is below €0.01.
	 */
	private function tenderAmount(array $payload): float {
		$amount = (float)($payload['amount'] ?? 0);
		if ($amount < 0.01) {
			throw new InvalidTenderException(
				'Tender amount must be greater than €0.01',
				statusCode: 400
			);
		}

		return $amount;
	}//end tenderAmount()

	/**
	 * The trimmed tender reference, required when the tender type says so.
	 *
	 * @param array<string, mixed> $payload The tender payload.
	 * @param array<string, mixed> $type The tender type.
	 *
	 * @return string The reference.
	 *
	 * @throws InvalidTenderException When a required reference is missing.
	 */
	private function tenderReference(array $payload, array $type): string {
		$requiresReference = (bool)($type['requiresReference'] ?? false);
		$reference = trim((string)($payload['reference'] ?? ''));
		if ($requiresReference === true && $reference === '') {
			throw new InvalidTenderException(
				'Reference is required for this tender type',
				statusCode: 400
			);
		}

		return $reference;
	}//end tenderReference()

	/**
	 * The change for a cash overpayment; 0 for tender types that do not give change.
	 *
	 * Change calculation for CASH overpayment (REQ-PST-005). Other tenders
	 * record change = 0; an overpayment without an allowsChange tender
	 * is blocked at settle (validateTenderSum / REQ-PST-004).
	 *
	 * @param array<string, mixed> $type The tender type.
	 * @param float $amount The tendered amount.
	 * @param array<string, mixed> $transaction The transaction.
	 *
	 * @return float The change.
	 */
	private function tenderChange(array $type, float $amount, array $transaction): float {
		$total = (float)($transaction['total'] ?? 0);
		$change = 0.0;
		if (($type['allowsChange'] ?? false) === true) {
			$change = $this->calculateChange(cashTenderedAmount: $amount, transactionTotal: $total);
		}

		return $change;
	}//end tenderChange()

	/**
	 * Remove a tender from a transaction.
	 *
	 * @param string $transactionId The posTransaction UUID (validates ownership).
	 * @param string $tenderId The posTender UUID.
	 *
	 * @return void
	 *
	 * @throws OCSNotFoundException When the transaction or tender is not found.
	 * @throws InvalidTenderException When the transaction is already settled.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-003
	 */
	#[Override]
	public function removeTender(string $transactionId, string $tenderId): void {
		$this->requireRemovableTender(transactionId: $transactionId, tenderId: $tenderId);

		[$register, $schema] = $this->config(schemaKey: 'posTender_schema');

		try {
			// The parameter is `$uuid`; `id:` is `Error: Unknown named parameter`.
			$this->getObjectService()->deleteObject(
				new ObjectDeletion(uuid: $tenderId, target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to delete tender',
				['tenderId' => $tenderId, 'exception' => $e->getMessage()]
			);
			throw new InvalidTenderException('Failed to remove tender', statusCode: 400);
		}
	}//end removeTender()

	/**
	 * Refuse unless the tender sits on an unsettled transaction.
	 *
	 * @param string $transactionId The transaction id.
	 * @param string $tenderId      The tender id.
	 *
	 * @return void
	 *
	 * @throws InvalidTenderException When the transaction is already settled.
	 * @throws OCSNotFoundException When the tender is not on this transaction.
	 */
	private function requireRemovableTender(string $transactionId, string $tenderId): void {
		$transaction = $this->fetchTransaction(id: $transactionId);
		$status = (string)($transaction['status'] ?? '');
		if ($status === 'settled') {
			throw new InvalidTenderException(
				'Cannot remove tenders from a settled transaction',
				statusCode: 409
			);
		}

		$tender = $this->fetchTender(id: $tenderId);
		if ((string)($tender['transaction'] ?? '') !== $transactionId) {
			throw new OCSNotFoundException('Tender not found on this transaction');
		}
	}//end requireRemovableTender()

	// ---------------------------------------------------------------------
	// Validation + change calculation (REQ-PST-004 / REQ-PST-005).
	// ---------------------------------------------------------------------

	/**
	 * Validate the tender-sum invariant: sum of posTender.amount MUST equal
	 * the transaction total before settlement. Returns the comparison.
	 *
	 * @param string $transactionId The posTransaction UUID.
	 *
	 * @return array{tenderSum: float, transactionTotal: float, variance: float, balanced: bool}
	 *
	 * @throws OCSNotFoundException When the transaction is not found.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-004
	 */
	#[Override]
	public function validateTenderSum(string $transactionId): array {
		$transaction = $this->fetchTransaction(id: $transactionId);
		$total = round((float)($transaction['total'] ?? 0), 2);

		$tenders = $this->getTendersForTransaction(transactionId: $transactionId);
		$tenderSum = 0.0;
		foreach ($tenders as $tender) {
			$tenderSum += (float)($tender['amount'] ?? 0);
		}

		$tenderSum = round($tenderSum, 2);
		$variance = round($total - $tenderSum, 2);

		return [
			'tenderSum' => $tenderSum,
			'transactionTotal' => $total,
			'variance' => $variance,
			'balanced' => (abs($variance) <= self::MONEY_EPSILON),
		];
	}//end validateTenderSum()

	/**
	 * Compute the change due on a cash overpayment.
	 *
	 * Returns the positive difference when the cash tender exceeds the total,
	 * or 0 when the tender is exact / under (an underpayment is blocked at
	 * settle, not here). Uses straightforward subtraction — both arguments
	 * are already EUR-rounded by the caller.
	 *
	 * @param float $cashTenderedAmount The CASH tender amount in EUR.
	 * @param float $transactionTotal The transaction total in EUR.
	 *
	 * @return float The change due, in EUR (>= 0).
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-005
	 */
	public function calculateChange(float $cashTenderedAmount, float $transactionTotal): float {
		if ($cashTenderedAmount <= $transactionTotal) {
			return 0.0;
		}

		return round($cashTenderedAmount - $transactionTotal, 2);
	}//end calculateChange()

	/**
	 * Assert the tender-sum invariant: throws if tenderSum !== total, taking
	 * change-eligible tenders into account.
	 *
	 * Settlement rule:
	 *   - tenderSum == total  -> OK
	 *   - tenderSum  < total  -> underpayment, reject (HTTP 409)
	 *   - tenderSum  > total  -> overpayment, accept ONLY when at least one
	 *     tender has change > 0 (i.e. allowsChange + amount > variance).
	 *     Otherwise reject with the "without change tender" message.
	 *
	 * @param string $transactionId The transaction UUID.
	 *
	 * @return void
	 *
	 * @throws OCSNotFoundException When the transaction is not found.
	 * @throws InvalidTenderException When the tender sum does not match the total.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-004
	 */
	public function assertBalancedForSettle(string $transactionId): void {
		$validation = $this->validateTenderSum(transactionId: $transactionId);

		if ($validation['balanced'] === true) {
			return;
		}

		$variance = (float)$validation['variance'];

		// Underpayment -- variance > 0 (total > sum). Always blocked.
		if ($variance > 0) {
			throw $this->underpayment(validation: $validation);
		}

		// Overpayment -- variance < 0 (sum > total). Accepted only when a
		// CASH (allowsChange) tender records the change so the overpayment is
		// accounted for in the change line of the receipt.
		$excess = round(abs($variance), 2);
		if ($this->changeGiven(transactionId: $transactionId) + self::MONEY_EPSILON >= $excess) {
			return;
		}

		throw $this->overpayment(tenderSum: (float)$validation['tenderSum'], excess: $excess);
	}//end assertBalancedForSettle()

	/**
	 * The refusal for tenders that add up to less than the total.
	 *
	 * @param array<string, mixed> $validation What validateTenderSum answered.
	 *
	 * @return InvalidTenderException The refusal, status 409.
	 */
	private function underpayment(array $validation): InvalidTenderException {
		return new InvalidTenderException(
			sprintf(
				'Tender sum (€%.2f) does not equal transaction total (€%.2f). Underpayment: €%.2f',
				(float)$validation['tenderSum'],
				(float)$validation['transactionTotal'],
				(float)$validation['variance']
			),
			statusCode: 409
		);
	}//end underpayment()

	/**
	 * The refusal for tenders that add up to more than the total without change given.
	 *
	 * @param float $tenderSum What the tenders add up to.
	 * @param float $excess    How much it is over the total.
	 *
	 * @return InvalidTenderException The refusal, status 409.
	 */
	private function overpayment(float $tenderSum, float $excess): InvalidTenderException {
		return new InvalidTenderException(
			sprintf('Tender sum (€%.2f) exceeds transaction total. Overpayment: €%.2f without change tender', $tenderSum, $excess),
			statusCode: 409
		);
	}//end overpayment()

	/**
	 * The change the tenders of a transaction gave back, in total.
	 *
	 * @param string $transactionId The posTransaction UUID.
	 *
	 * @return float The change.
	 */
	private function changeGiven(string $transactionId): float {
		$changeSum = 0.0;
		foreach ($this->getTendersForTransaction(transactionId: $transactionId) as $tender) {
			$changeSum += (float)($tender['change'] ?? 0);
		}

		return round($changeSum, 2);
	}//end changeGiven()

	// ---------------------------------------------------------------------
	// CloudEvent emission (REQ-PST-006).
	// ---------------------------------------------------------------------

	/**
	 * Emit a TenderPostedEvent for every tender on a settled transaction.
	 *
	 * Called from PosTransactionService::settleTransaction() AFTER the status
	 * transition has completed. Each emission persists the event-id on the
	 * tender (for idempotency) and increments glPostAttempts. Listeners MUST
	 * NOT throw; this method swallows downstream errors and lets the retry
	 * job pick up unposted tenders later.
	 *
	 * @param string $transactionId The settled transaction UUID.
	 *
	 * @return array<int, string> The emitted event ids.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-006
	 */
	public function emitTendersPosted(string $transactionId): array {
		$transaction = $this->fetchTransactionOrNull(id: $transactionId);
		if ($transaction === null) {
			return [];
		}

		return $this->emitForTenders(transactionId: $transactionId, reference: (string)($transaction['reference'] ?? ''));
	}//end emitTendersPosted()

	/**
	 * Emit the tender-posted event for each tender of a transaction.
	 *
	 * @param string $transactionId The transaction UUID.
	 * @param string $reference     The transaction reference.
	 *
	 * @return array<int, string> The ids of the events emitted.
	 */
	private function emitForTenders(string $transactionId, string $reference): array {
		$emitted = [];
		foreach ($this->getTendersForTransaction(transactionId: $transactionId) as $tender) {
			if ($this->extractId(entity: $tender) === '') {
				continue;
			}

			$eventId = $this->emitSingleTenderPosted(transactionUuid: $transactionId, transactionReference: $reference, tender: $tender);
			if ($eventId !== '') {
				$emitted[] = $eventId;
			}
		}

		return $emitted;
	}//end emitForTenders()

	/**
	 * Emit a single TenderPostedEvent for one tender + persist its event-id +
	 * increment glPostAttempts. Used both by the settle path and the retry
	 * job.
	 *
	 * @param string $transactionUuid The transaction UUID.
	 * @param string $transactionReference The human-readable transaction reference.
	 * @param array<string, mixed> $tender The tender object.
	 *
	 * @return string The emitted event id, or empty when the emission was a no-op.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-006
	 */
	#[Override]
	public function emitSingleTenderPosted(string $transactionUuid, string $transactionReference, array $tender): string {
		$tenderId = $this->extractId(entity: $tender);
		if ($tenderId === '') {
			return '';
		}

		$attempts = $this->remainingPostAttempts(tender: $tender, tenderId: $tenderId);
		if ($attempts === null) {
			return '';
		}

		$event = $this->postedEvent(tender: $tender, tenderId: $tenderId, transactionUuid: $transactionUuid, transactionReference: $transactionReference);
		$this->dispatchTenderPosted(event: $event, tenderId: $tenderId);
		$this->recordPostAttempt(tender: $tender, tenderId: $tenderId, eventId: $event->getEventId(), attempts: $attempts);

		return $event->getEventId();
	}//end emitSingleTenderPosted()

	/**
	 * The tender's GL-post attempts so far, or null (logged) once the maximum is reached.
	 *
	 * @param array<string, mixed> $tender The tender.
	 * @param string $tenderId The tender id.
	 *
	 * @return int|null The attempts, or null when no attempt is left.
	 */
	private function remainingPostAttempts(array $tender, string $tenderId): int|null {
		$attempts = (int)($tender['glPostAttempts'] ?? 0);
		if ($attempts >= self::MAX_GL_POST_ATTEMPTS) {
			$this->logger->warning(
				'Pipelinq POS tender: max GL-post attempts reached; soft-failing',
				['tenderId' => $tenderId, 'attempts' => $attempts]
			);
			return null;
		}

		return $attempts;
	}//end remainingPostAttempts()

	/**
	 * Build the TenderPosted event for a tender.
	 *
	 * @param array<string, mixed> $tender The tender.
	 * @param string $tenderId The tender id.
	 * @param string $transactionUuid The transaction UUID.
	 * @param string $transactionReference The transaction reference.
	 *
	 * @return TenderPostedEvent The event.
	 */
	private function postedEvent(array $tender, string $tenderId, string $transactionUuid, string $transactionReference): TenderPostedEvent {
		$tenderTypeCode = $this->tenderTypeCodeOf(tender: $tender);

		return new TenderPostedEvent(
			eventId: $this->uuid(),
			tenderUuid: $tenderId,
			transactionUuid: $transactionUuid,
			transactionReference: $transactionReference,
			tenderTypeCode: $tenderTypeCode,
			amount: (float)($tender['amount'] ?? 0),
			glAccount: (string)($tender['glAccount'] ?? ''),
			emittedAt: $this->nowIso(),
		);
	}//end postedEvent()

	/**
	 * Resolve the tender-type code for the event payload; empty when it cannot be read.
	 *
	 * @param array<string, mixed> $tender The tender.
	 *
	 * @return string The tender-type code.
	 */
	private function tenderTypeCodeOf(array $tender): string {
		$tenderTypeCode = '';
		try {
			$type = $this->getTenderTypeById(id: (string)($tender['tenderType'] ?? ''));
			$tenderTypeCode = (string)($type['code'] ?? '');
		} catch (Throwable $e) {
			// Code is best-effort metadata; emit anyway with empty code.
		}

		return $tenderTypeCode;
	}//end tenderTypeCodeOf()

	/**
	 * Dispatch the event typed (logging a failure) and to the OR webhook.
	 *
	 * @param TenderPostedEvent $event The event.
	 * @param string $tenderId The tender id.
	 *
	 * @return void
	 */
	private function dispatchTenderPosted(TenderPostedEvent $event, string $tenderId): void {
		try {
			$this->eventDispatcher->dispatchTyped(event: $event);
		} catch (Throwable $e) {
			$this->logger->info(
				'Pipelinq POS tender: typed dispatch failed; falling back to webhook',
				['tenderId' => $tenderId, 'exception' => $e->getMessage()]
			);
		}

		// Fire-and-forget to OR WebhookService so external subscribers (Shillinq)
		// get the CloudEvent over their configured webhook URL.
		$this->dispatchWebhook(event: $event);
	}//end dispatchTenderPosted()

	/**
	 * Persist the event id and the incremented attempt counter on the tender (idempotency).
	 *
	 * @param array<string, mixed> $tender The tender.
	 * @param string $tenderId The tender id.
	 * @param string $eventId The emitted event id.
	 * @param int $attempts The attempts before this one.
	 *
	 * @return void
	 */
	private function recordPostAttempt(array $tender, string $tenderId, string $eventId, int $attempts): void {
		$patched = $tender;
		unset($patched['@self']);
		$patched['cloudEventId'] = $eventId;
		$patched['glPostAttempts'] = ($attempts + 1);

		try {
			$this->saveTender(id: $tenderId, payload: $patched);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to persist event-id on tender',
				['tenderId' => $tenderId, 'exception' => $e->getMessage()]
			);
		}
	}//end recordPostAttempt()

	/*
	 * NO GL-POSTED CONFIRMATION WRITER HERE.
	 *
	 * `markTenderGlPosted()` set `glPosted = true` on receipt of a
	 * confirmation from Shillinq. It had no caller, and pipelinq has no
	 * inbound acknowledgement surface for the `nl.pipelinq.pos.tender.posted`
	 * CloudEvent — REQ-PST-006 specifies emission only, and states that
	 * posting failure does not block settlement. Giving this a caller would
	 * have meant inventing an inbound endpoint, i.e. a new externally
	 * reachable write surface, to feed it.
	 *
	 * Nothing changes for the retry path: `listUnpostedTenders()` still reads
	 * `glPosted` (schema default false) and `emitSingleTenderPosted()` still
	 * caps re-emission at MAX_GL_POST_ATTEMPTS via `glPostAttempts`.
	 */

	/**
	 * List tenders for which the GL CloudEvent has not yet been confirmed
	 * received by Shillinq (glPosted=false, attempts<MAX). The retry job
	 * iterates this list and re-emits.
	 *
	 * @return array<int, array<string, mixed>> The unposted tenders.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-split-tender/specs.md#REQ-PST-006
	 */
	#[Override]
	public function listUnpostedTenders(): array {
		$results = $this->findAllTenders();
		if ($results === null) {
			return [];
		}

		$unposted = [];
		foreach ($this->resultRows(result: $results) as $row) {
			if ($this->isRetryableUnposted(row: $row) === true) {
				$unposted[] = $row;
			}
		}

		return $unposted;
	}//end listUnpostedTenders()

	/**
	 * Read every tender, or null (logged) when the read fails.
	 *
	 * @return mixed The findAll result, or null on failure.
	 */
	private function findAllTenders(): mixed {
		[$register, $schema] = $this->config(schemaKey: 'posTender_schema');

		try {
			return $this->getObjectService()->findAll(config: ['filters' => [], 'register' => $register, 'schema' => $schema]);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to list unposted tenders',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end findAllTenders()

	/**
	 * Whether a tender is unposted, was attempted before and has attempts left.
	 *
	 * @param array<string, mixed> $row The tender.
	 *
	 * @return bool True when the tender should be retried.
	 */
	private function isRetryableUnposted(array $row): bool {
		$posted = (bool)($row['glPosted'] ?? false);
		$attempts = (int)($row['glPostAttempts'] ?? 0);
		return $posted === false && $attempts < self::MAX_GL_POST_ATTEMPTS && $attempts > 0;
	}//end isRetryableUnposted()

	// ---------------------------------------------------------------------
	// Internals — validation helpers.
	// ---------------------------------------------------------------------

	/**
	 * Validate + normalise a tender-type payload.
	 *
	 * @param array<string, mixed> $data The input payload.
	 * @param bool $allowMissingCode When true, do not require `code` (PUT path).
	 *
	 * @return array<string, mixed> The normalised payload.
	 *
	 * @throws OCSBadRequestException
	 */
	private function validateTenderTypePayload(array $data, bool $allowMissingCode): array {
		$name = trim((string)($data['name'] ?? ''));
		$code = trim((string)($data['code'] ?? ''));
		$glAccount = trim((string)($data['glAccount'] ?? ''));

		$this->assertTenderTypeFields(name: $name, code: $code, glAccount: $glAccount, allowMissingCode: $allowMissingCode);

		$resolvedCode = $code;
		if ($code === '') {
			$resolvedCode = (string)($data['code'] ?? '');
		}

		return $this->tenderTypeRecord(data: $data, name: $name, code: $resolvedCode, glAccount: $glAccount);
	}//end validateTenderTypePayload()

	/**
	 * Require a name, a code (unless allowed missing) and a GL account.
	 *
	 * @param string $name The trimmed name.
	 * @param string $code The trimmed code.
	 * @param string $glAccount The trimmed GL account.
	 * @param bool $allowMissingCode Whether an empty code is allowed.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException When a required field is empty.
	 */
	private function assertTenderTypeFields(string $name, string $code, string $glAccount, bool $allowMissingCode): void {
		if ($name === '') {
			throw new OCSBadRequestException('Name is required');
		}

		if ($allowMissingCode === false && $code === '') {
			throw new OCSBadRequestException('Code is required');
		}

		if ($glAccount === '') {
			throw new OCSBadRequestException('GL account is required');
		}
	}//end assertTenderTypeFields()

	/**
	 * The normalised tender-type record.
	 *
	 * @param array<string, mixed> $data The raw tender-type payload.
	 * @param string $name The trimmed name.
	 * @param string $code The resolved code.
	 * @param string $glAccount The trimmed GL account.
	 *
	 * @return array<string, mixed> The tender-type record.
	 */
	private function tenderTypeRecord(array $data, string $name, string $code, string $glAccount): array {
		return [
			'name' => $name,
			'code' => $code,
			'description' => (string)($data['description'] ?? ''),
			'glAccount' => $glAccount,
			'requiresReference' => (bool)($data['requiresReference'] ?? false),
			'requiresPin' => (bool)($data['requiresPin'] ?? false),
			'allowsChange' => (bool)($data['allowsChange'] ?? false),
			'isActive' => (bool)($data['isActive'] ?? true),
			'sortOrder' => (int)($data['sortOrder'] ?? 0),
		];
	}//end tenderTypeRecord()

	/**
	 * Count active tenders that reference a tender type.
	 *
	 * @param string $tenderTypeId The tender type UUID.
	 *
	 * @return int The count.
	 */
	private function countTendersForType(string $tenderTypeId): int {
		if ($tenderTypeId === '') {
			return 0;
		}

		$count = 0;
		foreach ($this->tenderRowsOfType(tenderTypeId: $tenderTypeId) as $row) {
			if ((string)($row['tenderType'] ?? '') === $tenderTypeId) {
				$count++;
			}
		}

		return $count;
	}//end countTendersForType()

	/**
	 * The tender rows that reference a tender type, none when the store cannot answer.
	 *
	 * @param string $tenderTypeId The tender type UUID.
	 *
	 * @return iterable<array<string, mixed>> The rows.
	 */
	private function tenderRowsOfType(string $tenderTypeId): iterable {
		$query = $this->tenderQuery(tenderTypeId: $tenderTypeId);

		try {
			return $this->resultRows(result: $this->getObjectService()->findAll(config: $query));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to count tenders for type',
				['tenderTypeId' => $tenderTypeId, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end tenderRowsOfType()

	/**
	 * The store query for the tenders that reference a tender type.
	 *
	 * @param string $tenderTypeId The tender type UUID.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function tenderQuery(string $tenderTypeId): array {
		[$register, $schema] = $this->config(schemaKey: 'posTender_schema');

		return [
			'filters' => ['tenderType' => $tenderTypeId],
			'register' => $register,
			'schema' => $schema,
		];
	}//end tenderQuery()

	// ---------------------------------------------------------------------
	// Internals — OR ObjectService accessors.
	// ---------------------------------------------------------------------

	/**
	 * Save (create or update) a tender type via OR ObjectService.
	 *
	 * @param string $id The UUID (empty for create).
	 * @param array<string, mixed> $payload The normalised payload.
	 *
	 * @return array<string, mixed> The saved tender type.
	 */
	private function saveTenderType(string $id, array $payload): array {
		return $this->persist(
			schemaKey: 'posTenderType_schema',
			id: $id,
			payload: $payload,
			label: 'tender type',
			failure: static fn (): Throwable => new OCSBadRequestException('Failed to save tender type')
		);
	}//end saveTenderType()

	/**
	 * Save (create or update) a tender via OR ObjectService.
	 *
	 * @param string $id The UUID (empty for create).
	 * @param array<string, mixed> $payload The tender payload.
	 *
	 * @return array<string, mixed> The saved tender.
	 *
	 * @psalm-suppress UnusedReturnValue One caller keeps the saved tender, the patch caller does not.
	 */
	private function saveTender(string $id, array $payload): array {
		return $this->persist(
			schemaKey: 'posTender_schema',
			id: $id,
			payload: $payload,
			label: 'tender',
			failure: static fn (): Throwable => new InvalidTenderException('Failed to save tender', statusCode: 400)
		);
	}//end saveTender()

	/**
	 * Save one object of a schema through OR ObjectService, logging and translating a failure.
	 *
	 * @param string $schemaKey The app-config key of the schema.
	 * @param string $id The UUID (empty for create).
	 * @param array<string, mixed> $payload The payload.
	 * @param string $label What is saved, for the log line.
	 * @param callable(): Throwable $failure Builds the exception thrown when the save fails.
	 *
	 * @return array<string, mixed> The saved object.
	 */
	private function persist(string $schemaKey, string $id, array $payload, string $label, callable $failure): array {
		[$register, $schema] = $this->config(schemaKey: $schemaKey);

		try {
			$saved = $this->getObjectService()->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $id
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq POS tender: failed to save '.$label,
				['id' => $id, 'exception' => $e->getMessage()]
			);
			throw $failure();
		}

		return $this->toArray(object: $saved);
	}//end persist()

	/**
	 * Fetch one tender by UUID.
	 *
	 * @param string $id The tender UUID.
	 *
	 * @return array<string, mixed> The tender.
	 *
	 * @throws OCSNotFoundException
	 */
	private function fetchTender(string $id): array {
		if ($id === '') {
			throw new OCSNotFoundException('Tender not found');
		}

		[$register, $schema] = $this->config(schemaKey: 'posTender_schema');

		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$object = null;
		}

		if ($object === null) {
			throw new OCSNotFoundException('Tender not found');
		}

		return $this->toArray(object: $object);
	}//end fetchTender()

	/**
	 * Fetch one posTransaction by UUID.
	 *
	 * @param string $id The transaction UUID.
	 *
	 * @return array<string, mixed> The transaction.
	 *
	 * @throws OCSNotFoundException
	 */
	private function fetchTransaction(string $id): array {
		$transaction = $this->fetchTransactionOrNull(id: $id);
		if ($transaction === null) {
			throw new OCSNotFoundException('Transaction not found');
		}

		return $transaction;
	}//end fetchTransaction()

	/**
	 * Fetch one posTransaction by UUID (null on miss instead of throw).
	 *
	 * @param string $id The transaction UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function fetchTransactionOrNull(string $id): ?array {
		if ($id === '') {
			return null;
		}

		[$register, $schema] = $this->config(schemaKey: 'posTransaction_schema');

		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end fetchTransactionOrNull()

	/**
	 * Resolve the register + schema-key into their stored IDs.
	 *
	 * @param string $schemaKey The schema app-config key (e.g. `posTender_schema`).
	 *
	 * @return array{0: string, 1: string} The [register, schema] pair.
	 *
	 * @throws OCSNotFoundException When the register or schema is unconfigured.
	 */
	private function config(string $schemaKey): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');

		if ($register === '' || $schema === '') {
			throw new OCSNotFoundException('Tender register of schema is not configured');
		}

		return [$register, $schema];
	}//end config()

	/**
	 * Resolve the OR ObjectService.
	 *
	 * @return object The OR ObjectService.
	 *
	 * @throws RuntimeException When OR is not available.
	 */
	private function getObjectService(): object {
		// Availability established before the reach (ADR-083) — the lookup names
		// OpenRegister only as a string, so without this the dependency is
		// declared nowhere a reader or a gate can see it. Converting to a typed
		// constructor property is the ADR's preferred shape: pipelinq#1160.
		if (class_exists('\OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException('The OpenRegister app is not installed');
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			throw new RuntimeException('OpenRegister is not available');
		}
	}//end getObjectService()

	/**
	 * Best-effort CloudEvent dispatch through OR WebhookService.
	 *
	 * @param TenderPostedEvent $event The event to dispatch.
	 *
	 * @return void
	 */
	private function dispatchWebhook(TenderPostedEvent $event): void {
		try {
			$webhookService = $this->container->get('OCA\\OpenRegister\\Service\\WebhookService');
		} catch (Throwable $e) {
			$this->logger->debug(
				'Pipelinq POS tender: WebhookService unavailable; skipping external dispatch',
				['tenderId' => $event->getTenderUuid()]
			);
			return;
		}

		try {
			$webhookService->dispatchEvent(
				_event: new Event(),
				eventName: self::EVENT_TENDER_POSTED,
				payload: $event->toCloudEvent()
			);
		} catch (Throwable $e) {
			$this->logger->info(
				'Pipelinq POS tender: webhook dispatch failed (no consumer or OR offline)',
				['tenderId' => $event->getTenderUuid()]
			);
		}
	}//end dispatchWebhook()

	/**
	 * Normalise a findAll result envelope into a plain list of rows.
	 *
	 * @param mixed $result The OR result.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function resultRows(mixed $result): array {
		if (is_array($result) === false) {
			return [];
		}

		$rows = $result;
		if (isset($result['results']) === true && is_array($result['results']) === true) {
			$rows = $result['results'];
		}

		$out = [];
		foreach ($rows as $row) {
			$arr = $this->toArray(object: $row);
			if ($arr !== []) {
				$out[] = $arr;
			}
		}

		return $out;
	}//end resultRows()

	/**
	 * Normalise an OR entity/array into a plain array.
	 *
	 * @param mixed $object The OR object.
	 *
	 * @return array<string, mixed> The array.
	 */
	private function toArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === false) {
			return [];
		}

		return ($this->objectPayload(object: $object) ?? (array)$object);
	}//end toArray()

	/**
	 * An OR entity's payload: its jsonSerialize() array, else its getObject() array, else null.
	 *
	 * @param object $object The OR object.
	 *
	 * @return array<string, mixed>|null The payload, or null when it offers none.
	 */
	private function objectPayload(object $object): ?array {
		if (method_exists($object, 'jsonSerialize') === true) {
			$serialised = $object->jsonSerialize();
			if (is_array($serialised) === true) {
				return $serialised;
			}
		}

		if (method_exists($object, 'getObject') === true) {
			$data = $object->getObject();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return null;
	}//end objectPayload()

	/**
	 * Extract the canonical UUID from an OR object envelope.
	 *
	 * @param array<string, mixed> $entity The OR object.
	 *
	 * @return string The UUID, or empty when not present.
	 */
	private function extractId(array $entity): string {
		$self = ($entity['@self'] ?? []);
		if (is_array($self) === true && isset($self['id']) === true) {
			return (string)$self['id'];
		}

		if (isset($entity['id']) === true) {
			return (string)$entity['id'];
		}

		if (isset($entity['uuid']) === true) {
			return (string)$entity['uuid'];
		}

		return '';
	}//end extractId()

	/**
	 * Now in ISO-8601 UTC.
	 *
	 * @return string The timestamp.
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end nowIso()
}//end class
