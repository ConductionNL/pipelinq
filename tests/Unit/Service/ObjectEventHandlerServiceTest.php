<?php

/**
 * Unit tests for ObjectEventHandlerService.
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

use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCA\Pipelinq\Service\SchemaMapService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for ObjectEventHandlerService.
 */
class ObjectEventHandlerServiceTest extends TestCase {
	/**
	 * The service under test.
	 *
	 * @var ObjectEventHandlerService
	 */
	private ObjectEventHandlerService $service;

	/**
	 * Mock schema map service.
	 *
	 * @var SchemaMapService
	 */
	private SchemaMapService $schemaMapService;

	/**
	 * Mock dispatcher.
	 *
	 * @var ObjectEventDispatcher
	 */
	private ObjectEventDispatcher $dispatcher;

	/**
	 * Container the service resolves the dispatcher from.
	 *
	 * @var \Psr\Container\ContainerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private \Psr\Container\ContainerInterface $container;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemaMapService = $this->createMock(SchemaMapService::class);
		$this->dispatcher = $this->createMock(ObjectEventDispatcher::class);
		$diffService = new ObjectUpdateDiffService();

		$this->container = $this->createMock(originalClassName: \Psr\Container\ContainerInterface::class);
		$this->container->method('get')->with(ObjectEventDispatcher::class)->willReturn($this->dispatcher);

		$this->service = new ObjectEventHandlerService($this->schemaMapService,
			$this->container,
			$diffService,
		);
	}//end setUp()

	/**
	 * Test handleCreated skips irrelevant entity types.
	 *
	 * @return void
	 */
	public function testHandleCreatedSkipsIrrelevantType(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('pipeline');

		$entity = new class {
			public function getSchema(): string {
				return '100';
			}
			public function getObject(): array {
				return [];
			}
			public function getId(): int {
				return 1;
			}
		};

		$this->dispatcher->expects($this->never())->method('dispatchCreated');
		$this->container->expects($this->never())->method('get');

		$this->service->handleCreated($entity);
		$this->service->handleUpdated($entity, $entity);
	}//end testHandleCreatedSkipsIrrelevantType()

	/**
	 * Test handleCreated dispatches for lead type.
	 *
	 * @return void
	 */
	public function testHandleCreatedDispatchesForLead(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('lead');

		$entity = new class {
			public function getSchema(): string {
				return '100';
			}
			public function getObject(): array {
				return ['title' => 'Deal', 'assignee' => 'user1'];
			}
			public function getId(): int {
				return 42;
			}
		};

		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('lead', 'Deal', '42', 'user1');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedDispatchesForLead()

	/**
	 * Test handleCreated coerces a translatable (array) title to a string.
	 *
	 * Regression for the lead-create 500: OpenRegister stores a
	 * `translatable: true` string property (the lead schema's `title`) as a
	 * per-language map, so `$data['title']` arrives as an array and previously
	 * crashed ObjectEventDispatcher::dispatchCreated(string $title, ...) with a
	 * TypeError. The handler must stringify it (preferring the English value)
	 * instead of throwing.
	 *
	 * @return void
	 */
	public function testHandleCreatedStringifiesArrayTitle(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('lead');

		$entity = new class {
			public function getSchema(): string {
				return '100';
			}
			public function getObject(): array {
				return ['title' => ['en' => 'Acme deal', 'nl' => 'Acme-deal'], 'assignee' => 'user1'];
			}
			public function getId(): int {
				return 42;
			}
		};

		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('lead', 'Acme deal', '42', 'user1');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedStringifiesArrayTitle()

	/**
	 * Test handleCreated falls back to the first scalar member of an array
	 * title when no conventional language key is present.
	 *
	 * @return void
	 */
	public function testHandleCreatedArrayTitleFallsBackToFirstScalar(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('lead');

		$entity = new class {
			public function getSchema(): string {
				return '100';
			}
			public function getObject(): array {
				return ['title' => ['de' => 'Acme Geschäft'], 'assignee' => 'user1'];
			}
			public function getId(): int {
				return 43;
			}
		};

		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('lead', 'Acme Geschäft', '43', 'user1');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedArrayTitleFallsBackToFirstScalar()

	/**
	 * Test handleCreated JSON-encodes an array title with no scalar member,
	 * and falls back to an empty string when that encoding fails.
	 *
	 * @param array  $title    The non-scalar translatable title.
	 * @param string $expected The display title that must be dispatched.
	 *
	 * @return void
	 */
	#[DataProvider('nonScalarTitleProvider')]
	public function testHandleCreatedArrayTitleWithoutScalarMember(array $title, string $expected): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('lead');

		$entity = new class ($title) {
			/**
			 * Constructor.
			 *
			 * @param array $title The title.
			 */
			public function __construct(private array $title) {
			}

			/**
			 * The schema id.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return '100';
			}

			/**
			 * The object data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['title' => $this->title, 'assignee' => 'user1'];
			}

			/**
			 * The object id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 44;
			}
		};

		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('lead', $expected, '44', 'user1');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedArrayTitleWithoutScalarMember()

	/**
	 * Non-scalar titles and their expected display strings.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function nonScalarTitleProvider(): array {
		return [
			'json-encoded'   => [['de' => ['x' => 1]], '{"de":{"x":1}}'],
			'encoding fails' => [['de' => ["\xB1"]], ''],
		];
	}//end nonScalarTitleProvider()

	/**
	 * Test handleCreated skips null entity type.
	 *
	 * @return void
	 */
	public function testHandleCreatedSkipsNullType(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn(null);

		$entity = new class {
			public function getSchema(): string {
				return '999';
			}
			public function getObject(): array {
				return [];
			}
			public function getId(): int {
				return 1;
			}
		};

		$this->dispatcher->expects($this->never())->method('dispatchCreated');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedSkipsNullType()

	/**
	 * Test handleUpdated dispatches stage change for lead.
	 *
	 * @return void
	 */
	public function testHandleUpdatedDispatchesStageChangeForLead(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('lead');

		$newEntity = new class {
			public function getSchema(): string {
				return '100';
			}
			public function getObject(): array {
				return ['title' => 'Deal', 'assignee' => 'u1', 'stage' => 'Won'];
			}
			public function getId(): int {
				return 42;
			}
		};

		$oldEntity = new class {
			public function getObject(): array {
				return ['title' => 'Deal', 'assignee' => 'u1', 'stage' => 'New'];
			}
		};

		$this->dispatcher->expects($this->once())->method('dispatchDealWon');

		$this->service->handleUpdated($newEntity, $oldEntity);
	}//end testHandleUpdatedDispatchesStageChangeForLead()

	/**
	 * A contact's created event carries its name, which it keeps in `name`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-each-object-type-publishes-its-own-created-activity
	 */
	public function testHandleCreatedPassesContactName(): void {
		$this->schemaMapService->method('resolveEntityType')->willReturn('contact');

		$entity = new class {
			public function getSchema(): string {
				return '101';
			}
			public function getObject(): array {
				return ['name' => 'AUDIT R5 contact', 'client' => 'c-1'];
			}
			public function getId(): int {
				return 7;
			}
		};

		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('contact', 'AUDIT R5 contact', '7', '');

		$this->service->handleCreated($entity);
	}//end testHandleCreatedPassesContactName()

	/**
	 * Through the real dispatcher and the real ActivityService, creating a
	 * contact publishes no pipelinq activity, and creating a lead publishes
	 * "lead_created" with the lead's title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-each-object-type-publishes-its-own-created-activity
	 */
	public function testCreatedActivityThroughRealServices(): void {
		$activityManager = $this->createMock(\OCP\Activity\IManager::class);
		$userSession = $this->createMock(\OCP\IUserSession::class);
		$published = [];
		$event = $this->createMock(\OCP\Activity\IEvent::class);
		foreach (['setApp', 'setType', 'setAuthor', 'setTimestamp', 'setObject', 'setAffectedUser'] as $setter) {
			$event->method($setter)->willReturnSelf();
		}

		$event->method('setSubject')->willReturnCallback(
			function (string $subject, array $params) use (&$published, $event) {
				$published[] = [$subject, $params['title'] ?? null];
				return $event;
			}
		);
		$activityManager->method('generateEvent')->willReturn($event);

		$activity = new \OCA\Pipelinq\Service\ActivityService(
			$activityManager,
			$userSession,
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);
		$dispatcher = new ObjectEventDispatcher(
			$this->createMock(\OCA\Pipelinq\Service\NotificationService::class),
			$activity,
			$userSession
		);
		$schemaMap = $this->createMock(SchemaMapService::class);
		$schemaMap->method('resolveEntityType')->willReturnMap([['contact-schema', 'contact'], ['lead-schema', 'lead']]);
		$container = $this->createMock(originalClassName: \Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturn($dispatcher);
		$service = new ObjectEventHandlerService($schemaMap, $container, new ObjectUpdateDiffService());

		$service->handleCreated($this->entity(schema: 'contact-schema', data: ['name' => 'AUDIT R5 contact']));
		$this->assertSame([], $published);

		$service->handleCreated($this->entity(schema: 'lead-schema', data: ['title' => 'Tender']));
		$this->assertSame([['lead_created', 'Tender']], $published);
	}//end testCreatedActivityThroughRealServices()

	/**
	 * A minimal object entity.
	 *
	 * @param string $schema The schema id.
	 * @param array  $data   The object data.
	 *
	 * @return object The entity.
	 */
	private function entity(string $schema, array $data): object {
		return new class ($schema, $data) {
			/**
			 * Constructor.
			 *
			 * @param string $schema The schema id.
			 * @param array  $data   The object data.
			 */
			public function __construct(private string $schema, private array $data) {
			}

			public function getSchema(): string {
				return $this->schema;
			}

			public function getObject(): array {
				return $this->data;
			}

			public function getId(): int {
				return 1;
			}
		};
	}//end entity()
}//end class
