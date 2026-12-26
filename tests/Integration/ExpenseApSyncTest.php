<?php

/**
 * Pipelinq ExpenseApSyncTest.
 *
 * Integration test for the full expense-approval to Shillinq AP sync flow.
 * Wires the real ExpenseApprovalListener against a fake ObjectService and a
 * fake OpenRegister WebhookService and asserts that an approved expense
 *
 *   1. transitions through apSyncStatus pending -> synced,
 *   2. stamps apSyncedAt with the AP service clock,
 *   3. fans out a domain ExpenseApprovedEvent that downstream consumers can
 *      subscribe to without coupling to OpenRegister events,
 *   4. is idempotent on event replay (no duplicate AP voucher dispatched),
 *   5. records apSyncStatus=failed and notifies admins on webhook failure
 *      (REQ-AP-001, REQ-AP-002, REQ-AP-003).
 *
 * Closer to a unit test than a true Nextcloud integration test by necessity
 * (Nextcloud is not booted in CI) but it exercises the real listener, real
 * AP service, the real CloudEvents payload builder and the IEventDispatcher
 * fan-out -- the critical seam between pipelinq and Shillinq.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Integration
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-001
 * @spec openspec/changes/pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-002
 * @spec openspec/changes/pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\ApSyncNotifierInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqApServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Tests\Unit\Listener\ServiceMapContainer;
use OCA\Pipelinq\Event\ExpenseApprovedEvent;
use OCA\Pipelinq\Listener\ExpenseApprovalListener;
use OCA\Pipelinq\Service\ApSyncNotifier;
use OCA\Pipelinq\Service\IntegrationDetector;
use OCA\Pipelinq\Service\SchemaMapService;
use OCA\Pipelinq\Service\ShillinqApService;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

// Same reason as the listener unit tests: the deferral doubles live in the Tests
// namespace (no PSR-4 mapping) and are not `*Test.php`, so load them here rather
// than relying on a particular bootstrap listing them.
require_once __DIR__ . '/../Unit/Listener/RecordingDeferralService.php';
require_once __DIR__ . '/../Unit/Listener/DeferredJobDrain.php';

/**
 * Fake ObjectService capturing saveObject() calls.
 */
class IntegrationFakeObjectService {
	/**
	 * Captured saved objects keyed by uuid (last-write wins).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Full audit trail of every saveObject() call in chronological order.
	 *
	 * Used to assert the pending -> synced/failed transition rather than
	 * only the final-state snapshot.
	 *
	 * @var array<int, array{uuid: string, data: array<string, mixed>}>
	 */
	public array $trail = [];

	/**
	 * Capture a saved object.
	 *
	 * @param array|object $object The object data.
	 * @param array $extend Unused.
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 * @param string|null $uuid The object uuid.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject($object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$extend = $options->extend ?? [];
		$register = $options->target->register ?? '';
		$schema = $options->target->schema ?? '';
		$uuid = $options->uuid;
		$data = (array)$object;
		$this->saved[(string)$uuid] = $data;
		$this->stored[(string)$uuid] = $data;
		$this->trail[] = ['uuid' => (string)$uuid, 'data' => $data];
		return $data;
	}//end saveObject()

	/**
	 * Objects readable by find(), keyed by uuid.
	 *
	 * ADR-078: the AP dispatch runs in a background job now, and the job
	 * re-reads the expense rather than trusting the dispatch-time payload, so
	 * the fake has to be able to serve that read.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $stored = [];

	/**
	 * Serve the deferred pass's re-read of current state.
	 *
	 * @param string $id The object uuid.
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 *
	 * @return ObjectEntity|null
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?ObjectEntity {
		$register = $options?->register ?? '';
		$schema = $options?->schema ?? '';
		if (isset($this->stored[$id]) === false) {
			return null;
		}

		$entity = new ObjectEntity();
		$entity->setUuid($id);
		$entity->setSchema($schema);
		$entity->setObject($this->stored[$id]);
		return $entity;
	}//end find()
}//end class

/**
 * Fake OpenRegister WebhookService capturing dispatchEvent() calls.
 */
class IntegrationFakeWebhookService {
	/**
	 * Whether the next call should fail (simulate non-2xx response).
	 *
	 * @var bool
	 */
	public bool $failNext = false;

	/**
	 * Captured event dispatches in chronological order.
	 *
	 * @var array<int, array{eventName: string, payload: array<string, mixed>}>
	 */
	public array $dispatched = [];

	/**
	 * Dispatch a webhook event.
	 *
	 * @param mixed $_event Unused (OR Event).
	 * @param string $eventName The event name.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the test toggled failNext.
	 */
	public function dispatchEvent(mixed $_event, string $eventName, array $payload): void {
		if ($this->failNext === true) {
			throw new \RuntimeException('Simulated AP webhook failure.');
		}
		$this->dispatched[] = ['eventName' => $eventName, 'payload' => $payload];
	}//end dispatchEvent()
}//end class

/**
 * In-memory IEventDispatcher capturing dispatchTyped() calls.
 */
class IntegrationFakeEventDispatcher implements IEventDispatcher {
	/**
	 * Captured dispatches in chronological order.
	 *
	 * @var array<int, Event>
	 */
	public array $dispatched = [];

	/**
	 * Capture a typed dispatch.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	public function dispatchTyped(Event $event): void {
		$this->dispatched[] = $event;
	}//end dispatchTyped()

	/**
	 * Capture a named dispatch.
	 *
	 * @param string $eventName The event name.
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	public function dispatch(string $eventName, Event $event): void {
		$this->dispatched[] = $event;
	}//end dispatch()

	/**
	 * No-op listener registration.
	 *
	 * @param string $eventName The event class name.
	 * @param callable $listener The listener callable.
	 * @param int $priority The priority.
	 *
	 * @return void
	 */
	public function addListener(string $eventName, callable $listener, int $priority = 0): void {
	}//end addListener()

	/**
	 * No-op service-listener registration.
	 *
	 * @param string $eventName The event class name.
	 * @param string $className The listener class name.
	 * @param int $priority The priority.
	 *
	 * @return void
	 */
	public function addServiceListener(string $eventName, string $className, int $priority = 0): void {
	}//end addServiceListener()

	/**
	 * No-op listener removal.
	 *
	 * @param string $eventName The event class name.
	 * @param callable $listener The listener callable.
	 *
	 * @return void
	 */
	public function removeListener(string $eventName, callable $listener): void {
	}//end removeListener()

	/**
	 * No-op named listener check.
	 *
	 * @param string $eventName The event class name.
	 *
	 * @return bool Always false in the fake.
	 */
	public function hasListeners(string $eventName): bool {
		return false;
	}//end hasListeners()
}//end class

/**
 * Integration tests for the expense-approval -> Shillinq AP flow.
 */
class ExpenseApSyncTest extends TestCase {

	/**
	 * The deferral recorder the last-built listener was wired with.
	 *
	 * @var \OCA\Pipelinq\Tests\Unit\Listener\RecordingDeferralService|null
	 */
	private ?\OCA\Pipelinq\Tests\Unit\Listener\RecordingDeferralService $deferral = null;

	/**
	 * Clear the shared re-entrancy guard between tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		\OCA\Pipelinq\Listener\DeferredWorkGuard::reset();
	}//end setUp()

	/**
	 * Build an ObjectEntity double for the expense schema with the given data.
	 *
	 * @param array<string, mixed> $data The expense data.
	 *
	 * @return ObjectEntity The entity double.
	 */
	private function expenseEntity(array $data): ObjectEntity {
		// A REAL entity, not a mock: getSchema()/getUuid() are served by
		// Entity::__call in production and cannot be configured with onlyMethods()
		// against a faithful stub (pipelinq#807).
		$entity = new ObjectEntity();
		$entity->setUuid((string)($data['uuid'] ?? 'exp-1'));
		$entity->setSchema('schema-expense');
		$entity->setObject($data);
		return $entity;
	}//end expenseEntity()

	/**
	 * Build the listener wired to real collaborators (and to the fakes for the
	 * boundaries we cannot reach in CI).
	 *
	 * @param IntegrationFakeObjectService $objects The fake ObjectService.
	 * @param IntegrationFakeWebhookService $webhooks The fake WebhookService.
	 * @param IntegrationFakeEventDispatcher $dispatcher The fake event dispatcher.
	 * @param ApSyncNotifier|null $notifier Optional notifier override.
	 * @param bool $shillinqInstalled Whether the Shillinq app is installed (false disables).
	 *
	 * @return ExpenseApprovalListener The listener under test.
	 */
	private function buildListener(
		IntegrationFakeObjectService $objects,
		IntegrationFakeWebhookService $webhooks,
		IntegrationFakeEventDispatcher $dispatcher,
		?ApSyncNotifier $notifier = null,
		bool $shillinqInstalled = true,
	): ExpenseApprovalListener {
		$logger = $this->createMock(LoggerInterface::class);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				if ($key === 'register') {
					return 'reg-pipelinq';
				}
				if ($key === 'expense_schema') {
					return 'schema-expense';
				}
				return $default;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objects, $webhooks) {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $objects;
				}
				if ($id === 'OCA\OpenRegister\Service\WebhookService') {
					return $webhooks;
				}
				throw new \RuntimeException('unknown service ' . $id);
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			fn (string $appId): bool => $appId === 'shillinq' && $shillinqInstalled === true
		);

		$apService = new ShillinqApService(
			integrations: new IntegrationDetector($appManager, $this->createMock(IURLGenerator::class)),
			container: $container,
			logger: $logger,
		);

		$schemaMap = $this->createMock(SchemaMapService::class);
		$schemaMap->method('resolveEntityType')->willReturn('billableExpense');

		$this->deferral = new \OCA\Pipelinq\Tests\Unit\Listener\RecordingDeferralService();

		return new ExpenseApprovalListener(
			schemaMapService: $schemaMap,
			eventDispatcher: $dispatcher,
			container: new ServiceMapContainer(
				services: [
					ShillinqApServiceInterface::class => $apService,
					ApSyncNotifierInterface::class => ($notifier ?? $this->createMock(ApSyncNotifier::class)),
				],
				fallback: $container
			),
			appConfig: $appConfig,
			deferral: $this->deferral,
			logger: $logger,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end buildListener()

	/**
	 * Run whatever the listener queued, through the real background job.
	 *
	 * ADR-078 moved the AP dispatch off the approval request. The end-to-end
	 * flow this file asserts is therefore approval -> queued entry -> job ->
	 * domain event + pending + CloudEvent + synced; running the job is part of
	 * the flow, not a test convenience.
	 *
	 * @param ExpenseApprovalListener $listener The listener under test.
	 *
	 * @return void
	 */
	private function runQueuedWork(ExpenseApprovalListener $listener): void {
		if ($this->deferral !== null) {
			\OCA\Pipelinq\Tests\Unit\Listener\DeferredJobDrain::run($this, $this->deferral, $listener);
		}
	}//end runQueuedWork()

	/**
	 * Successful flow: approval -> domain event -> pending -> CloudEvent dispatch -> synced.
	 *
	 * @return void
	 */
	public function testApprovalFlowSyncsExpenseEndToEnd(): void {
		$objects = new IntegrationFakeObjectService();
		$webhooks = new IntegrationFakeWebhookService();
		$dispatcher = new IntegrationFakeEventDispatcher();

		$listener = $this->buildListener($objects, $webhooks, $dispatcher);

		$expense = [
			'uuid' => 'exp-int-1',
			'title' => 'Hotel Den Haag',
			'amount' => 185.50,
			'currency' => 'EUR',
			'category' => 'accommodation',
			'client' => 'client-abc',
			'project' => 'project-xyz',
			'billable' => true,
			'status' => 'approved',
			'approvedBy' => 'alice',
			'approvedAt' => '2026-05-15T14:30:00Z',
		];
		$objects->stored['exp-int-1'] = $expense;

		$listener->handle(new ObjectCreatedEvent($this->expenseEntity($expense)));

		// 0. ADR-078: the approval request itself does NOTHING but queue. No
		//    domain event, no write, no outbound CloudEvent on the user's write.
		$this->assertCount(1, $this->deferral->entries, 'The approval MUST queue exactly one entry.');
		$this->assertCount(0, $dispatcher->dispatched, 'No domain event on the request path.');
		$this->assertCount(0, $objects->saved, 'No write on the request path.');
		$this->assertCount(0, $webhooks->dispatched, 'No outbound webhook on the request path.');

		$this->runQueuedWork($listener);

		// 1. Domain ExpenseApprovedEvent was fanned out (REQ-AP-002 consumer contract).
		$this->assertCount(1, $dispatcher->dispatched, 'ExpenseApprovedEvent MUST fan out exactly once.');
		$this->assertInstanceOf(ExpenseApprovedEvent::class, $dispatcher->dispatched[0]);
		$this->assertSame('exp-int-1', $dispatcher->dispatched[0]->getExpenseUuid());
		$this->assertSame('alice', $dispatcher->dispatched[0]->getApprovedBy());
		$this->assertSame('2026-05-15T14:30:00Z', $dispatcher->dispatched[0]->getApprovedAt());

		// 2. The persistence trail recorded pending first, then synced (REQ-AP-001).
		$this->assertGreaterThanOrEqual(2, count($objects->trail), 'Listener MUST write pending then synced.');
		$this->assertSame('pending', $objects->trail[0]['data']['apSyncStatus']);
		$this->assertSame('synced', $objects->trail[count($objects->trail) - 1]['data']['apSyncStatus']);

		// 3. Final state on the saved object is synced with an ISO 8601 timestamp.
		$final = $objects->saved['exp-int-1'];
		$this->assertSame('synced', $final['apSyncStatus']);
		$this->assertNotEmpty($final['apSyncedAt'] ?? '');
		$this->assertMatchesRegularExpression(
			'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
			(string)$final['apSyncedAt'],
			'apSyncedAt MUST be an ISO 8601 UTC timestamp.'
		);

		// 4. WebhookService received exactly one CloudEvents 1.0 envelope with
		//    every field REQ-AP-003 Scenario 7 mandates.
		$this->assertCount(1, $webhooks->dispatched, 'AP webhook MUST be dispatched exactly once.');
		$payload = $webhooks->dispatched[0]['payload'];
		$this->assertSame('1.0', $payload['specversion']);
		$this->assertSame(ShillinqApService::EVENT_EXPENSE_APPROVED, $payload['type']);
		$this->assertSame('exp-int-1', $payload['id']);
		$this->assertSame('exp-int-1', $payload['data']['expenseId']);
		$this->assertSame(185.5, $payload['data']['amount']);
		$this->assertSame('EUR', $payload['data']['currency']);
		$this->assertSame('accommodation', $payload['data']['categoryId']);
		$this->assertSame('client-abc', $payload['data']['clientId']);
		$this->assertSame('project-xyz', $payload['data']['projectId']);
		$this->assertTrue($payload['data']['billable']);
		$this->assertSame('alice', $payload['data']['approvedBy']);
		$this->assertSame('2026-05-15T14:30:00Z', $payload['data']['approvedAt']);
	}//end testApprovalFlowSyncsExpenseEndToEnd()

	/**
	 * Replay of an already-synced expense MUST NOT dispatch a second voucher
	 * (REQ-AP-002 Scenario 5 -- idempotency).
	 *
	 * @return void
	 */
	public function testReplayOfSyncedExpenseIsIdempotent(): void {
		$objects = new IntegrationFakeObjectService();
		$webhooks = new IntegrationFakeWebhookService();
		$dispatcher = new IntegrationFakeEventDispatcher();

		$listener = $this->buildListener($objects, $webhooks, $dispatcher);

		$listener->handle(new ObjectUpdatedEvent($this->expenseEntity([
				'uuid' => 'exp-int-2',
				'status' => 'approved',
				'apSyncStatus' => 'synced',
				'apSyncedAt' => '2026-05-15T14:35:00Z',
				'amount' => 100.0,
			]),
			$this->expenseEntity([
				'uuid' => 'exp-int-2',
				'status' => 'approved',
				'apSyncStatus' => 'synced',
				'apSyncedAt' => '2026-05-15T14:35:00Z',
				'amount' => 100.0,
			])
		));
		$this->runQueuedWork($listener);

		$this->assertCount(0, $this->deferral->entries, 'Replay MUST NOT queue any work.');
		$this->assertCount(0, $webhooks->dispatched, 'Replay MUST NOT dispatch a duplicate AP voucher.');
		$this->assertCount(0, $objects->saved, 'Replay MUST NOT mutate the synced expense.');
		$this->assertCount(0, $dispatcher->dispatched, 'Replay MUST NOT re-emit the domain event.');
	}//end testReplayOfSyncedExpenseIsIdempotent()

	/**
	 * Webhook failure marks the expense failed and notifies admins
	 * (REQ-AP-003 Scenario 10).
	 *
	 * @return void
	 */
	public function testWebhookFailureMarksFailedAndNotifies(): void {
		$objects = new IntegrationFakeObjectService();
		$webhooks = new IntegrationFakeWebhookService();
		$dispatcher = new IntegrationFakeEventDispatcher();

		$webhooks->failNext = true;

		$notifier = $this->createMock(ApSyncNotifier::class);
		$notifier->expects($this->once())->method('notifyFailure');

		$listener = $this->buildListener($objects, $webhooks, $dispatcher, $notifier);

		$expense = [
			'uuid' => 'exp-int-3',
			'title' => 'Catering',
			'amount' => 78.30,
			'status' => 'approved',
			'approvedBy' => 'bob',
			'approvedAt' => '2026-05-10T11:20:00Z',
		];
		$objects->stored['exp-int-3'] = $expense;

		$listener->handle(new ObjectCreatedEvent($this->expenseEntity($expense)));
		$this->runQueuedWork($listener);

		$this->assertSame('failed', $objects->saved['exp-int-3']['apSyncStatus']);
		$this->assertArrayNotHasKey(
			'apSyncedAt',
			$objects->saved['exp-int-3'],
			'apSyncedAt MUST NOT be set on a failed dispatch.'
		);
	}//end testWebhookFailureMarksFailedAndNotifies()

	/**
	 * Without Shillinq the listener silently no-ops (REQ-AP-002 Scenario 6 + REQ-AP-003).
	 *
	 * @return void
	 */
	public function testUnconfiguredWebhookNoOps(): void {
		$objects = new IntegrationFakeObjectService();
		$webhooks = new IntegrationFakeWebhookService();
		$dispatcher = new IntegrationFakeEventDispatcher();

		$listener = $this->buildListener($objects, $webhooks, $dispatcher, shillinqInstalled: false);

		$listener->handle(new ObjectCreatedEvent($this->expenseEntity([
			'uuid' => 'exp-int-4',
			'title' => 'Office supplies',
			'amount' => 42.00,
			'status' => 'approved',
			'approvedBy' => 'carol',
			'approvedAt' => '2026-05-11T09:00:00Z',
		])));
		$this->runQueuedWork($listener);

		$this->assertCount(0, $this->deferral->entries);
		$this->assertCount(0, $webhooks->dispatched);
		$this->assertCount(0, $objects->saved);
		$this->assertCount(0, $dispatcher->dispatched);
	}//end testUnconfiguredWebhookNoOps()
}//end class
