<?php

/**
 * Unit tests for PosBookkeepingService.
 *
 * Exercises the operational Z-report aggregation and the registry-mediated
 * journal raise (shillinq.JournalEntry.raise) against in-memory fakes of
 * OpenRegister's ObjectService + WebhookService. The real PosAccessPolicy is
 * used so the manager-gate is exercised against a mocked group manager. The
 * GL chart + the journal entry itself live in shillinq — this service only
 * sends business facts and projects the outcome onto the Z-report.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Service\IntegrationDetector;
use OCA\Pipelinq\Service\PosBookkeepingService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * In-memory fake of the OR ObjectService.
 *
 * Extends the ObjectService stub so it satisfies the `ObjectServiceInterface`
 * type-hint PosBookkeepingService now declares (ADR-084). Every overridden
 * signature must match the parent EXACTLY — PHP checks compatibility at
 * class-load time, so drift is a fatal before test 1, not a test failure.
 */
class BookkeepingFakeObjectService extends ObjectService {
	/**
	 * When true, findAll() throws as an unavailable OpenRegister would.
	 *
	 * @var bool
	 */
	public bool $failFindAll = false;


	/**
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * @var integer
	 */
	private int $seq = 0;

	/**
	 * Find a single object by UUID within a schema table.
	 *
	 * @param int|string $id The object UUID.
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

		return $this->entity(uuid: (string)$id, row: $row);
	}//end find()

	/**
	 * Read every row for the schema named in the reserved `schema` filter.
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
		if ($this->failFindAll === true) {
			throw new \RuntimeException('OpenRegister unavailable');
		}

		$filters = ($config['filters'] ?? []);
		$schema = (string)($filters['schema'] ?? '');
		return array_values($this->store[$schema] ?? []);
	}//end findAll()

	/**
	 * Upsert an object into a schema table.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param string|null $uuid Update target, or null/'' to create.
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

		return $this->entity(uuid: $key, row: $object);
	}//end saveObject()

	/**
	 * Wrap a stored row in the entity the contract now returns.
	 *
	 * @param string $uuid The object UUID.
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $uuid, array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($row);
		return $entity;
	}//end entity()
}//end class

/**
 * Fake WebhookService capturing dispatched CloudEvents (optionally failing).
 */
class BookkeepingFakeWebhookService extends WebhookService {

	/**
	 * @var array<int, array{eventName: string, payload: array<string, mixed>}>
	 */
	public array $events = [];

	/**
	 * @var boolean
	 */
	public bool $fail = false;

	/**
	 * Deliberately does NOT call parent::__construct().
	 *
	 * In CI the real openregister is checked out, so this subclass binds to the
	 * REAL `WebhookService`, whose constructor requires six collaborators — not
	 * to pipelinq's constructor-less stub. Without this,
	 * `new BookkeepingFakeWebhookService()` raises
	 * `ArgumentCountError: Too few arguments ... 0 passed`, which a bare local
	 * run (stub only) can never surface.
	 *
	 * `dispatchEvent()` is fully overridden, so no parent state is ever read.
	 */
	public function __construct() {
	}//end __construct()

	/**
	 * Capture a dispatched CloudEvent.
	 *
	 * @param string|Event|null $eventName The event name (an Event here is the published positional form).
	 * @param array<string, mixed>|string|null $payload The payload (the event name in the positional form).
	 * @param array<string, mixed>|null $positionalPayload The payload in the positional form.
	 * @param Event|null $_event The originating event; not read.
	 *
	 * @return void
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

		if ($this->fail === true) {
			throw new \RuntimeException('webhook delivery failed');
		}

		$this->events[] = ['eventName' => $eventName, 'payload' => $payload];
	}//end dispatchEvent()
}//end class

/**
 * Tests for PosBookkeepingService.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class PosBookkeepingServiceTest extends TestCase {

	private PosBookkeepingService $service;

	private BookkeepingFakeObjectService $objects;

	private BookkeepingFakeWebhookService $webhooks;

	private IGroupManager $groupManager;

	private IAppConfig $appConfig;

	/**
	 * @var array<int, string>
	 */
	private array $admins = [];

	/**
	 * @var array<int, array{to: string, subject: string, body: string}>
	 */
	private array $emailsSent = [];

	/**
	 * When true, the mailer fails to send.
	 *
	 * @var bool
	 */
	private bool $mailFails = false;

	/**
	 * Whether the detector reports Shillinq as installed.
	 *
	 * @var bool
	 */
	private bool $shillinqInstalled = true;

	/**
	 * @var array<string, string>
	 */
	private array $appConfigStore = [
		'register' => 'reg',
		'pos_eod.alert_email' => 'accounting@example.org',
		'pos_eod.max_retry_attempts' => '5',
	];

	protected function setUp(): void {
		$this->objects = new BookkeepingFakeObjectService();
		$this->webhooks = new BookkeepingFakeWebhookService();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') {
				if (isset($this->appConfigStore[$key])) {
					return $this->appConfigStore[$key];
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
		$this->groupManager->method('isInGroup')->willReturn(false);

		$policy = new PosAccessPolicy(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
		);

		$mailer = $this->createMock(IMailer::class);
		$message = $this->createMock(IMessage::class);
		$captured = ['to' => '', 'subject' => '', 'body' => ''];
		$message->method('setTo')->willReturnCallback(
			function (array $to) use (&$captured, $message) {
				$captured['to'] = $to[0] ?? '';
				return $message;
			}
		);
		$message->method('setSubject')->willReturnCallback(
			function (string $subject) use (&$captured, $message) {
				$captured['subject'] = $subject;
				return $message;
			}
		);
		$message->method('setPlainBody')->willReturnCallback(
			function (string $body) use (&$captured, $message) {
				$captured['body'] = $body;
				return $message;
			}
		);
		$mailer->method('createMessage')->willReturn($message);
		$mailer->method('send')->willReturnCallback(
			function () use (&$captured): array {
				if ($this->mailFails === true) {
					throw new \RuntimeException('SMTP down');
				}

				$this->emailsSent[] = $captured;
				return [];
			}
		);

		$this->service = new PosBookkeepingService(
			appConfig: $this->appConfig,
			mailer: $mailer,
			policy: $policy,
			logger: $this->createMock(LoggerInterface::class),
			webhookService: $this->webhooks,
			objectService: $this->objects,
			integrations: $this->detector(),
		);
	}//end setUp()

	/**
	 * A detector that reports Shillinq as installed while $shillinqInstalled is true.
	 *
	 * @return IntegrationDetector The detector.
	 */
	private function detector(): IntegrationDetector {
		$detector = $this->createMock(originalClassName: IntegrationDetector::class);
		$detector->method('shillinq')->willReturnCallback(
			fn (): array => ['installed' => $this->shillinqInstalled, 'url' => '']
		);
		return $detector;
	}//end detector()

	/**
	 * Make a UID a Nextcloud admin (so the manager predicate passes).
	 */
	private function asAdmin(string $uid = 'boss'): void {
		$this->admins[] = $uid;
	}//end asAdmin()

	/**
	 * Seed two confirmed transactions on the same date.
	 */
	private function seedTransactions(): void {
		$this->objects->store['posTransaction_schema']['txn-1'] = [
			'id' => 'txn-1',
			'status' => 'confirmed',
			'terminalId' => 'kassa-01',
			'subtotal' => 100.00,
			'discountTotal' => 0.0,
			'totalTax' => 9.00,
			'total' => 109.00,
			'taxBreakdown' => [['rate' => 9, 'base' => 100.00, 'tax' => 9.00]],
			'paymentMethod' => 'cash',
			'settledAt' => '2026-05-20T12:00:00+00:00',
		];
		$this->objects->store['posTransaction_schema']['txn-2'] = [
			'id' => 'txn-2',
			'status' => 'settled',
			'terminalId' => 'kassa-01',
			'subtotal' => 200.00,
			'discountTotal' => 0.0,
			'totalTax' => 42.00,
			'total' => 242.00,
			'taxBreakdown' => [['rate' => 21, 'base' => 200.00, 'tax' => 42.00]],
			'paymentMethod' => 'card',
			'settledAt' => '2026-05-20T15:00:00+00:00',
		];
	}//end seedTransactions()

	/**
	 * Seed a ready Z-report (pending bookkeeping) for the journal raise.
	 *
	 * @return string The Z-report id.
	 */
	private function seedZReport(): string {
		$this->objects->store['posZReport_schema']['zr-1'] = [
			'id' => 'zr-1',
			'reference' => 'Z-2026-05-20-KAS01',
			'reportDate' => '2026-05-20',
			'terminalId' => 'kassa-01',
			'transactionCount' => 2,
			'subtotal' => 300.00,
			'totalTax' => 51.00,
			'total' => 351.00,
			'taxBreakdown' => [
				['rate' => 9,  'base' => 100.00, 'tax' => 9.00],
				['rate' => 21, 'base' => 200.00, 'tax' => 42.00],
			],
			'status' => 'ready',
			'bookkeepingStatus' => 'pending',
		];
		return 'zr-1';
	}//end seedZReport()

	/**
	 * generateZReport aggregates the day's confirmed/settled transactions and
	 * opens the bookkeeping projection as pending.
	 *
	 * @return void
	 */
	public function testGenerateZReportAggregatesConfirmedAndSettled(): void {
		$this->seedTransactions();

		$report = $this->service->generateZReport(reportDate: '2026-05-20', terminalId: 'kassa-01');

		$this->assertSame(2, $report['transactionCount']);
		$this->assertSame(300.00, $report['subtotal']);
		$this->assertSame(51.00, $report['totalTax']);
		$this->assertSame(351.00, $report['total']);
		$this->assertSame('ready', $report['status']);
		$this->assertSame('pending', $report['bookkeepingStatus']);
		$this->assertSame('Z-2026-05-20-KASSA-01', $report['reference']);

		// PosZReport.submitted CloudEvent emitted.
		$this->assertNotEmpty($this->webhooks->events);
		$this->assertSame(PosBookkeepingService::EVENT_ZREPORT_SUBMITTED, $this->webhooks->events[0]['eventName']);
	}//end testGenerateZReportAggregatesConfirmedAndSettled()

	/**
	 * A single discounted transaction is enough for a ready report, and its discount is carried over.
	 *
	 * @return void
	 */
	public function testGenerateZReportOfASingleDiscountedTransactionIsReadyAndCarriesTheDiscount(): void {
		$this->objects->store['posTransaction_schema']['txn-1'] = [
			'id' => 'txn-1',
			'status' => 'confirmed',
			'terminalId' => 'kassa-01',
			'subtotal' => 100.00,
			'discountTotal' => 12.50,
			'totalTax' => 9.00,
			'total' => 96.50,
			'taxBreakdown' => [],
			'paymentMethod' => 'cash',
			'settledAt' => '2026-05-20T12:00:00+00:00',
		];

		$report = $this->service->generateZReport(reportDate: '2026-05-20', terminalId: 'kassa-01');

		$this->assertSame('ready', $report['status']);
		$this->assertSame(12.50, $report['discountTotal']);
		$this->assertSame(['txn-1'], $report['transactionIds']);
	}//end testGenerateZReportOfASingleDiscountedTransactionIsReadyAndCarriesTheDiscount()

	/**
	 * generateZReport produces a draft zero-value report when no transactions exist.
	 *
	 * @return void
	 */
	public function testGenerateZReportEmptyDayProducesDraft(): void {
		$report = $this->service->generateZReport(reportDate: '2026-05-23');

		$this->assertSame(0, $report['transactionCount']);
		$this->assertSame(0.0, $report['total']);
		$this->assertSame('draft', $report['status']);
	}//end testGenerateZReportEmptyDayProducesDraft()

	/**
	 * computeIdempotencyKey is deterministic for the same Z-report and date.
	 *
	 * @return void
	 */
	public function testComputeIdempotencyKeyIsDeterministicAndUnique(): void {
		$a = ['id' => 'zr-1', 'reportDate' => '2026-05-20'];
		$b = ['id' => 'zr-1', 'reportDate' => '2026-05-20'];
		$c = ['id' => 'zr-2', 'reportDate' => '2026-05-20'];

		$keyA = $this->service->computeIdempotencyKey($a);
		$keyB = $this->service->computeIdempotencyKey($b);
		$keyC = $this->service->computeIdempotencyKey($c);

		$this->assertSame($keyA, $keyB, 'idempotency key MUST be deterministic for same input');
		$this->assertNotSame($keyA, $keyC, 'different Z-reports MUST produce different keys');
		$this->assertStringStartsWith('sha256:', $keyA);
	}//end testComputeIdempotencyKeyIsDeterministicAndUnique()

	/**
	 * raiseJournalEntry fails closed for a non-manager.
	 *
	 * @return void
	 */
	public function testRaiseJournalEntryRequiresManager(): void {
		$this->seedZReport();

		$this->expectException(OCSForbiddenException::class);
		$this->service->raiseJournalEntry('zr-1', 'clerk');
	}//end testRaiseJournalEntryRequiresManager()

	/**
	 * A ready raise dispatches the registry message and projects raised.
	 *
	 * @return void
	 */
	public function testRaiseDispatchesRegistryMessageAndProjectsRaised(): void {
		$this->asAdmin();
		$this->seedZReport();

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('raised', $result['bookkeepingStatus']);
		$this->assertNotEmpty($result['shillinqJournalEntryId']);

		// Registry message dispatched with business facts (no GL lines).
		$eventNames = array_column($this->webhooks->events, 'eventName');
		$this->assertContains(PosBookkeepingService::EVENT_JOURNAL_RAISE, $eventNames);
		$raise = $this->webhooks->events[count($this->webhooks->events) - 1];
		$this->assertSame(PosBookkeepingService::EVENT_JOURNAL_RAISE, $raise['eventName']);
		$this->assertArrayNotHasKey('ledgerLineItems', $raise['payload']['data']);
		$this->assertArrayHasKey('taxBreakdown', $raise['payload']['data']);
		$this->assertSame('2026-05-20', $raise['payload']['data']['postingDate']);
		$this->assertSame(300.00, $raise['payload']['data']['subtotal']);
		$this->assertSame(51.00, $raise['payload']['data']['totalTax']);
		$this->assertSame(351.00, $raise['payload']['data']['total']);
		$this->assertCount(2, $raise['payload']['data']['taxBreakdown']);
		$this->assertArrayNotHasKey('lines', $raise['payload']['data']);

		// Idempotency key is the deterministic SHA256(zReport.uuid + reportDate).
		$expectedKey = $this->service->computeIdempotencyKey(['id' => 'zr-1', 'reportDate' => '2026-05-20']);
		$this->assertSame($expectedKey, $raise['payload']['data']['idempotencyKey']);
		$this->assertSame($expectedKey, $result['shillinqJournalEntryId']);
	}//end testRaiseDispatchesRegistryMessageAndProjectsRaised()

	/**
	 * A re-raise reuses the identical idempotency key (no double booking).
	 *
	 * @return void
	 */
	public function testReRaisePreservesIdempotencyKey(): void {
		$this->asAdmin();
		$this->seedZReport();

		$first = $this->service->raiseJournalEntry('zr-1', 'boss');
		$second = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame($first['shillinqJournalEntryId'], $second['shillinqJournalEntryId']);

		$keys = array_map(
			fn (array $e): string => (string)($e['payload']['data']['idempotencyKey'] ?? ''),
			array_filter($this->webhooks->events,
				fn (array $e): bool => $e['eventName'] === PosBookkeepingService::EVENT_JOURNAL_RAISE
			)
		);
		$this->assertCount(2, $keys);
		$this->assertSame($keys[0], $keys[array_key_last($keys)]);
	}//end testReRaisePreservesIdempotencyKey()

	/**
	 * An unconfigured integration leaves the projection pending (POS day closes).
	 *
	 * @return void
	 */
	public function testUnconfiguredIntegrationLeavesPending(): void {
		$this->asAdmin();
		$this->shillinqInstalled = false;
		$this->seedZReport();

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('pending', $result['bookkeepingStatus']);
		$this->assertEmpty(
			array_filter($this->webhooks->events,
				fn (array $e): bool => $e['eventName'] === PosBookkeepingService::EVENT_JOURNAL_RAISE
			)
		);
	}//end testUnconfiguredIntegrationLeavesPending()

	/**
	 * A failed dispatch below the cap stays pending for retry.
	 *
	 * @return void
	 */
	public function testTransientDispatchFailureStaysPending(): void {
		$this->asAdmin();
		$this->webhooks->fail = true;
		$this->seedZReport();

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('pending', $result['bookkeepingStatus']);
		$this->assertSame(1, $result['bookkeepingAttempts']);
		$this->assertEmpty($this->emailsSent);
	}//end testTransientDispatchFailureStaysPending()

	/**
	 * Reaching the max attempts flips the projection to failed and alerts.
	 *
	 * @return void
	 */
	public function testMaxAttemptsBecomesFailedWithAlert(): void {
		$this->asAdmin();
		$this->webhooks->fail = true;
		$this->seedZReport();
		// Pre-stamp 4 prior attempts so this 5th attempt hits the cap.
		$this->objects->store['posZReport_schema']['zr-1']['bookkeepingAttempts'] = 4;

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('failed', $result['bookkeepingStatus']);
		$this->assertSame(5, $result['bookkeepingAttempts']);
		$this->assertEmpty($result['shillinqJournalEntryId'] ?? null);
		$this->assertNotEmpty($this->emailsSent, 'alert sent on max-attempts');
		$this->assertSame('accounting@example.org', $this->emailsSent[0]['to']);
	}//end testMaxAttemptsBecomesFailedWithAlert()

	/**
	 * A failed dispatch stores why and when, so the Z-report can say
	 * "Failed: shillinq did not respond at 23:00"; a later raise clears it.
	 *
	 * @return void
	 */
	public function testFailedDispatchStoresTheReasonAndARaiseClearsIt(): void {
		$this->asAdmin();
		$this->webhooks->fail = true;
		$this->seedZReport();

		$failed = $this->service->raiseJournalEntry(zReportId: 'zr-1', userId: 'boss');

		$this->assertSame(expected: 'unreachable', actual: $failed['bookkeepingFailureReason']);
		$this->assertNotEmpty(actual: $failed['bookkeepingFailedAt']);

		$this->webhooks->fail = false;
		$raised = $this->service->raiseJournalEntry(zReportId: 'zr-1', userId: 'boss');

		$this->assertSame(expected: 'raised', actual: $raised['bookkeepingStatus']);
		$this->assertNull(actual: $raised['bookkeepingFailureReason']);
		$this->assertNull(actual: $raised['bookkeepingFailedAt']);
	}//end testFailedDispatchStoresTheReasonAndARaiseClearsIt()

	/**
	 * An unconfigured integration stores that as the reason.
	 *
	 * @return void
	 */
	public function testUnconfiguredIntegrationStoresTheReason(): void {
		$this->asAdmin();
		$this->shillinqInstalled = false;
		$this->seedZReport();

		$result = $this->service->raiseJournalEntry(zReportId: 'zr-1', userId: 'boss');

		$this->assertSame(expected: 'not_configured', actual: $result['bookkeepingFailureReason']);
	}//end testUnconfiguredIntegrationStoresTheReason()

	/**
	 * shouldDispatch follows the installed Shillinq app, with no address to type.
	 *
	 * @return void
	 */
	public function testShouldDispatchFollowsTheDetectedShillinq(): void {
		$this->assertTrue(condition: $this->service->shouldDispatch());

		$this->shillinqInstalled = false;
		$this->assertFalse(condition: $this->service->shouldDispatch());
	}//end testShouldDispatchFollowsTheDetectedShillinq()

	/**
	 * generateZReport refuses a date that is not YYYY-MM-DD or not a real date.
	 *
	 * @return void
	 */
	public function testGenerateZReportRejectsABadDate(): void {
		foreach (['20-05-2026', '2026-13-45'] as $bad) {
			try {
				$this->service->generateZReport(reportDate: $bad);
				$this->fail('Expected a bad request for ' . $bad);
			} catch (OCSBadRequestException $e) {
				$this->assertStringContainsString('YYYY-MM-DD', $e->getMessage());
			}
		}

		$this->assertSame([], $this->objects->store['posZReport_schema'] ?? []);
	}//end testGenerateZReportRejectsABadDate()

	/**
	 * Only confirmed/settled transactions on the terminal and day with a readable stamp count.
	 *
	 * @return void
	 */
	public function testGenerateZReportSkipsTransactionsOutsideItsScope(): void {
		$this->seedTransactions();
		$rows = [
			'draft' => ['status' => 'draft', 'terminalId' => 'kassa-01', 'settledAt' => '2026-05-20T10:00:00+00:00'],
			'other-till' => ['status' => 'confirmed', 'terminalId' => 'kassa-02', 'settledAt' => '2026-05-20T10:00:00+00:00'],
			'no-stamp' => ['status' => 'confirmed', 'terminalId' => 'kassa-01'],
			'bad-stamp' => ['status' => 'confirmed', 'terminalId' => 'kassa-01', 'confirmedAt' => 'not a date'],
		];
		foreach ($rows as $id => $row) {
			$this->objects->store['posTransaction_schema'][$id] = array_merge(['id' => $id, 'total' => 1000.0], $row);
		}

		$report = $this->service->generateZReport(reportDate: '2026-05-20', terminalId: 'kassa-01');

		$this->assertSame(2, $report['transactionCount']);
		$this->assertSame(351.00, $report['total']);
	}//end testGenerateZReportSkipsTransactionsOutsideItsScope()

	/**
	 * An unreadable transaction store makes an empty draft report.
	 *
	 * @return void
	 */
	public function testGenerateZReportOnAnUnreadableStoreIsEmpty(): void {
		$this->seedTransactions();
		$this->objects->failFindAll = true;

		$report = $this->service->generateZReport(reportDate: '2026-05-20');

		$this->assertSame(0, $report['transactionCount']);
		$this->assertSame('draft', $report['status']);
	}//end testGenerateZReportOnAnUnreadableStoreIsEmpty()

	/**
	 * Without a configured register the Z-report store is not found.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterIsNotFound(): void {
		$this->appConfigStore['register'] = '';

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('niet geconfigureerd');
		$this->service->generateZReport(reportDate: '2026-05-20');
	}//end testAnUnconfiguredRegisterIsNotFound()

	/**
	 * A max-attempts setting that is not a positive number falls back to the default.
	 *
	 * @return void
	 */
	public function testMaxAttemptsFallsBackToTheDefault(): void {
		$this->appConfigStore['pos_eod.max_retry_attempts'] = ' 7 ';
		$this->assertSame(7, $this->service->maxAttempts());
		foreach (['abc', '0', '-3'] as $raw) {
			$this->appConfigStore['pos_eod.max_retry_attempts'] = $raw;
			$this->assertSame(PosBookkeepingService::DEFAULT_MAX_ATTEMPTS, $this->service->maxAttempts());
		}
	}//end testMaxAttemptsFallsBackToTheDefault()

	/**
	 * The settled stamp of an aggregate is the latest one, ignoring empty stamps in any position.
	 *
	 * @return void
	 */
	public function testAggregateKeepsTheLatestSettledStamp(): void {
		$late = ['id' => 'a', 'settledAt' => '2026-05-20T15:00:00+00:00'];
		$early = ['id' => 'b', 'settledAt' => '2026-05-20T09:00:00+00:00'];
		$none = ['id' => 'c'];

		$this->assertSame('2026-05-20T15:00:00+00:00', $this->service->aggregateTransactions(transactions: [$late, $none, $early])['settledAt']);
		$this->assertSame('2026-05-20T15:00:00+00:00', $this->service->aggregateTransactions(transactions: [$none, $early, $late])['settledAt']);
		$this->assertNull($this->service->aggregateTransactions(transactions: [$none])['settledAt']);
	}//end testAggregateKeepsTheLatestSettledStamp()

	/**
	 * Reaching max attempts without an alert address fails the report but sends nothing.
	 *
	 * @return void
	 */
	public function testMaxAttemptsWithoutAnAlertAddressSendsNothing(): void {
		$this->appConfigStore['pos_eod.alert_email'] = '  ';
		$this->asAdmin();
		$this->webhooks->fail = true;
		$this->seedZReport();
		$this->objects->store['posZReport_schema']['zr-1']['bookkeepingAttempts'] = 4;

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('failed', $result['bookkeepingStatus']);
		$this->assertSame([], $this->emailsSent);
	}//end testMaxAttemptsWithoutAnAlertAddressSendsNothing()

	/**
	 * A failing alert email does not stop the report from failing over.
	 *
	 * @return void
	 */
	public function testAFailingAlertEmailIsSwallowed(): void {
		$this->mailFails = true;
		$this->asAdmin();
		$this->webhooks->fail = true;
		$this->seedZReport();
		$this->objects->store['posZReport_schema']['zr-1']['bookkeepingAttempts'] = 4;

		$result = $this->service->raiseJournalEntry('zr-1', 'boss');

		$this->assertSame('failed', $result['bookkeepingStatus']);
		$this->assertSame([], $this->emailsSent);
	}//end testAFailingAlertEmailIsSwallowed()
}//end class
