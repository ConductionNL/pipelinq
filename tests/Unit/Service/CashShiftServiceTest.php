<?php

/**
 * Unit tests for CashShiftService.
 *
 * Exercises the server-authoritative cash-drawer lifecycle end-to-end against an
 * in-memory fake of OpenRegister's ObjectService and WebhookService, with the
 * REAL PosAccessPolicy (operator / manager predicates) wired through a mocked
 * group manager and app config. The core focus is the money math in
 * calculateDiff (expected = float + confirmed sales - drops; diff and percentage;
 * the ±2% tolerance band; and the division-by-zero guard) plus the
 * approve/reject reconciliation transitions, the CloudEvent emission shape and
 * the manager gate failing closed.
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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Service\CashShiftService;
use OCA\Pipelinq\Service\CashShiftSummaryService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

// There is no PSR-4 mapping for `OCA\Pipelinq\Tests\`, and PHPUnit only loads
// files matching its `*Test.php` suffix — so this helper is NOT autoloadable.
// Without this require the runner call throws "class not found", the service's
// catch swallows it, and every pushed-down sales SUM silently reads 0.00.
require_once __DIR__ . '/FakeAggregationRunner.php';

/**
 * A fake OpenRegister ObjectService capturing saves and answering finds from an
 * in-memory store keyed by schema id + object id. New objects (empty uuid) get a
 * deterministic generated id so the lifecycle can chain count -> diff -> approve.
 */
class CashFakeObjectService extends ObjectService {
	/** @var array<string, array<string, array<string, mixed>>> */
	public array $store = [];

	/** @var int */
	private int $seq = 0;

	/**
	 * Read one row from the schema table.
	 *
	 * Everything after `$schema` exists to match the parent signature — PHP
	 * checks compatibility at CLASS-LOAD time, so a narrowed override is a
	 * fatal before test 1 rather than a test failure.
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
			foreach (['shift', 'status'] as $key) {
				if (isset($filters[$key]) === true && ($row[$key] ?? null) !== $filters[$key]) {
					return false;
				}
			}

			return true;
		}));
	}

	/**
	 * Upsert a row into a schema table; an empty uuid creates.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param string|null $uuid The row UUID, or null/'' to create.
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
		if ($key === '') {
			$this->seq++;
			$key = $schemaKey . '-' . $this->seq;
		}

		$object['id'] = $key;
		$this->store[$schemaKey][$key] = $object;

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
 * An AggregationRunner that aggregates over the LIVE posTransaction store.
 *
 * The runner used to be resolved from the container on every call, so it always
 * saw the rows seeded by the time of the call. It is now injected ONCE in
 * setUp() — before any test seeds anything — so it must read the store lazily
 * rather than snapshot it at construction, or every pushed-down SUM would be
 * computed over an empty row set and quietly return null.
 */
class CashLiveAggregationRunner extends AggregationRunner {
	/**
	 * Constructor.
	 *
	 * @param CashFakeObjectService $objects The live in-memory object store.
	 */
	public function __construct(private CashFakeObjectService $objects) {
	}//end __construct()

	/**
	 * Aggregate over the posTransaction rows present RIGHT NOW.
	 *
	 * @param string $registerRef The register ref.
	 * @param string $schemaRef The schema ref.
	 * @param AggregationQuery $query The query value object.
	 *
	 * @return array<string, mixed> The result envelope.
	 */
	public function runAdhocByRef(string $registerRef, string $schemaRef, AggregationQuery $query, bool $bypassRbac=false): array {
		$runner = new FakeAggregationRunner(
			array_values($this->objects->store['posTransaction_schema'] ?? [])
		);

		return $runner->runAdhocByRef($registerRef, $schemaRef, $query);
	}//end runAdhocByRef()
}//end class

/**
 * A fake WebhookService capturing dispatched CloudEvents.
 */
class CashFakeWebhookService extends WebhookService {
	/** @var array<int, array{eventName: string, payload: array<string, mixed>}> */
	public array $events = [];

	/**
	 * Deliberately does NOT call parent::__construct().
	 *
	 * `WebhookService` is one of OpenRegister's CONCRETE classes, not part of
	 * the ADR-084 published contract, and pipelinq's bundled stub for it has no
	 * constructor. But tests/bootstrap.php only pre-declares three stubs
	 * (ObjectEntity, ObjectService, MessageDispatchProvider) — everything else
	 * "falls through to the real app". So in CI, where openregister IS checked
	 * out, this subclass binds to the REAL WebhookService, whose constructor
	 * requires six collaborators (WebhookMapper, LoggerInterface,
	 * WebhookLogMapper, MappingService, MappingMapper, IJobList). Without an
	 * explicit constructor here, `new CashFakeWebhookService()` inherits the
	 * parent's and dies with:
	 *
	 *   ArgumentCountError: Too few arguments to function
	 *   OCA\OpenRegister\Service\WebhookService::__construct(), 0 passed
	 *
	 * A bare local run never sees this, because it only ever has the stub.
	 * Declaring an empty constructor makes the double behave identically in both
	 * environments. Nothing here calls a parent method — `dispatchEvent()` is
	 * fully overridden — so the uninitialised parent state is never read.
	 *
	 * Same pattern as `FakeRefundTransitionEngine` in PosRefundServiceTest.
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

		$this->events[] = ['eventName' => $eventName, 'payload' => $payload];
	}
}

/**
 * Tests for CashShiftService.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The cash lifecycle has many
 *  small, single-purpose behaviours each asserted independently.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the fakes the cash
 *  lifecycle legitimately exercises.
 */
class CashShiftServiceTest extends TestCase {
	private CashShiftService $service;

	private CashFakeObjectService $objects;

	private CashFakeWebhookService $webhooks;

	private IGroupManager $groupManager;

	private IAppConfig $appConfig;

	/**
	 * UIDs that belong to the POS group in a given test.
	 *
	 * @var array<int, string>
	 */
	private array $posGroupMembers = [];

	/**
	 * UIDs that are Nextcloud admins in a given test.
	 *
	 * @var array<int, string>
	 */
	private array $admins = [];

	/**
	 * Build the service with the fakes and the real access policy.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new CashFakeObjectService();
		$this->webhooks = new CashFakeWebhookService();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') {
				if ($key === 'register') {
					return 'reg';
				}

				if ($key === PosAccessPolicy::POS_GROUP_KEY) {
					return $default !== '' ? $default : PosAccessPolicy::POS_GROUP_DEFAULT;
				}

				if ($key === PosAccessPolicy::MANAGER_GROUP_KEY) {
					return $default;
				}

				// Every *_schema key resolves to the key itself as a stable id.
				return $key;
			}
		);

		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->groupManager->method('isAdmin')->willReturnCallback(
			fn (string $uid): bool => in_array($uid, $this->admins, true)
		);
		$this->groupManager->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $group): bool => $group === PosAccessPolicy::POS_GROUP_DEFAULT
				&& in_array($uid, $this->posGroupMembers, true)
		);

		$policy = new PosAccessPolicy(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
		);

		$this->service = new CashShiftService(
			appConfig: $this->appConfig,
			policy: $policy,
			logger: $this->createMock(LoggerInterface::class),
			webhookService: $this->webhooks,
			objectService: $this->objects,
			aggregationRunner: new CashLiveAggregationRunner(objects: $this->objects),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);
	}//end setUp()

	/**
	 * Make the "boss" uid a Nextcloud admin (both POS-user and manager predicates
	 * then pass for it).
	 *
	 * @return void
	 */
	private function asAdmin(): void {
		$this->admins[] = 'boss';
	}

	/**
	 * Seed a shift and a confirmed-sales transaction inside its window.
	 *
	 * @param float $floatAmount The opening float.
	 * @param float $salesTotal The confirmed sales total in-window.
	 *
	 * @return string The seeded shift id.
	 */
	private function seedShift(float $floatAmount, float $salesTotal): string {
		$this->objects->store['cashShift_schema']['shift-1'] = [
			'id' => 'shift-1',
			'reference' => 'SHIFT-1',
			'drawer' => 'kassa-01',
			'operator' => 'clerk',
			'floatAmount' => $floatAmount,
			'floatAt' => '2026-05-21T06:00:00+02:00',
			'status' => 'open',
		];

		$this->objects->store['posTransaction_schema']['txn-1'] = [
			'id' => 'txn-1',
			'status' => 'confirmed',
			'total' => $salesTotal,
			'confirmedAt' => '2026-05-21T12:00:00+02:00',
		];

		return 'shift-1';
	}

	/**
	 * No drops, expected == actual: diff 0, percentage 0, within tolerance.
	 *
	 * float 100 + sales 500 - drops 0 = 600; count 600.
	 *
	 * @return void
	 */
	public function testCalculateDiffNoDropsExact(): void {
		$this->seedShift(100.00, 500.00);
		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 600.00, 'countedAt' => '2026-05-21T22:00:00+02:00'];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(600.00, $diff['expectedAmount']);
		$this->assertSame(600.00, $diff['actualAmount']);
		$this->assertSame(0.0, $diff['diffAmount']);
		$this->assertSame(0.0, $diff['diffPercentage']);
		$this->assertTrue($diff['withinTolerance']);
		$this->assertSame('pending', $diff['status']);
	}//end testCalculateDiffNoDropsExact()

	/**
	 * With drops, an overage: expected 650, count 660 => +10 (1.54%), within tol.
	 *
	 * float 100 + sales 800 - drops 250 = 650.
	 *
	 * @return void
	 */
	public function testCalculateDiffWithDropsOverage(): void {
		$shiftId = $this->seedShift(100.00, 800.00);
		$this->objects->store['posTransaction_schema']['txn-1']['total'] = 800.00;
		$this->objects->store['cashDrop_schema']['drop-1'] = [
			'id' => 'drop-1',
			'shift' => $shiftId,
			'amount' => 250.00,
		];

		$shift = $this->objects->store['cashShift_schema'][$shiftId];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 660.00];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(650.00, $diff['expectedAmount']);
		$this->assertSame(10.00, $diff['diffAmount']);
		$this->assertSame(1.54, $diff['diffPercentage']);
		$this->assertTrue($diff['withinTolerance']);
	}//end testCalculateDiffWithDropsOverage()

	/**
	 * A shortage beyond the tolerance is outside it, and a variance of exactly the tolerance is within it.
	 *
	 * @return void
	 */
	public function testCalculateDiffToleranceBoundsTheVarianceInBothDirections(): void {
		$this->seedShift(100.00, 0.00);
		$this->objects->store['posTransaction_schema']['txn-1']['total'] = 0.00;
		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';

		$short = $this->service->calculateDiff($shift, ['id' => 'count-1', 'amount' => 95.00]);
		$this->assertSame(-5.00, $short['diffPercentage']);
		$this->assertSame(2.0, $short['tolerancePercentage']);
		$this->assertFalse($short['withinTolerance']);

		$exact = $this->service->calculateDiff($shift, ['id' => 'count-2', 'amount' => 102.00]);
		$this->assertSame(2.00, $exact['diffPercentage']);
		$this->assertTrue($exact['withinTolerance']);
	}//end testCalculateDiffToleranceBoundsTheVarianceInBothDirections()

	/**
	 * Shortage within tolerance: expected 100, actual 98.50 => -1.5%, within tol.
	 *
	 * @return void
	 */
	public function testCalculateDiffShortageWithinTolerance(): void {
		$this->seedShift(100.00, 0.00);
		$this->objects->store['posTransaction_schema']['txn-1']['total'] = 0.00;

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 98.50];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(100.00, $diff['expectedAmount']);
		$this->assertSame(-1.50, $diff['diffAmount']);
		$this->assertSame(-1.50, $diff['diffPercentage']);
		$this->assertTrue($diff['withinTolerance']);
	}//end testCalculateDiffShortageWithinTolerance()

	/**
	 * Overage beyond tolerance: expected 500, actual 515 => 3.0%, outside tol.
	 *
	 * @return void
	 */
	public function testCalculateDiffBeyondTolerance(): void {
		$this->seedShift(500.00, 0.00);
		$this->objects->store['posTransaction_schema']['txn-1']['total'] = 0.00;

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 515.00];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(500.00, $diff['expectedAmount']);
		$this->assertSame(15.00, $diff['diffAmount']);
		$this->assertSame(3.0, $diff['diffPercentage']);
		$this->assertFalse($diff['withinTolerance']);
	}//end testCalculateDiffBeyondTolerance()

	/**
	 * Division by zero: expected 0 => diffPercentage null, withinTolerance false.
	 *
	 * @return void
	 */
	public function testCalculateDiffDivisionByZero(): void {
		$this->seedShift(0.00, 0.00);
		$this->objects->store['posTransaction_schema']['txn-1']['total'] = 0.00;

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 12.00];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(0.0, $diff['expectedAmount']);
		$this->assertNull($diff['diffPercentage']);
		$this->assertFalse($diff['withinTolerance']);
	}//end testCalculateDiffDivisionByZero()

	/**
	 * A confirmed transaction OUTSIDE the shift window is excluded from sales.
	 *
	 * @return void
	 */
	public function testSalesOutsideWindowExcluded(): void {
		$this->seedShift(100.00, 500.00);
		// Move the transaction before the shift opened.
		$this->objects->store['posTransaction_schema']['txn-1']['confirmedAt'] = '2026-05-20T12:00:00+02:00';

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 100.00];

		$diff = $this->service->calculateDiff($shift, $count);

		// Sales excluded -> expected is just the float.
		$this->assertSame(100.00, $diff['expectedAmount']);
		$this->assertSame(0.0, $diff['diffAmount']);
	}//end testSalesOutsideWindowExcluded()

	/**
	 * A non-confirmed transaction (e.g. parked) is excluded from sales.
	 *
	 * @return void
	 */
	public function testNonConfirmedSalesExcluded(): void {
		$this->seedShift(100.00, 500.00);
		$this->objects->store['posTransaction_schema']['txn-1']['status'] = 'parked';

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';
		$count = ['id' => 'count-1', 'amount' => 100.00];

		$diff = $this->service->calculateDiff($shift, $count);

		$this->assertSame(100.00, $diff['expectedAmount']);
	}//end testNonConfirmedSalesExcluded()

	/**
	 * openShift fails closed for a non-POS user.
	 *
	 * @return void
	 */
	public function testOpenShiftRejectsNonPosUser(): void {
		// 'stranger' is neither an admin nor a POS-group member.
		$this->expectException(OCSForbiddenException::class);
		$this->service->openShift('kassa-01', 100.00, 'stranger');
	}//end testOpenShiftRejectsNonPosUser()

	/**
	 * openShift rejects a negative float.
	 *
	 * @return void
	 */
	public function testOpenShiftRejectsNegativeFloat(): void {
		$this->asAdmin();

		$this->expectException(OCSBadRequestException::class);
		$this->service->openShift('kassa-01', -1.00, 'boss');
	}//end testOpenShiftRejectsNegativeFloat()

	/**
	 * openShift sets server-authoritative fields and status open.
	 *
	 * @return void
	 */
	public function testOpenShiftSetsServerFields(): void {
		$this->asAdmin();

		$shift = $this->service->openShift('kassa-01', 100.00, 'boss');

		$this->assertSame('open', $shift['status']);
		$this->assertSame('boss', $shift['operator']);
		$this->assertSame(100.00, $shift['floatAmount']);
		$this->assertNotEmpty($shift['floatAt']);
	}//end testOpenShiftSetsServerFields()

	/**
	 * recordDrop rejects a non-positive amount.
	 *
	 * @return void
	 */
	public function testRecordDropRejectsNonPositive(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);

		$this->expectException(OCSBadRequestException::class);
		$this->service->recordDrop('shift-1', 0.0, 'bank-run', 'boss');
	}//end testRecordDropRejectsNonPositive()

	/**
	 * recordCount closes the shift and persists a pending diff.
	 *
	 * @return void
	 */
	public function testRecordCountClosesShiftAndCreatesDiff(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);

		$this->assertSame('open', $this->objects->store['cashShift_schema']['shift-1']['status']);

		$result = $this->service->recordCount('shift-1', 600.00, 'boss');

		$this->assertSame('closed', $result['shift']['status']);
		$this->assertSame(600.00, $result['count']['amount']);
		$this->assertSame('boss', $result['count']['countedBy']);
		$this->assertNotEmpty($result['count']['countedAt']);
		$this->assertSame('shift-1', $result['count']['shift']);
		$this->assertSame(0.0, $result['diff']['diffAmount']);
		$this->assertSame('pending', $result['diff']['status']);
	}//end testRecordCountClosesShiftAndCreatesDiff()

	/**
	 * recordCount on a non-open shift is rejected.
	 *
	 * @return void
	 */
	public function testRecordCountRejectsClosedShift(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);
		$this->objects->store['cashShift_schema']['shift-1']['status'] = 'closed';

		$this->expectException(OCSBadRequestException::class);
		$this->service->recordCount('shift-1', 100.00, 'boss');
	}//end testRecordCountRejectsClosedShift()

	/**
	 * approveDiff reconciles the shift and emits the confirmed CloudEvent.
	 *
	 * @return void
	 */
	public function testApproveDiffReconcilesAndEmitsEvent(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);

		$result = $this->service->recordCount('shift-1', 615.00, 'boss');
		$diffId = $result['diff']['id'];

		$approved = $this->service->approveDiff($diffId, 'boss');

		$this->assertSame('approved', $approved['status']);
		$this->assertSame('boss', $approved['approvedBy']);
		$this->assertNotEmpty($approved['approvedAt']);

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$this->assertSame('reconciled', $shift['status']);
		$this->assertSame('approved', $shift['reconciliationStatus']);

		$events = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === CashShiftService::EVENT_CASH_DIFF_CONFIRMED
		));
		$this->assertCount(1, $events);
		$data = $events[0]['payload']['data'];
		$this->assertSame('shift-1', $data['shift_id']);
		$this->assertSame('kassa-01', $data['drawer']);
		$this->assertSame(15.00, $data['diff_amount']);
		$this->assertSame('boss', $data['approved_by']);
	}//end testApproveDiffReconcilesAndEmitsEvent()

	/**
	 * A count within the tolerance is flagged as such but still waits for an
	 * explicit approval; approving it reconciles the shift.
	 *
	 * @return void
	 */
	public function testAVarianceWithinToleranceWaitsForAnExplicitApproval(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 200.00);

		$result = $this->service->recordCount('shift-1', 298.50, 'boss');
		$diff   = $result['diff'];

		$this->assertTrue(condition: $diff['withinTolerance']);
		$this->assertSame(expected: -1.50, actual: $diff['diffAmount']);
		$this->assertSame(expected: 'pending', actual: $diff['status']);

		$approved = $this->service->approveDiff($diff['id'], 'boss');

		$this->assertSame(expected: 'approved', actual: $approved['status']);
		$this->assertSame(expected: 'reconciled', actual: $this->objects->store['cashShift_schema']['shift-1']['status']);
	}//end testAVarianceWithinToleranceWaitsForAnExplicitApproval()

	/**
	 * The event names the approver and moment it was given, not ones the diff already carries.
	 *
	 * @return void
	 */
	public function testTheDiffEventNamesTheGivenApproverOverAStaleOne(): void {
		$this->service->emitDiffConfirmedEvent(
			['id' => 'shift-1'],
			['diffAmount' => 1, 'approvedBy' => 'earlier', 'approvedAt' => '2026-01-01T00:00:00+00:00'],
			'boss',
			'2026-05-21T22:00:00+02:00'
		);

		$events = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === CashShiftService::EVENT_CASH_DIFF_CONFIRMED
		));
		$this->assertCount(1, $events);
		$this->assertSame('boss', $events[0]['payload']['data']['approved_by']);
		$this->assertSame('2026-05-21T22:00:00+02:00', $events[0]['payload']['data']['approved_at']);
	}//end testTheDiffEventNamesTheGivenApproverOverAStaleOne()

	/**
	 * approveDiff fails closed for a non-manager.
	 *
	 * @return void
	 */
	public function testApproveDiffManagerGateFailsClosed(): void {
		// POS user but not admin/manager: open + count succeed, approve denied.
		// 'clerk' is in the POS group (so recordCount passes) but not a manager
		// (no manager group configured), so approveDiff must fail closed.
		$this->posGroupMembers[] = 'clerk';
		$this->seedShift(100.00, 500.00);
		$result = $this->service->recordCount('shift-1', 615.00, 'clerk');

		$this->expectException(OCSForbiddenException::class);
		$this->service->approveDiff($result['diff']['id'], 'clerk');
	}//end testApproveDiffManagerGateFailsClosed()

	/**
	 * rejectDiff reopens the shift, requires a reason, and creates a recount task.
	 *
	 * @return void
	 */
	public function testRejectDiffReopensShiftAndCreatesTask(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);
		$result = $this->service->recordCount('shift-1', 700.00, 'boss');

		$rejected = $this->service->rejectDiff($result['diff']['id'], 'Hertelling vereist', 'boss');

		$this->assertSame('rejected', $rejected['status']);
		$this->assertSame('Hertelling vereist', $rejected['rejectionReason']);

		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$this->assertSame('open', $shift['status']);

		// A recount task was created for the operator.
		$tasks = $this->objects->store['task_schema'] ?? [];
		$this->assertCount(1, $tasks);
		$task = array_values($tasks)[0];
		$this->assertSame('clerk', $task['assigneeUserId']);
		// Dutch PROSE in a user-facing description, not an enum value — the value
		// pass rewrote this expectation and should not have. Translating the
		// message itself is l10n work, not a value migration.
		$this->assertStringContainsString('afgewezen', $task['description']);
	}//end testRejectDiffReopensShiftAndCreatesTask()

	/**
	 * rejectDiff requires a non-empty reason.
	 *
	 * @return void
	 */
	public function testRejectDiffRequiresReason(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);
		$result = $this->service->recordCount('shift-1', 700.00, 'boss');

		$this->expectException(OCSBadRequestException::class);
		$this->service->rejectDiff($result['diff']['id'], '   ', 'boss');
	}//end testRejectDiffRequiresReason()

	/**
	 * A second count reuses the pending diff rather than duplicating it.
	 *
	 * @return void
	 */
	public function testRecordCountUpdatesPendingDiffInPlace(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);

		$this->service->recordCount('shift-1', 600.00, 'boss');
		// Reopen and recount (simulates a rejected-then-recount flow).
		$this->objects->store['cashShift_schema']['shift-1']['status'] = 'open';
		$this->service->recordCount('shift-1', 590.00, 'boss');

		$diffs = $this->objects->store['cashDiff_schema'] ?? [];
		$this->assertCount(1, $diffs, 'pending diff should be updated in place, not duplicated');
		$diff = array_values($diffs)[0];
		$this->assertSame(590.00, $diff['actualAmount']);
	}//end testRecordCountUpdatesPendingDiffInPlace()

	/**
	 * pendingDiffId names the shift's pending difference, so a header button
	 * can approve it without knowing the diff.
	 *
	 * @return void
	 */
	public function testPendingDiffIdNamesTheShiftsPendingDiff(): void {
		$this->asAdmin();
		$this->seedShift(floatAmount: 100.00, salesTotal: 500.00);
		$result = $this->service->recordCount('shift-1', 615.00, 'boss');

		$this->assertSame(expected: $result['diff']['id'], actual: $this->service->pendingDiffId('shift-1'));
	}//end testPendingDiffIdNamesTheShiftsPendingDiff()

	/**
	 * pendingDiffId refuses a shift without a pending difference.
	 *
	 * @return void
	 */
	public function testPendingDiffIdWithoutPendingDiffIsNotFound(): void {
		$this->asAdmin();
		$this->seedShift(floatAmount: 100.00, salesTotal: 0.00);

		$this->expectException(exception: OCSNotFoundException::class);
		$this->service->pendingDiffId('shift-1');
	}//end testPendingDiffIdWithoutPendingDiffIsNotFound()

	/**
	 * summarise reads each shift's drops, its newest cash difference and an
	 * outcome word the shifts list draws as a pill.
	 *
	 * @return void
	 */
	public function testSummariseCountsDropsAndReadsTheDifference(): void {
		$this->asAdmin();
		$this->seedShift(floatAmount: 100.00, salesTotal: 300.00);
		$this->objects->store['cashShift_schema']['shift-1']['status'] = 'closed';
		$this->objects->store['cashDrop_schema']['drop-1'] = ['id' => 'drop-1', 'shift' => 'shift-1', 'amount' => 200.0];
		$this->objects->store['cashDrop_schema']['drop-2'] = ['id' => 'drop-2', 'shift' => 'shift-1', 'amount' => 50.0];
		$this->objects->store['cashDiff_schema']['diff-1'] = [
			'id'                  => 'diff-1',
			'shift'               => 'shift-1',
			'diffAmount'          => -12.4,
			'tolerancePercentage' => 2,
			'withinTolerance'     => false,
			'status'              => 'pending',
		];
		$this->objects->store['cashShift_schema']['shift-2'] = ['id' => 'shift-2', 'status' => 'open', 'floatAmount' => 150.0];

		$summary = (new CashShiftSummaryService(shifts: $this->service))->summarise(shiftIds: ['shift-1', 'shift-2']);

		$this->assertSame(expected: 2, actual: $summary['shift-1']['dropCount']);
		$this->assertSame(expected: 250.0, actual: $summary['shift-1']['dropTotal']);
		$this->assertSame(expected: -12.4, actual: $summary['shift-1']['difference']);
		$this->assertSame(expected: 2.0, actual: $summary['shift-1']['tolerancePercentage']);
		$this->assertSame(expected: 'outside the margin', actual: $summary['shift-1']['outcome']);
		$this->assertSame(expected: 'open', actual: $summary['shift-2']['outcome']);
		$this->assertSame(expected: 0, actual: $summary['shift-2']['dropCount']);
		$this->assertNull(actual: $summary['shift-2']['difference']);
	}//end testSummariseCountsDropsAndReadsTheDifference()

	/**
	 * The outcome word follows the difference: an approved exact count reads
	 * approved, an approved small difference within the margin, a rejected
	 * one rejected, a counted shift without a difference counted.
	 *
	 * @return void
	 */
	public function testSummariseOutcomeWords(): void {
		$this->asAdmin();
		$diffs = [
			'a' => ['diffAmount' => 0.0, 'withinTolerance' => true, 'status' => 'approved'],
			'b' => ['diffAmount' => 0.8, 'withinTolerance' => true, 'status' => 'approved'],
			'c' => ['diffAmount' => -30.0, 'withinTolerance' => false, 'status' => 'rejected'],
		];
		foreach ($diffs as $key => $diff) {
			$this->objects->store['cashShift_schema'][$key] = ['id' => $key, 'status' => 'reconciled'];
			$this->objects->store['cashDiff_schema']['diff-'.$key] = array_merge(['id' => 'diff-'.$key, 'shift' => $key], $diff);
		}

		$this->objects->store['cashShift_schema']['d'] = ['id' => 'd', 'status' => 'closed'];

		$summary = (new CashShiftSummaryService(shifts: $this->service))->summarise(shiftIds: ['a', 'b', 'c', 'd']);

		$this->assertSame(expected: 'approved', actual: $summary['a']['outcome']);
		$this->assertSame(expected: 'within the margin', actual: $summary['b']['outcome']);
		$this->assertSame(expected: 'rejected', actual: $summary['c']['outcome']);
		$this->assertSame(expected: 'counted', actual: $summary['d']['outcome']);
	}//end testSummariseOutcomeWords()

	/**
	 * The page summary adds the sales booked in the shift and the Z report of
	 * its till on its day.
	 *
	 * @return void
	 */
	public function testShiftSummaryNamesItsSalesAndZReport(): void {
		$this->asAdmin();
		$this->seedShift(floatAmount: 100.00, salesTotal: 0.00);
		$this->objects->store['cashShift_schema']['shift-1']['drawer'] = 'Balie 3, stadskantoor';
		$this->objects->store['posTransaction_schema']['txn-1']['shift'] = 'shift-1';
		$this->objects->store['posZReport_schema']['z-1'] = ['id' => 'z-1', 'reference' => 'Z-1', 'terminalId' => 'Balie 3', 'reportDate' => '2026-05-21'];
		$this->objects->store['posZReport_schema']['z-2'] = ['id' => 'z-2', 'reference' => 'Z-2', 'terminalId' => 'Balie 2', 'reportDate' => '2026-05-21'];
		$this->objects->store['posZReport_schema']['z-3'] = ['id' => 'z-3', 'reference' => 'Z-3', 'terminalId' => 'Balie 3', 'reportDate' => '2026-05-20'];

		$summary = (new CashShiftSummaryService(shifts: $this->service))->shiftSummary(shiftId: 'shift-1');

		$this->assertSame(expected: [['id' => 'sales', 'count' => 1]], actual: $summary['sales']);
		$this->assertSame(expected: ['z-1'], actual: array_column($summary['zReports'], 'id'));
		$this->assertSame(expected: 100.0, actual: $summary['floatAmount']);
	}//end testShiftSummaryNamesItsSalesAndZReport()

	/**
	 * Build the service over other fakes, keeping the access policy of setUp().
	 *
	 * @param ObjectService           $objects  The object store.
	 * @param WebhookService|null     $webhooks The webhook service; the capturing fake when null.
	 * @param AggregationRunner|null  $runner   The runner; the live fake when null.
	 * @param LoggerInterface|null    $logger   The logger; a mock when null.
	 * @param IAppConfig|null         $config   The app config; setUp()'s when null.
	 *
	 * @return CashShiftService
	 */
	private function serviceWith(
		ObjectService $objects,
		?WebhookService $webhooks=null,
		?AggregationRunner $runner=null,
		?LoggerInterface $logger=null,
		?IAppConfig $config=null,
	): CashShiftService {
		$config = $config ?? $this->appConfig;

		return new CashShiftService(
			appConfig: $config,
			policy: new PosAccessPolicy(appConfig: $config, groupManager: $this->groupManager),
			logger: $logger ?? $this->createMock(LoggerInterface::class),
			webhookService: $webhooks ?? $this->webhooks,
			objectService: $objects,
			aggregationRunner: $runner ?? new CashLiveAggregationRunner(objects: $this->objects),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end serviceWith()

	/**
	 * recordDrop stores a drop with server-set fields on an open shift.
	 *
	 * @return void
	 */
	public function testRecordDropStoresTheDrop(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);

		$drop = $this->service->recordDrop('shift-1', 50.004, '  bank-run  ', 'boss');

		$this->assertSame('shift-1', $drop['shift']);
		$this->assertSame(50.0, $drop['amount']);
		$this->assertSame('bank-run', $drop['reason']);
		$this->assertSame('boss', $drop['droppedBy']);
		$this->assertNotEmpty($drop['droppedAt']);
		$this->assertCount(1, $this->objects->store['cashDrop_schema']);
	}//end testRecordDropStoresTheDrop()

	/**
	 * recordDrop on a shift that is not open is refused.
	 *
	 * @return void
	 */
	public function testRecordDropRejectsAClosedShift(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);
		$this->objects->store['cashShift_schema']['shift-1']['status'] = 'closed';

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('open shift');
		$this->service->recordDrop('shift-1', 10.0, 'x', 'boss');
	}//end testRecordDropRejectsAClosedShift()

	/**
	 * recordCount refuses a negative count and leaves the shift open.
	 *
	 * @return void
	 */
	public function testRecordCountRejectsANegativeAmount(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);

		try {
			$this->service->recordCount('shift-1', -0.01, 'boss');
			$this->fail('Expected a bad request');
		} catch (OCSBadRequestException $e) {
			$this->assertStringContainsString('negatief', $e->getMessage());
		}

		$this->assertSame('open', $this->objects->store['cashShift_schema']['shift-1']['status']);
	}//end testRecordCountRejectsANegativeAmount()

	/**
	 * An approved diff cannot be approved or rejected again.
	 *
	 * @return void
	 */
	public function testADecidedDiffCannotBeDecidedAgain(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);
		$diffId = $this->service->recordCount('shift-1', 615.00, 'boss')['diff']['id'];
		$this->service->approveDiff($diffId, 'boss');

		try {
			$this->service->approveDiff($diffId, 'boss');
			$this->fail('Expected a bad request on approve');
		} catch (OCSBadRequestException $e) {
			$this->assertStringContainsString('goedgekeurd', $e->getMessage());
		}

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('afgewezen');
		$this->service->rejectDiff($diffId, 'reden', 'boss');
	}//end testADecidedDiffCannotBeDecidedAgain()

	/**
	 * Scenario "Confirmed-sales total is summed server-side over a date
	 * window": the in-window sales total is one OpenRegister SUM(total) over
	 * status IN (confirmed, settled) and a confirmedAt window from the shift's
	 * opening to its close, and no transaction row is fetched into PHP.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md
	 */
	public function testTheSalesTotalIsOneServerSideSumOverTheShiftWindow(): void {
		$this->seedShift(100.00, 500.00);
		$objects = new class extends CashFakeObjectService {
			/** @var array<int, string> */
			public array $listedSchemas = [];

			/**
			 * Record which schema was listed, then list it.
			 *
			 * @param array<string, mixed> $config        The query config.
			 * @param bool                 $_rbac         Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->listedSchemas[] = (string)($config['filters']['schema'] ?? '');
				return parent::findAll(config: $config, _rbac: $_rbac, _multitenancy: $_multitenancy);
			}
		};
		$objects->store = $this->objects->store;
		$runner = new class(objects: $objects) extends CashLiveAggregationRunner {
			/** @var array<int, AggregationQuery> */
			public array $queries = [];

			/**
			 * Record the query, then aggregate.
			 *
			 * @param string           $registerRef The register ref.
			 * @param string           $schemaRef   The schema ref.
			 * @param AggregationQuery $query       The query.
			 * @param bool             $bypassRbac  Unused.
			 *
			 * @return array<string, mixed>
			 */
			public function runAdhocByRef(string $registerRef, string $schemaRef, AggregationQuery $query, bool $bypassRbac=false): array {
				$this->queries[] = $query;
				return parent::runAdhocByRef(registerRef: $registerRef, schemaRef: $schemaRef, query: $query, bypassRbac: $bypassRbac);
			}
		};
		$shift = $objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';

		$diff = $this->serviceWith(objects: $objects, runner: $runner)
			->calculateDiff($shift, ['id' => 'count-1', 'amount' => 600.00]);

		$this->assertSame(600.00, $diff['expectedAmount']);
		$this->assertCount(1, $runner->queries);
		$this->assertSame('sum', $runner->queries[0]->metric);
		$this->assertSame('total', $runner->queries[0]->field);
		$this->assertSame(
			[
				'status' => ['in' => ['confirmed', 'settled']],
				'confirmedAt' => ['gte' => '2026-05-21T06:00:00+02:00', 'lte' => '2026-05-21T22:00:00+02:00'],
			],
			$runner->queries[0]->filter
		);
		$this->assertNotContains('posTransaction_schema', $objects->listedSchemas);
	}//end testTheSalesTotalIsOneServerSideSumOverTheShiftWindow()

	/**
	 * A failing sales aggregation counts as 0 sales and is logged.
	 *
	 * @return void
	 */
	public function testAFailingSalesSumCountsAsZero(): void {
		$runner = new class extends AggregationRunner {
			/**
			 * No collaborators.
			 */
			public function __construct() {
			}

			/**
			 * Always fails.
			 *
			 * @param string           $registerRef Unused.
			 * @param string           $schemaRef   Unused.
			 * @param AggregationQuery $query       Unused.
			 * @param bool             $bypassRbac  Unused.
			 *
			 * @return array<string, mixed>
			 */
			public function runAdhocByRef(string $registerRef, string $schemaRef, AggregationQuery $query, bool $bypassRbac=false): array {
				throw new \RuntimeException('OR down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('sales total assumed 0'));
		$this->seedShift(100.00, 500.00);
		$shift = $this->objects->store['cashShift_schema']['shift-1'];
		$shift['closedAt'] = '2026-05-21T22:00:00+02:00';

		$diff = $this->serviceWith(objects: $this->objects, runner: $runner, logger: $logger)
			->calculateDiff($shift, ['id' => 'count-1', 'amount' => 100.00]);

		$this->assertSame(100.00, $diff['expectedAmount']);
		$this->assertSame(0.0, $diff['diffAmount']);
	}//end testAFailingSalesSumCountsAsZero()

	/**
	 * A failing recount task is logged and the rejection still goes through.
	 *
	 * @return void
	 */
	public function testAFailingRecountTaskDoesNotAbortTheRejection(): void {
		$objects = new class extends CashFakeObjectService {
			/**
			 * Refuses to save a task.
			 *
			 * @param array<string, mixed>|ObjectEntity                $object  The payload.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions     $options The options.
			 * @param bool                                             $_rbac   Unused.
			 * @param bool                                             $_multitenancy Unused.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array|ObjectEntity $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				if ((string)$options->target->schema === 'task_schema') {
					throw new \RuntimeException('task store down');
				}

				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}
		};
		$this->objects = $objects;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('recount task'));
		$service = $this->serviceWith(objects: $objects, logger: $logger);
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);
		$diffId = $service->recordCount('shift-1', 700.00, 'boss')['diff']['id'];

		$rejected = $service->rejectDiff($diffId, 'Hertelling', 'boss');

		$this->assertSame('rejected', $rejected['status']);
		$this->assertSame('open', $objects->store['cashShift_schema']['shift-1']['status']);
		$this->assertArrayNotHasKey('task_schema', $objects->store);
	}//end testAFailingRecountTaskDoesNotAbortTheRejection()

	/**
	 * A failing CloudEvent dispatch gives an empty event id and is logged.
	 *
	 * @return void
	 */
	public function testAFailingEventDispatchGivesNoId(): void {
		$webhooks = new class extends CashFakeWebhookService {
			/**
			 * Always fails.
			 *
			 * @param string|Event|null                $eventName         Unused.
			 * @param array<string, mixed>|string|null $payload           Unused.
			 * @param array<string, mixed>|null        $positionalPayload Unused.
			 * @param Event|null                       $_event            Unused.
			 *
			 * @return void
			 */
			public function dispatchEvent(
				string|Event|null $eventName = null,
				array|string|null $payload = null,
				?array $positionalPayload = null,
				?Event $_event = null,
			): void {
				throw new \RuntimeException('no consumer');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('CloudEvent not dispatched'));

		$id = $this->serviceWith(objects: $this->objects, webhooks: $webhooks, logger: $logger)
			->emitDiffConfirmedEvent(['id' => 's'], ['diffAmount' => 1], 'boss', '2026-05-21T22:00:00+02:00');

		$this->assertSame('', $id);
	}//end testAFailingEventDispatchGivesNoId()

	/**
	 * fetchByShift and fetchWhere give no rows when the store cannot be read.
	 *
	 * @return void
	 */
	public function testUnreadableStoreGivesNoRows(): void {
		$objects = new class extends CashFakeObjectService {
			/**
			 * Always fails.
			 *
			 * @param array<string, mixed> $config        Unused.
			 * @param bool                 $_rbac         Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('OR down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning');
		$service = $this->serviceWith(objects: $objects, logger: $logger);

		$this->assertSame([], $service->fetchByShift('cashDrop_schema', 'shift-1'));
		$this->assertSame([], $service->fetchWhere('cashDrop_schema', ['status' => 'x']));
	}//end testUnreadableStoreGivesNoRows()

	/**
	 * fetchByShift keeps only the shift's rows when the store ignores the shift filter.
	 *
	 * @return void
	 */
	public function testFetchByShiftDropsRowsOfOtherShifts(): void {
		$objects = new class extends CashFakeObjectService {
			/**
			 * Answers rows of two shifts, whatever the filter.
			 *
			 * @param array<string, mixed> $config        Unused.
			 * @param bool                 $_rbac         Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return [
					['id' => 'd1', 'shift' => 'shift-1'],
					['id' => 'd2', 'shift' => 'shift-2'],
					['id' => 'd3', 'shift' => 'shift-1'],
				];
			}
		};
		$service = $this->serviceWith(objects: $objects);

		$rows = $service->fetchByShift('cashDrop_schema', 'shift-1');

		$this->assertSame(expected: ['d1', 'd3'], actual: array_column($rows, 'id'));
	}//end testFetchByShiftDropsRowsOfOtherShifts()

	/**
	 * Without a configured register the cash store is not found.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterIsNotFound(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'register' ? '' : $key
		);

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('niet geconfigureerd');
		$this->serviceWith(objects: $this->objects, config: $config)->fetchWhere('cashDrop_schema', []);
	}//end testAnUnconfiguredRegisterIsNotFound()
	/**
	 * Scenario "Variance calculation with drops": float 100 + sales 800 - drop
	 * 250 = 650; a count of 650 gives diff 0.00 and a pending diff.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md
	 */
	public function testVarianceWithADropIsExactAndPending(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 800.00);
		$this->service->recordDrop('shift-1', 250.00, 'manager-deposit', 'boss');

		$result = $this->service->recordCount('shift-1', 650.00, 'boss');

		$this->assertSame(650.00, $result['diff']['expectedAmount']);
		$this->assertSame(650.00, $result['diff']['actualAmount']);
		$this->assertSame(0.0, $result['diff']['diffAmount']);
		$this->assertSame('pending', $result['diff']['status']);
	}//end testVarianceWithADropIsExactAndPending()

	/**
	 * Scenarios "Record a mid-shift drop" and "Multiple drops in a shift":
	 * every drop is stored against the shift and the diff sums all of them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md
	 */
	public function testEveryDropIsLinkedToTheShiftAndSummedInTheDiff(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);

		$this->service->recordDrop('shift-1', 250.00, 'manager-deposit', 'boss');
		$this->service->recordDrop('shift-1', 150.00, 'bank-run', 'boss');

		$drops = array_values($this->objects->store['cashDrop_schema']);
		$this->assertCount(2, $drops);
		$this->assertSame(['shift-1', 'shift-1'], array_column($drops, 'shift'));
		$this->assertSame([250.0, 150.0], array_column($drops, 'amount'));

		// 100 + 500 - (250 + 150) = 200.
		$result = $this->service->recordCount('shift-1', 200.00, 'boss');
		$this->assertSame(200.00, $result['diff']['expectedAmount']);
		$this->assertSame(0.0, $result['diff']['diffAmount']);
	}//end testEveryDropIsLinkedToTheShiftAndSummedInTheDiff()

	/**
	 * Scenario "Drop amount validation": a drop larger than float + sales is
	 * still allowed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md
	 */
	public function testADropAboveFloatPlusSalesIsAllowed(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 0.00);

		$drop = $this->service->recordDrop('shift-1', 500.00, 'cash-transfer', 'boss');

		$this->assertSame(500.0, $drop['amount']);
		$this->assertSame('shift-1', $drop['shift']);
		$this->assertCount(1, $this->objects->store['cashDrop_schema']);
	}//end testADropAboveFloatPlusSalesIsAllowed()

	/**
	 * Scenario "CloudEvent published on approval": the approved variance is
	 * dispatched with type, source, subject and every data field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-cash-management/spec.md
	 */
	public function testTheConfirmedEventCarriesEveryField(): void {
		$this->asAdmin();
		$this->seedShift(100.00, 500.00);
		$result = $this->service->recordCount('shift-1', 603.25, 'boss');

		$approved = $this->service->approveDiff($result['diff']['id'], 'boss');

		$events = array_values(array_filter($this->webhooks->events,
			fn (array $e): bool => $e['eventName'] === CashShiftService::EVENT_CASH_DIFF_CONFIRMED
		));
		$this->assertCount(1, $events);
		$payload = $events[0]['payload'];
		$this->assertSame('pipelinq.CashDiff.confirmed', $payload['type']);
		$this->assertSame('pipelinq/cashShift', $payload['source']);
		$this->assertSame('SHIFT-1', $payload['subject']);
		$this->assertSame(
			[
				'shift_id' => 'shift-1',
				'drawer' => 'kassa-01',
				'diff_amount' => 3.25,
				'diff_percentage' => 0.54,
				'expected_amount' => 600.0,
				'actual_amount' => 603.25,
				'approved_by' => 'boss',
				'approved_at' => $approved['approvedAt'],
			],
			$payload['data']
		);
	}//end testTheConfirmedEventCarriesEveryField()
}//end class
