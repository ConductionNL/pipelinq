<?php

/**
 * Unit tests for PosRefundService.
 *
 * Covers the server-authoritative proportional refund calculation
 * (recalculateLine / recalculateTotals) and the confirm / reject lifecycle which
 * now routes through OpenRegister's TransitionEngine. The manager gate and the
 * cumulative over-refund cap live in PosRefundManagerGuard; here a fake engine
 * runs the REAL guard (constructed with the same fakes) and then performs the
 * load → guard → save → return that OR's engine does, so the cap / manager
 * behaviour is exercised end-to-end without a live OR. The reversal +
 * stock-movement CloudEvent shapes are asserted on the fake WebhookService.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Lifecycle\PosRefundManagerGuard;
use OCA\Pipelinq\Service\PosRefundService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * A fake OpenRegister ObjectService capturing saves and answering finds from
 * an in-memory store keyed by schema id + object id.
 */
class FakeObjectService extends ObjectService {
	/** @var array<string, array<string, array<string, mixed>>> */
	public array $store = [];

	/** @var array<int, array<string, mixed>> */
	public array $saves = [];

	/**
	 * Read one row from the schema table.
	 *
	 * Every parameter after `$schema` exists only to match the parent
	 * signature — PHP checks compatibility at CLASS-LOAD time, so a narrowed
	 * override is a fatal before test 1 rather than a test failure.
	 *
	 * @param integer|string $id The object UUID.
	 * @param array<string, mixed>|null $_extend Unused.
	 * @param boolean $files Unused.
	 * @param string|int|null $register Unused — single-register fake.
	 * @param string|int|null $schema The schema key.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 * @param boolean $_render Unused.
	 * @param boolean $_audit Unused.
	 *
	 * @return ObjectEntityInterface|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 */
	public function find(
		int|string $id,
		ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?ObjectEntityInterface {
		$_extend = $options?->extend ?? [];
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		$_render = $options?->render ?? true;
		$_audit = $options?->audit ?? true;
		$row = ($this->store[(string)$schema][(string)$id] ?? null);
		if ($row === null) {
			return null;
		}

		return self::entity(uuid: (string)$id, row: $row);
	}

	/**
	 * Query rows within a schema table.
	 *
	 * @param array<string, mixed> $config The findAll config.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$filters = $config['filters'] ?? [];
		$schema = (string)($filters['schema'] ?? '');
		$rows = array_values($this->store[$schema] ?? []);

		return array_values(array_filter($rows, function (array $row) use ($filters): bool {
			foreach (['refund', 'transaction', 'originalTransaction', 'status'] as $key) {
				if (isset($filters[$key]) === true && ($row[$key] ?? null) !== $filters[$key]) {
					return false;
				}
			}

			return true;
		}));
	}

	/**
	 * Upsert a row into a schema table.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param string|null $uuid The row UUID.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 * @param boolean $silent Unused.
	 * @param boolean $_validation Unused.
	 * @param array<string, mixed>|null $uploadedFiles Unused.
	 * @param IUser|null $currentUser Unused.
	 * @param boolean $failIfExists Unused.
	 *
	 * @return ObjectEntityInterface
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Parent signature.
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
		$schemaKey = (string)$schema;
		$key = (string)$uuid;

		$object['id'] = $key;
		$this->store[$schemaKey][$key] = $object;
		$this->saves[] = ['schema' => $schemaKey, 'uuid' => $key, 'object' => $object];

		return self::entity(uuid: $key, row: $object);
	}

	/**
	 * Wrap a stored row in the entity the contract now returns.
	 *
	 * @param string $uuid The object UUID.
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return ObjectEntityInterface
	 */
	private static function entity(string $uuid, array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($row);

		return $entity;
	}
}

/**
 * A fake WebhookService capturing dispatched CloudEvents.
 */
class FakeWebhookService extends WebhookService {
	/** @var array<int, array{eventName: string, payload: array<string, mixed>}> */
	public array $events = [];

	/**
	 * When set, every dispatch throws it (a consumer or OpenRegister that is down).
	 *
	 * @var \Throwable|null
	 */
	public ?\Throwable $failWith = null;

	/**
	 * Deliberately does NOT call parent::__construct().
	 *
	 * In CI the real openregister is checked out, so this subclass binds to the
	 * REAL `WebhookService`, whose constructor requires six collaborators — not
	 * to pipelinq's constructor-less stub. Without this, `new FakeWebhookService()`
	 * raises `ArgumentCountError: Too few arguments ... 0 passed`, which a bare
	 * local run (stub only) can never surface.
	 *
	 * `dispatchEvent()` is fully overridden, so no parent state is ever read.
	 * Same pattern as `FakeRefundTransitionEngine` below.
	 */
	public function __construct() {
	}//end __construct()

	/**
	 * @param string|Event|null $eventName The event name (an Event here is the published positional form).
	 * @param array<string, mixed>|string|null $payload The payload (the event name in the positional form).
	 * @param array<string, mixed>|null $positionalPayload The payload in the positional form.
	 * @param Event|null $_event The originating event; not read.
	 */
	public function dispatchEvent(
		string|Event|null $eventName = null,
		array|string|null $payload = null,
		?array $positionalPayload = null,
		?Event $_event = null,
	): void {
		if ($eventName instanceof Event) {
			$eventName = $payload;
			$payload   = $positionalPayload;
		}

		if ($this->failWith !== null) {
			throw $this->failWith;
		}

		$this->events[] = ['eventName' => $eventName, 'payload' => $payload];
	}
}

/**
 * A fake TransitionEngine that mirrors OpenRegister's transition() contract for
 * the posRefund schema: it loads the refund, runs the REAL PosRefundManagerGuard
 * (manager + over-refund cap), and — when allowed — flips the status to the
 * declared target and persists via the fake ObjectService. A guard denial is
 * thrown as a RuntimeException carrying the guard message, exactly as OR's
 * HookStoppedException would, so the service's error mapping is exercised.
 */
class FakeRefundTransitionEngine extends TransitionEngine {
	/**
	 * @param FakeObjectService $objects The in-memory object store.
	 * @param PosRefundManagerGuard $guard The real guard under test.
	 * @param string $userId The caller uid the engine attributes.
	 */
	public function __construct(
		private FakeObjectService $objects,
		private PosRefundManagerGuard $guard,
		private string $userId,
	) {
	}

	/**
	 * Mirrors the real declaration, checked against openregister
	 * `origin/development`, `lib/Service/Lifecycle/TransitionEngine.php:257`:
	 *   `public function transition(string $objectId, string $action, array $data = []): ObjectEntity`
	 *
	 * The third parameter arrived upstream on 2026-08-21 in openregister
	 * `113f0520` ("accept declared transition inputs"). CI installs
	 * openregister from `development` at run time, so the contract moved under
	 * this repo without a commit here: the last green run was 11:24, the
	 * contract landed at 13:40, and every PHPUnit leg then died with
	 *   Declaration of …FakeRefundTransitionEngine::transition(…) must be
	 *   compatible with …
	 * before test 1, printing no tally — the same shape this docblock already
	 * describes for the earlier `: array` mismatch.
	 *
	 * The fourth parameter, `?IUser $actor`, arrived upstream later; it is
	 * accepted and ignored for the same reason, and an optional extra
	 * parameter keeps the override compatible with older declarations too.
	 *
	 * `$data` is accepted and ignored: nothing in these tests exercises
	 * declared inputs, and pretending to honour them would assert behaviour
	 * this double does not have.
	 *
	 * This double previously returned `array`. Against the local stub, which
	 * declared the weaker `: mixed`, that was a legal covariant override — so
	 * the bare unit run declared it and reported a tally. Against the REAL class
	 * (CI runs inside a Nextcloud with openregister enabled) PHP refused to
	 * declare it and the suite died before test 1, printing no summary at all.
	 *
	 * Returning an array also meant the tests exercised a branch production
	 * never takes: PosRefundService::toArray() tries `is_array()` FIRST, so the
	 * double's array short-circuited it, while the real engine hands back an
	 * entity and the `jsonSerialize()` path is the one that actually runs. The
	 * assertions were reading back the array the fake had just written.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 */
	public function transition(string $objectId, string $action, array $data = [], ?IUser $actor = null): ObjectEntity {
		$refund = $this->objects->store['posRefund_schema'][$objectId] ?? null;
		if ($refund === null) {
			throw new \RuntimeException(sprintf('Object "%s" not found.', $objectId));
		}

		$current = (string)($refund['status'] ?? '');
		$allowedFrom = ['pending'];
		if (in_array($current, $allowedFrom, true) === false) {
			throw new \RuntimeException(
				sprintf('Transition "%s" is not allowed from current state "%s".', $action, $current)
			);
		}

		$result = $this->guard->check($refund, $action, $this->userId);
		if ($result->isAllowed() === false) {
			throw new \RuntimeException((string)$result->getMessage());
		}

		$target = $action === 'complete' ? 'completed' : 'rejected';
		$refund['status'] = $target;
		$this->objects->store['posRefund_schema'][$objectId] = $refund;

		$entity = new ObjectEntity();
		$entity->setUuid($objectId);
		$entity->setObject($refund);

		return $entity;
	}
}

/**
 * Tests for PosRefundService.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) The lifecycle has many small,
 *  single-purpose behaviours each asserted independently.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires the fakes the refund
 *  lifecycle legitimately exercises.
 */
class PosRefundServiceTest extends TestCase {
	private PosRefundService $service;

	private IGroupManager $groupManager;

	private IAppConfig $appConfig;

	private FakeObjectService $objects;

	private FakeWebhookService $webhooks;

	private LoggerInterface $logger;

	/**
	 * The uid the fake engine attributes the transition to (the caller).
	 *
	 * @var string
	 */
	private string $callerUid = 'boss';

	/**
	 * Build the service with fakes wired into the container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeObjectService();
		$this->webhooks = new FakeWebhookService();

		$this->appConfig = $this->createMock(IAppConfig::class);
		// Resolve register + every *_schema key to a stable id (the key itself).
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') {
				if ($key === 'register') {
					return 'reg';
				}
				if ($key === 'pos_manager_group') {
					return $default;
				}
				return $key;
			}
		);

		$this->groupManager = $this->createMock(IGroupManager::class);

		$container = $this->createMock(ContainerInterface::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->logger = $logger;

		$policy = new PosAccessPolicy(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
		);

		$guardContainer = $this->createMock(ContainerInterface::class);
		$guardContainer->method('get')->willReturnCallback(function (string $id) {
			if ($id === 'OCA\OpenRegister\Service\ObjectService') {
				return $this->objects;
			}
			throw new \RuntimeException('unknown service ' . $id);
		});

		$guard = new PosRefundManagerGuard(
			policy: $policy,
			container: $guardContainer,
			appConfig: $this->appConfig,
			logger: $logger,
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$engine = new FakeRefundTransitionEngine(
			objects: $this->objects,
			guard: $guard,
			userId: $this->callerUid
		);

		$container->method('get')->willReturnCallback(function (string $id) use ($engine) {
			if ($id === 'OCA\OpenRegister\Service\ObjectService') {
				return $this->objects;
			}
			if ($id === 'OCA\OpenRegister\Service\WebhookService') {
				return $this->webhooks;
			}
			if ($id === 'OCA\OpenRegister\Service\Lifecycle\TransitionEngine') {
				return $engine;
			}
			throw new \RuntimeException('unknown service ' . $id);
		});

		$this->service = new PosRefundService(
			appConfig: $this->appConfig,
			logger: $logger,
			webhookService: $this->webhooks,
			objectService: $this->objects,
			transitionEngine: $engine,
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);
	}//end setUp()

	/**
	 * Seed a transaction, an original line, a refund and a refund line.
	 *
	 * @param array<string, mixed> $refundOverrides Overrides for the refund.
	 * @param array<string, mixed> $refundLineOverrides Overrides for the refund line.
	 * @param array<string, mixed> $originalOverrides Overrides for the original line.
	 * @param array<string, mixed> $txnOverrides Overrides for the transaction.
	 *
	 * @return void
	 */
	private function seed(
		array $refundOverrides = [],
		array $refundLineOverrides = [],
		array $originalOverrides = [],
		array $txnOverrides = [],
	): void {
		$this->objects->store['posTransaction_schema']['txn-1'] = array_merge([
			'id' => 'txn-1',
			'total' => 121.00,
			'status' => 'settled',
		], $txnOverrides);

		$this->objects->store['posTransactionLine_schema']['line-1'] = array_merge([
			'id' => 'line-1',
			'quantity' => 2,
			'taxAmount' => 21.00,
			'lineTotal' => 121.00,
			'product' => 'prod-1',
		], $originalOverrides);

		$this->objects->store['posRefund_schema']['ref-1'] = array_merge([
			'id' => 'ref-1',
			'reference' => 'RET-1',
			'originalTransaction' => 'txn-1',
			'cashier' => 'admin',
			'status' => 'pending',
			'refundReason' => 'reason-damaged',
			'paymentMethod' => 'card_visa',
			'paymentReference' => 'VISA-1',
		], $refundOverrides);

		$this->objects->store['posRefundLine_schema']['rl-1'] = array_merge([
			'id' => 'rl-1',
			'refund' => 'ref-1',
			'originalLine' => 'line-1',
			'returnedQuantity' => 1,
			'returnReason' => 'reason-damaged',
			'restock' => true,
		], $refundLineOverrides);
	}//end seed()

	/**
	 * recalculateLine computes the proportional tax and total for a partial qty.
	 *
	 * Original: qty 2, tax 21.00, total 121.00. Returning 1 => half.
	 *
	 * @return void
	 */
	public function testRecalculateLinePartialProportion(): void {
		$computed = $this->service->recalculateLine([
			'quantity' => 2,
			'taxAmount' => 21.00,
			'lineTotal' => 121.00,
		], 1.0);

		$this->assertSame(0.5, $computed['ratio']);
		$this->assertSame(10.50, $computed['taxAmount']);
		$this->assertSame(60.50, $computed['lineTotal']);
	}//end testRecalculateLinePartialProportion()

	/**
	 * Returning 1 of 3 "Broodje kaas" (4.25 at 9%: line tax 1.15, line total
	 * 13.90) refunds a third of the stored line: tax 0.38, total 4.63.
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md#scenario-7-refund-partial-quantity
	 *
	 * @return void
	 */
	public function testReturningOneOfThreeRefundsAThirdOfTheLine(): void {
		$computed = $this->service->recalculateLine([
			'quantity' => 3,
			'taxAmount' => 1.15,
			'lineTotal' => 13.90,
		], 1.0);

		$this->assertEqualsWithDelta(1 / 3, $computed['ratio'], 0.000001);
		$this->assertSame(0.38, $computed['taxAmount']);
		$this->assertSame(4.63, $computed['lineTotal']);
	}//end testReturningOneOfThreeRefundsAThirdOfTheLine()

	/**
	 * recalculateLine clamps a returnedQty above the original quantity to the
	 * full line so an over-quantity return can never inflate the refund.
	 *
	 * @return void
	 */
	public function testRecalculateLineClampsExcessQuantity(): void {
		$computed = $this->service->recalculateLine([
			'quantity' => 2,
			'taxAmount' => 21.00,
			'lineTotal' => 121.00,
		], 99.0);

		$this->assertSame(1.0, $computed['ratio']);
		$this->assertSame(21.00, $computed['taxAmount']);
		$this->assertSame(121.00, $computed['lineTotal']);
	}//end testRecalculateLineClampsExcessQuantity()

	/**
	 * recalculateTotals aggregates the refund lines into refundAmount + totalTax
	 * computed from the persisted original-line tax, ignoring client values.
	 *
	 * @return void
	 */
	public function testRecalculateTotalsAggregatesServerSide(): void {
		// Client lies that taxAmount is 999 — it must be overwritten.
		$this->seed([], ['taxAmount' => 999, 'lineTotal' => 999]);

		$refund = $this->service->recalculateTotals('ref-1');

		// Half of (tax 21, total 121) => tax 10.50, gross 60.50, net 50.00.
		$this->assertSame(50.00, $refund['refundAmount']);
		$this->assertSame(10.50, $refund['totalTax']);
	}//end testRecalculateTotalsAggregatesServerSide()

	/**
	 * A full-quantity refund yields the full line tax and total, completed via
	 * the engine + real guard.
	 *
	 * @return void
	 */
	public function testConfirmFullRefund(): void {
		$this->seed([], ['returnedQuantity' => 2]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$refund = $this->service->confirmRefund('ref-1', 'boss');

		$this->assertSame('completed', $refund['status']);
		$this->assertSame(100.00, $refund['refundAmount']);
		$this->assertSame(21.00, $refund['totalTax']);
		$this->assertNotEmpty($refund['confirmedAt']);
	}//end testConfirmFullRefund()

	/**
	 * Confirm rejects when the refund exceeds the original transaction total
	 * (over-refund cap, enforced by PosRefundManagerGuard).
	 *
	 * @return void
	 */
	public function testConfirmRejectsOverRefund(): void {
		// Original transaction total only 10; line total 121 => exceeds.
		$this->seed([], ['returnedQuantity' => 2], [], ['total' => 10.00]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessageMatches('/overschrijdt originele totaal/');

		$this->service->confirmRefund('ref-1', 'boss');
	}//end testConfirmRejectsOverRefund()

	/**
	 * The cumulative cap counts already-completed refunds for the same
	 * transaction: a second partial refund that tips over the total is rejected.
	 *
	 * @return void
	 */
	public function testConfirmRejectsCumulativeOverRefund(): void {
		$this->seed([], ['returnedQuantity' => 1]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		// A prior completed refund for txn-1 already used 70.00 of the 121 total.
		$this->objects->store['posRefund_schema']['ref-prior'] = [
			'id' => 'ref-prior',
			'originalTransaction' => 'txn-1',
			'status' => 'completed',
			'refundAmount' => 60.00,
			'totalTax' => 10.00,
		];

		// This refund is half the line = gross 60.50; 70 + 60.50 = 130.50 > 121.
		$this->expectException(OCSBadRequestException::class);
		$this->service->confirmRefund('ref-1', 'boss');
	}//end testConfirmRejectsCumulativeOverRefund()

	/**
	 * A second partial refund within the remaining cap is accepted.
	 *
	 * @return void
	 */
	public function testConfirmAcceptsCumulativeWithinCap(): void {
		$this->seed([], ['returnedQuantity' => 1]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		// Prior completed refund used only 30.00; remaining is 91 > 60.50 gross.
		$this->objects->store['posRefund_schema']['ref-prior'] = [
			'id' => 'ref-prior',
			'originalTransaction' => 'txn-1',
			'status' => 'completed',
			'refundAmount' => 25.00,
			'totalTax' => 5.00,
		];

		$refund = $this->service->confirmRefund('ref-1', 'boss');
		$this->assertSame('completed', $refund['status']);
	}//end testConfirmAcceptsCumulativeWithinCap()

	/**
	 * Confirm is manager-gated and fails closed for a non-manager (the guard
	 * denies inside the engine → 403).
	 *
	 * @return void
	 */
	public function testConfirmManagerGateFailsClosed(): void {
		$this->seed();
		$this->groupManager->method('isAdmin')->willReturn(false);
		// No manager group configured (appConfig returns the default '').

		$this->expectException(OCSForbiddenException::class);
		$this->service->confirmRefund('ref-1', 'clerk');
	}//end testConfirmManagerGateFailsClosed()

	/**
	 * Confirm rejects when the original transaction does not exist (orphan).
	 *
	 * @return void
	 */
	public function testConfirmRejectsOrphanTransaction(): void {
		$this->seed(['originalTransaction' => 'missing-txn']);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->expectException(\OCP\AppFramework\OCS\OCSNotFoundException::class);
		$this->service->confirmRefund('ref-1', 'boss');
	}//end testConfirmRejectsOrphanTransaction()

	/**
	 * Confirm rejects a non-pending refund (immutability of completed refunds);
	 * the engine refuses the transition from a non-pending state.
	 *
	 * @return void
	 */
	public function testConfirmRejectsNonPending(): void {
		$this->seed(['status' => 'completed']);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->expectException(OCSBadRequestException::class);
		$this->service->confirmRefund('ref-1', 'boss');
	}//end testConfirmRejectsNonPending()

	/**
	 * Confirm emits a reversal CloudEvent with negative amounts and the
	 * accounting fields from the design envelope.
	 *
	 * @return void
	 */
	public function testConfirmEmitsReversalEvent(): void {
		$this->seed([], ['returnedQuantity' => 2]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->service->confirmRefund('ref-1', 'boss');

		$reversal = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === PosRefundService::EVENT_REFUND_COMPLETED
		));
		$this->assertCount(1, $reversal);

		$data = $reversal[0]['payload']['data'];
		$this->assertSame('1.0', $reversal[0]['payload']['specversion']);
		$this->assertSame('ref-1', $data['refundId']);
		$this->assertSame('txn-1', $data['originalTransactionId']);
		$this->assertSame('RET-1', $data['reference']);
		$this->assertSame(100.00, $data['refundAmount']);
		$this->assertSame(21.00, $data['totalTax']);
		$this->assertSame(-100.00, $data['reversalAmount']);
		$this->assertSame(-21.00, $data['reversalTax']);
		$this->assertSame('card_visa', $data['paymentMethod']);
		$this->assertSame('VISA-1', $data['paymentReference']);
		$this->assertSame(
			[
				'refundId', 'reference', 'originalTransactionId', 'cashier', 'refundReason',
				'refundAmount', 'totalTax', 'reversalAmount', 'reversalTax',
				'paymentMethod', 'paymentReference', 'confirmedAt',
			],
			array_keys($data)
		);
	}//end testConfirmEmitsReversalEvent()

	/**
	 * Every payment method of the original sale reaches Shillinq on the
	 * reversal event, with its reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testTheReversalEventCarriesEachPaymentMethod(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);
		$methods = ['cash' => '', 'card_visa' => 'VISA-7', 'card_mastercard' => 'MC-7', 'digital_wallet' => 'WAL-7'];

		foreach ($methods as $method => $reference) {
			$this->webhooks->events = [];
			$this->seed(['paymentMethod' => $method, 'paymentReference' => $reference], ['returnedQuantity' => 1]);

			$this->service->confirmRefund('ref-1', 'boss');

			$reversal = array_values(array_filter($this->webhooks->events,
				fn (array $e): bool => $e['eventName'] === PosRefundService::EVENT_REFUND_COMPLETED
			));
			$this->assertCount(1, $reversal, $method);
			$this->assertSame($method, $reversal[0]['payload']['data']['paymentMethod']);
			$this->assertSame($reference, $reversal[0]['payload']['data']['paymentReference']);
		}
	}//end testTheReversalEventCarriesEachPaymentMethod()

	/**
	 * Only restock=true lines emit a stock-movement event, with a positive
	 * quantity and the design envelope fields.
	 *
	 * @return void
	 */
	public function testConfirmEmitsStockMovementOnlyForRestockedLines(): void {
		$this->seed([], ['returnedQuantity' => 2, 'restock' => true]);
		// Add a second, non-restock line on the same refund.
		$this->objects->store['posTransactionLine_schema']['line-2'] = [
			'id' => 'line-2',
			'quantity' => 1,
			'taxAmount' => 0.0,
			'lineTotal' => 0.0,
			'product' => 'prod-2',
		];
		$this->objects->store['posRefundLine_schema']['rl-2'] = [
			'id' => 'rl-2',
			'refund' => 'ref-1',
			'originalLine' => 'line-2',
			'returnedQuantity' => 1,
			'restock' => false,
		];

		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->service->confirmRefund('ref-1', 'boss');

		$movements = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === PosRefundService::EVENT_STOCK_MOVEMENT
		));
		$this->assertCount(1, $movements);

		$data = $movements[0]['payload']['data'];
		$this->assertSame('refund_return', $data['transactionType']);
		$this->assertSame('ref-1', $data['refundId']);
		$this->assertSame('prod-1', $data['productId']);
		$this->assertSame(2.0, $data['quantity']);
		$this->assertSame('piece', $data['unit']);
	}//end testConfirmEmitsStockMovementOnlyForRestockedLines()

	/**
	 * Every refund step writes through OpenRegister's object service, the write its
	 * audit trail records: the recount saves the line and the refund, a confirm
	 * stamps the completion on the refund, a rejection stamps the reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testEveryRefundStepSavesThroughTheObjectService(): void {
		$this->seed([], ['returnedQuantity' => 2]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->service->recalculateTotals('ref-1');
		$recount = array_column($this->objects->saves, 'schema');
		$this->assertContains('posRefundLine_schema', $recount);
		$this->assertContains('posRefund_schema', $recount);

		$this->objects->saves = [];
		$this->service->confirmRefund('ref-1', 'boss');
		$confirmSaves = array_values(array_filter(
			$this->objects->saves,
			static fn (array $save): bool => $save['schema'] === 'posRefund_schema' && isset($save['object']['confirmedAt'])
		));
		$this->assertNotEmpty($confirmSaves);
		$this->assertSame('ref-1', $confirmSaves[0]['uuid']);

		$this->seed([], ['returnedQuantity' => 1]);
		$this->objects->saves = [];
		$this->service->rejectRefund('ref-1', 'Customer changed their mind', 'boss');
		$rejectSaves = array_values(array_filter(
			$this->objects->saves,
			static fn (array $save): bool => $save['schema'] === 'posRefund_schema'
		));
		$this->assertNotEmpty($rejectSaves);
		$this->assertSame('Customer changed their mind', $rejectSaves[0]['object']['rejectionReason']);
		$this->assertArrayHasKey('rejectedAt', $rejectSaves[0]['object']);
	}//end testEveryRefundStepSavesThroughTheObjectService()

	/**
	 * Confirming a refund of two lines, one restocked, hands the books one reversal
	 * of the whole refund and one stock movement, for the restocked line only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testTheBookkeepingHandOffIsOneReversalAndOneMovementForTheRestockedLine(): void {
		$this->seed([], ['returnedQuantity' => 1, 'restock' => true]);
		$this->objects->store['posTransactionLine_schema']['line-2'] = [
			'id' => 'line-2',
			'quantity' => 1,
			'taxAmount' => 0.0,
			'lineTotal' => 10.0,
			'product' => 'prod-2',
		];
		$this->objects->store['posRefundLine_schema']['rl-2'] = [
			'id' => 'rl-2',
			'refund' => 'ref-1',
			'originalLine' => 'line-2',
			'returnedQuantity' => 1,
			'restock' => false,
		];
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->service->confirmRefund('ref-1', 'boss');

		$names = array_column($this->webhooks->events, 'eventName');
		$this->assertSame(1, count(array_keys($names, PosRefundService::EVENT_REFUND_COMPLETED, true)));
		$this->assertSame(1, count(array_keys($names, PosRefundService::EVENT_STOCK_MOVEMENT, true)));

		$reversal = array_values(array_filter(
			$this->webhooks->events,
			static fn (array $event): bool => $event['eventName'] === PosRefundService::EVENT_REFUND_COMPLETED
		));
		$this->assertSame('ref-1', $reversal[0]['payload']['data']['refundId']);
		// Half of the first line (50.00 net, 10.50 tax) plus the whole second line (10.00 net).
		$this->assertSame(-60.0, $reversal[0]['payload']['data']['reversalAmount']);
		$this->assertSame(-10.5, $reversal[0]['payload']['data']['reversalTax']);
	}//end testTheBookkeepingHandOffIsOneReversalAndOneMovementForTheRestockedLine()

	/**
	 * A refund stays completed when its CloudEvents cannot be delivered: both
	 * failures are logged for investigation and nothing is thrown at the cashier.
	 *
	 * @return void
	 */
	public function testAFailingEventDeliveryLeavesTheRefundCompletedAndIsLogged(): void {
		$this->seed([], ['returnedQuantity' => 2, 'restock' => true]);
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->webhooks->failWith = new \RuntimeException('consumer down');

		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$refund = $this->service->confirmRefund('ref-1', 'boss');

		$this->assertSame('completed', $refund['status']);
		$this->assertSame('completed', $this->objects->store['posRefund_schema']['ref-1']['status']);
		$this->assertEmpty($this->objects->store['posRefund_schema']['ref-1']['cloudEventId'] ?? '', 'no event id is stored for an event that was not delivered');
		$this->assertSame([], $this->webhooks->events);

		$this->assertCount(2, $warnings, 'one warning for the reversal event and one for the stock movement');
		$this->assertStringContainsString('refund CloudEvent not dispatched', $warnings[0][0]);
		$this->assertStringContainsString('stock movement CloudEvent not dispatched', $warnings[1][0]);
		$this->assertSame('consumer down', $warnings[0][1]['exception']);
		$this->assertSame('ref-1', $warnings[1][1]['refundId']);
	}//end testAFailingEventDeliveryLeavesTheRefundCompletedAndIsLogged()

	/**
	 * Reject is manager-gated, requires a reason, and sets the rejected state
	 * without emitting any events.
	 *
	 * @return void
	 */
	public function testRejectSetsStateAndEmitsNoEvents(): void {
		$this->seed();
		$this->groupManager->method('isAdmin')->willReturn(true);

		$refund = $this->service->rejectRefund('ref-1', 'Retourperiode verstreken', 'boss');

		$this->assertSame('rejected', $refund['status']);
		$this->assertCount(0, $this->webhooks->events);
	}//end testRejectSetsStateAndEmitsNoEvents()

	/**
	 * Reject fails closed for a non-manager (guard denies inside the engine).
	 *
	 * @return void
	 */
	public function testRejectManagerGateFailsClosed(): void {
		$this->seed();
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->expectException(OCSForbiddenException::class);
		$this->service->rejectRefund('ref-1', 'reason', 'clerk');
	}//end testRejectManagerGateFailsClosed()

	/**
	 * Reject requires a non-empty reason (service precondition before the engine).
	 *
	 * @return void
	 */
	public function testRejectRequiresReason(): void {
		$this->seed();
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->expectException(OCSBadRequestException::class);
		$this->service->rejectRefund('ref-1', '   ', 'boss');
	}//end testRejectRequiresReason()

	/**
	 * The real PosRefundManagerGuard denies a non-manager and allows an admin —
	 * the direct guard contract that closes the manager-gate hole.
	 *
	 * @return void
	 */
	public function testManagerGuardDirectVerdict(): void {
		$this->seed();
		$this->groupManager->method('isAdmin')->willReturnMap([
			['boss', true],
			['clerk', false],
		]);

		$policy = new PosAccessPolicy(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
		);

		$guardContainer = $this->createMock(ContainerInterface::class);
		$guardContainer->method('get')->willReturnCallback(function (string $id) {
			if ($id === 'OCA\OpenRegister\Service\ObjectService') {
				return $this->objects;
			}
			throw new \RuntimeException('unknown service ' . $id);
		});

		$guard = new PosRefundManagerGuard(
			policy: $policy,
			container: $guardContainer,
			appConfig: $this->appConfig,
			logger: $this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$refund = $this->objects->store['posRefund_schema']['ref-1'];

		$this->assertFalse($guard->check($refund, 'reject', 'clerk')->isAllowed());
		$this->assertTrue($guard->check($refund, 'reject', 'boss')->isAllowed());
		$this->assertFalse($guard->check($refund, 'complete', '')->isAllowed());

		// Sanity: GuardResult contract.
		$this->assertTrue(GuardResult::allow()->isAllowed());
		$this->assertFalse(GuardResult::deny('no')->isAllowed());
	}//end testManagerGuardDirectVerdict()
	/**
	 * Scenario "28 Full refund calculation": refunding both lines of the
	 * worked sale (2 x 10 and 1 x 50 at 21%) gives 70.00 excl. and 14.70 VAT.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testAFullRefundOfTheWorkedSaleGives70And1470(): void {
		$this->seed([], ['returnedQuantity' => 2], ['quantity' => 2, 'taxAmount' => 4.20, 'lineTotal' => 24.20], ['total' => 84.70]);
		$this->objects->store['posTransactionLine_schema']['line-2'] = [
			'id' => 'line-2',
			'quantity' => 1,
			'taxAmount' => 10.50,
			'lineTotal' => 60.50,
			'product' => 'prod-2',
		];
		$this->objects->store['posRefundLine_schema']['rl-2'] = [
			'id' => 'rl-2',
			'refund' => 'ref-1',
			'originalLine' => 'line-2',
			'returnedQuantity' => 1,
			'restock' => true,
		];

		$refund = $this->service->recalculateTotals('ref-1');

		$this->assertSame(70.00, $refund['refundAmount']);
		$this->assertSame(14.70, $refund['totalTax']);
		$this->assertSame(84.70, round($refund['refundAmount'] + $refund['totalTax'], 2));
	}//end testAFullRefundOfTheWorkedSaleGives70And1470()

	/**
	 * Scenario "29 Partial refund scenario": one of two A (2 x 10) and one of
	 * three C (3 x 5) refund 10 and 5; B (1 x 100) has no refund line and
	 * adds nothing.
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md#scenario-29-partial-refund-scenario
	 *
	 * @return void
	 */
	public function testAPartialRefundCountsOnlyTheReturnedShareOfTheChosenLines(): void {
		$this->seed([], ['returnedQuantity' => 1], ['quantity' => 2, 'taxAmount' => 0.0, 'lineTotal' => 20.00], ['total' => 135.00]);
		$this->objects->store['posTransactionLine_schema']['line-b'] = [
			'id' => 'line-b',
			'quantity' => 1,
			'taxAmount' => 0.0,
			'lineTotal' => 100.00,
			'product' => 'prod-b',
		];
		$this->objects->store['posTransactionLine_schema']['line-c'] = [
			'id' => 'line-c',
			'quantity' => 3,
			'taxAmount' => 0.0,
			'lineTotal' => 15.00,
			'product' => 'prod-c',
		];
		$this->objects->store['posRefundLine_schema']['rl-c'] = [
			'id' => 'rl-c',
			'refund' => 'ref-1',
			'originalLine' => 'line-c',
			'returnedQuantity' => 1,
			'restock' => true,
		];

		$refund = $this->service->recalculateTotals('ref-1');

		$this->assertSame(15.00, $refund['refundAmount']);
		$this->assertSame(0.00, $refund['totalTax']);
		$this->assertSame(10.00, $this->objects->store['posRefundLine_schema']['rl-1']['lineTotal']);
		$this->assertSame(5.00, $this->objects->store['posRefundLine_schema']['rl-c']['lineTotal']);
	}//end testAPartialRefundCountsOnlyTheReturnedShareOfTheChosenLines()

	/**
	 * Scenario "17 Stock movement event structure": the event names its type,
	 * the refund_return transaction type, refund, product, a positive
	 * quantity, the unit and the original transaction in its notes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testTheStockMovementEventCarriesEveryField(): void {
		$this->seed([], ['returnedQuantity' => 1, 'restock' => true]);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->service->confirmRefund('ref-1', 'boss');

		$movements = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === PosRefundService::EVENT_STOCK_MOVEMENT
		));
		$this->assertCount(1, $movements);
		$this->assertSame('shillinq.StockMovement', $movements[0]['payload']['type']);
		$this->assertSame(
			[
				'transactionType' => 'refund_return',
				'refundId' => 'ref-1',
				'productId' => 'prod-1',
				'quantity' => 1.0,
				'unit' => 'piece',
				'notes' => 'Return from transaction txn-1',
			],
			$movements[0]['payload']['data']
		);
	}//end testTheStockMovementEventCarriesEveryField()

	/**
	 * Scenario "33 Confirm refund when original transaction not found": the
	 * refusal names the missing receipt and the refund stays pending.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-refund-return/spec.md
	 */
	public function testAnOrphanRefundIsRefusedWithItsMessageAndStaysPending(): void {
		$this->seed(['originalTransaction' => 'missing-txn']);
		$this->groupManager->method('isAdmin')->willReturn(true);

		try {
			$this->service->confirmRefund('ref-1', 'boss');
			$this->fail('An orphan refund was confirmed');
		} catch (\OCP\AppFramework\OCS\OCSNotFoundException $e) {
			$this->assertSame('Originele kassabon niet gevonden. Kan refund niet verwerken.', $e->getMessage());
		}

		$this->assertSame('pending', $this->objects->store['posRefund_schema']['ref-1']['status']);
		$this->assertSame([], $this->webhooks->events);
	}//end testAnOrphanRefundIsRefusedWithItsMessageAndStaysPending()
}//end class
