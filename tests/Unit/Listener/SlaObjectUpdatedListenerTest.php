<?php

/**
 * Unit tests for the SLA listeners' handling of tickets.
 *
 * Since unify-ticket-supertype the ticket schema resolves to the entity type
 * `ticket`, and both SLA listeners filtered on the retired `request` /
 * `complaint` types, so a ticket never got an SLA envelope on create and never
 * paused or resumed on a status change (pipelinq#2051).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Listener\SlaObjectCreatedListener;
use OCA\Pipelinq\Listener\SlaObjectUpdatedListener;
use OCA\Pipelinq\Service\SchemaMapService;
use OCA\Pipelinq\Service\SlaEngineService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests that a ticket's SLA clock pauses, resumes and initialises.
 */
class SlaObjectUpdatedListenerTest extends TestCase {

	/**
	 * The ticket as the stubbed ObjectService stores it.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * Payloads handed to ObjectService::saveObject(), in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The seeded request policy, pausing on the ticket's awaiting_customer.
	 *
	 * @var array<string, mixed>
	 */
	private const POLICY = [
		'id' => 'policy-request',
		'appliesTo' => 'request',
		'pauseConditions' => ['awaiting_customer'],
		'holidayCalendar' => 'none',
	];

	/**
	 * A container whose ObjectService reads and writes $this->stored.
	 *
	 * @param SlaEngineService|null $engine The SLA engine it hands out, if any.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(?SlaEngineService $engine=null): ContainerInterface {
		$test = $this;
		$objectService = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param SlaObjectUpdatedListenerTest $test The owning test.
			 */
			public function __construct(private SlaObjectUpdatedListenerTest $test) {
			}

			/**
			 * Return the stored ticket.
			 *
			 * @param string $id Uuid.
			 * @param string $register Register.
			 * @param string $schema Schema.
			 *
			 * @return ObjectEntity The ticket.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$register = $options?->register;
				$schema = $options?->schema;
				$entity = new ObjectEntity();
				$entity->setUuid($id);
				$entity->setSchema($schema);
				$entity->setObject($this->test->getStored());
				return $entity;
			}

			/**
			 * Record and store a save.
			 *
			 * @param array<string, mixed> $object Payload.
			 * @param array<int, string> $extend Extend.
			 * @param string $register Register.
			 * @param string $schema Schema.
			 * @param string $uuid Uuid.
			 *
			 * @return void
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): void {
				$extend = $options->extend;
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->test->recordSave($object);
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($engine, $objectService): object {
				if ($id === SlaEngineServiceInterface::class && $engine !== null) {
					return $engine;
				}

				return $objectService;
			}
		);
		return $container;
	}//end container()

	/**
	 * Accessor for the anonymous ObjectService.
	 *
	 * @return array<string, mixed> The stored ticket.
	 */
	public function getStored(): array {
		return $this->stored;
	}//end getStored()

	/**
	 * Record a save and make it the stored state.
	 *
	 * @param array<string, mixed> $object The saved payload.
	 *
	 * @return void
	 */
	public function recordSave(array $object): void {
		$this->saved[] = $object;
		$this->stored = $object;
	}//end recordSave()

	/**
	 * The schema map, resolving the ticket schema the way production does.
	 *
	 * @return SchemaMapService The schema map.
	 */
	private function schemaMap(): SchemaMapService {
		$map = $this->createMock(SchemaMapService::class);
		$map->method('resolveEntityType')->willReturnCallback(
			static fn (string $schemaId): ?string => ($schemaId === 'schema-ticket' ? 'ticket' : null)
		);
		return $map;
	}//end schemaMap()

	/**
	 * App config that answers the register and falls back to defaults.
	 *
	 * @return IAppConfig The config.
	 */
	private function appConfig(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? 'register-1' : $default)
		);
		return $config;
	}//end appConfig()

	/**
	 * The real engine timer maths, with policy loading and escalation stubbed.
	 *
	 * @return SlaEngineService&MockObject The engine.
	 */
	private function engine(): SlaEngineService {
		$engine = $this->getMockBuilder(SlaEngineService::class)
			->disableOriginalConstructor()
			->onlyMethods(['loadActivePolicies', 'executeEscalations', 'resolvePolicyForObject'])
			->getMock();
		$engine->method('loadActivePolicies')->willReturn([self::POLICY]);
		$engine->method('executeEscalations')->willReturn(['level' => 0, 'eventIds' => []]);
		return $engine;
	}//end engine()

	/**
	 * Build a ticket entity.
	 *
	 * @param array<string, mixed> $data The ticket payload.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function ticket(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('ticket-1');
		$entity->setSchema('schema-ticket');
		$entity->setObject($data);
		return $entity;
	}//end ticket()

	/**
	 * Move the stored ticket to a status and run the update listener end to end.
	 *
	 * @param SlaObjectUpdatedListener $listener The listener.
	 * @param RecordingDeferralService $deferral The deferral recorder.
	 * @param string $status The new status.
	 *
	 * @return void
	 */
	private function moveTo(SlaObjectUpdatedListener $listener, RecordingDeferralService $deferral, string $status): void {
		$this->stored['status'] = $status;
		$listener->handle(new ObjectUpdatedEvent($this->ticket($this->stored), null));
		DeferredJobDrain::run($this, $deferral, $listener);
	}//end moveTo()

	/**
	 * A request ticket moving to awaiting_customer pauses its SLA clock, and
	 * moving on to in_progress resumes it.
	 *
	 * Before the fix the listener returned on the `ticket` entity type, so
	 * nothing was queued and the clock never paused.
	 *
	 * @return void
	 */
	public function testATicketPausesOnAwaitingCustomerAndResumesOnInProgress(): void {
		$this->stored = [
			'ticketType' => 'request',
			'status' => 'new',
			'slaStatus' => [
				'policyId' => 'policy-request',
				'pausedAt' => null,
				'targets' => [],
			],
		];

		$deferral = new RecordingDeferralService();
		$listener = new SlaObjectUpdatedListener(
			$this->schemaMap(),
			$this->container(engine: $this->engine()),
			$this->appConfig(),
			$deferral,
			$this->createMock(LoggerInterface::class),
		);

		$this->moveTo($listener, $deferral, 'awaiting_customer');
		$this->assertCount(1, $this->saved, 'the ticket update was not processed at all');
		$this->assertNotNull($this->stored['slaStatus']['pausedAt'], 'awaiting_customer did not pause the SLA clock');

		$this->moveTo($listener, $deferral, 'in_progress');
		$this->assertCount(2, $this->saved);
		$this->assertNull($this->stored['slaStatus']['pausedAt'], 'in_progress did not resume the SLA clock');
		$this->assertArrayHasKey('totalPausedMs', $this->stored['slaStatus']);
	}//end testATicketPausesOnAwaitingCustomerAndResumesOnInProgress()

	/**
	 * While a ticket's clock is paused no escalation fires, however often it is
	 * updated; the first update after the resume runs them again.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-no-escalation-firing-while-paused
	 *
	 * @return void
	 */
	public function testNoEscalationFiresWhileTheClockIsPaused(): void {
		$this->stored = [
			'ticketType' => 'request',
			'status' => 'new',
			'slaStatus' => ['policyId' => 'policy-request', 'pausedAt' => null, 'targets' => []],
		];
		$engine = $this->getMockBuilder(SlaEngineService::class)
			->disableOriginalConstructor()
			->onlyMethods(['loadActivePolicies', 'executeEscalations', 'resolvePolicyForObject'])
			->getMock();
		$engine->method('loadActivePolicies')->willReturn([self::POLICY]);
		$engine->expects($this->once())->method('executeEscalations')->willReturn(['level' => 0, 'eventIds' => []]);

		$deferral = new RecordingDeferralService();
		$listener = new SlaObjectUpdatedListener(
			$this->schemaMap(),
			$this->container(engine: $engine),
			$this->appConfig(),
			$deferral,
			$this->createMock(LoggerInterface::class),
		);

		$this->moveTo($listener, $deferral, 'awaiting_customer');
		$this->moveTo($listener, $deferral, 'awaiting_customer');
		$this->assertNotNull($this->stored['slaStatus']['pausedAt'], 'the clock is still paused');

		$this->moveTo($listener, $deferral, 'in_progress');
		$this->assertNull($this->stored['slaStatus']['pausedAt']);
	}//end testNoEscalationFiresWhileTheClockIsPaused()

	/**
	 * An interaction ticket carries no SLA, so the update listener ignores it.
	 *
	 * @return void
	 */
	public function testAnInteractionTicketIsNotTracked(): void {
		$this->stored = [
			'ticketType' => 'interaction',
			'status' => 'new',
			'slaStatus' => ['policyId' => 'policy-request', 'pausedAt' => null, 'targets' => []],
		];

		$deferral = new RecordingDeferralService();
		$listener = new SlaObjectUpdatedListener(
			$this->schemaMap(),
			$this->container(engine: $this->engine()),
			$this->appConfig(),
			$deferral,
			$this->createMock(LoggerInterface::class),
		);

		$this->moveTo($listener, $deferral, 'awaiting_customer');
		$this->assertSame([], $this->saved);
	}//end testAnInteractionTicketIsNotTracked()

	/**
	 * A newly created complaint ticket resolves its policy under the
	 * `complaint` SLA type, which is what the seeded policies' appliesTo names.
	 *
	 * @return void
	 */
	public function testACreatedTicketResolvesItsPolicyByTicketType(): void {
		$this->stored = ['ticketType' => 'complaint', 'status' => 'new'];

		$engine = $this->engine();
		$engine->expects($this->once())
			->method('resolvePolicyForObject')
			->with('complaint', 'ticket-1', $this->anything())
			->willReturn(null);

		$deferral = new RecordingDeferralService();
		$listener = new SlaObjectCreatedListener(
			$this->schemaMap(),
			new ServiceMapContainer(services: [SlaEngineServiceInterface::class => $engine], fallback: $this->container()),
			$this->appConfig(),
			$deferral,
			$this->createMock(LoggerInterface::class),
		);

		$listener->handle(new ObjectCreatedEvent($this->ticket($this->stored)));
		DeferredJobDrain::run($this, $deferral, $listener);
	}//end testACreatedTicketResolvesItsPolicyByTicketType()

	/**
	 * A listener whose engine keeps the targets as given, so a test reads
	 * only what the first answer changed.
	 *
	 * @return SlaObjectUpdatedListener
	 */
	private function firstResponseListener(): SlaObjectUpdatedListener {
		$engine = $this->getMockBuilder(SlaEngineService::class)
			->disableOriginalConstructor()
			->onlyMethods(['loadActivePolicies', 'executeEscalations', 'resolvePolicyForObject', 'evaluateTargets'])
			->getMock();
		$engine->method('loadActivePolicies')->willReturn([self::POLICY]);
		$engine->method('executeEscalations')->willReturn(['level' => 0, 'eventIds' => []]);
		$engine->method('evaluateTargets')->willReturnArgument(0);

		return new SlaObjectUpdatedListener(
			$this->schemaMap(),
			$this->container(engine: $engine),
			$this->appConfig(),
			new RecordingDeferralService(),
			$this->createMock(LoggerInterface::class),
		);
	}//end firstResponseListener()

	/**
	 * A ticket with the given firstResponseAt and SLA targets.
	 *
	 * @param string|null                     $answered The firstResponseAt, or null.
	 * @param array<int, array<string, mixed>> $targets  The SLA targets.
	 *
	 * @return array<string, mixed>
	 */
	private static function answeredTicket(?string $answered, array $targets): array {
		return [
			'ticketType' => 'request',
			'status' => 'in_progress',
			'firstResponseAt' => $answered,
			'slaStatus' => ['policyId' => 'policy-request', 'pausedAt' => null, 'targets' => $targets],
		];
	}//end answeredTicket()

	/**
	 * Run the deferred SLA re-evaluation of ticket-1 once.
	 *
	 * @param SlaObjectUpdatedListener $listener The listener.
	 *
	 * @return void
	 */
	private function reevaluateTicket(SlaObjectUpdatedListener $listener): void {
		$listener->runDeferredWork(['uuid' => 'ticket-1', 'schema' => 'schema-ticket', 'type' => 'request']);
	}//end reevaluateTicket()

	/**
	 * The first answer within the window meets the firstResponse target at
	 * the answer's moment, and leaves the resolution target alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
	 */
	public function testAFirstAnswerInTimeMeetsTheFirstResponseTarget(): void {
		$this->stored = self::answeredTicket(answered: '2026-12-02T11:30:00+00:00', targets: [
			['kind' => 'firstResponse', 'status' => 'on-track', 'startedAt' => '2026-12-02T09:00:00+00:00', 'dueAt' => '2026-12-02T13:00:00+00:00'],
			['kind' => 'resolution', 'status' => 'on-track', 'startedAt' => '2026-12-02T09:00:00+00:00', 'dueAt' => '2026-12-05T09:00:00+00:00'],
		]);

		$this->reevaluateTicket($this->firstResponseListener());

		$targets = $this->stored['slaStatus']['targets'];
		$this->assertSame('met', $targets[0]['status']);
		$this->assertSame('2026-12-02T11:30:00+00:00', $targets[0]['withAt'], 'met at the answer, not at the evaluation');
		$this->assertSame('on-track', $targets[1]['status'], 'the answer resolves nothing');
		$this->assertArrayNotHasKey('withAt', $targets[1]);
	}//end testAFirstAnswerInTimeMeetsTheFirstResponseTarget()

	/**
	 * An answer after the due moment meets nothing; the evaluation reports
	 * the target as it stands (breached once its window is used up).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
	 */
	public function testALateFirstAnswerMeetsNothing(): void {
		$this->stored = self::answeredTicket(answered: '2026-12-02T14:00:00+00:00', targets: [
			['kind' => 'firstResponse', 'status' => 'at-risk', 'startedAt' => '2026-12-02T09:00:00+00:00', 'dueAt' => '2026-12-02T13:00:00+00:00'],
		]);

		$this->reevaluateTicket($this->firstResponseListener());

		$this->assertSame('at-risk', $this->stored['slaStatus']['targets'][0]['status']);
		$this->assertArrayNotHasKey('withAt', $this->stored['slaStatus']['targets'][0]);
	}//end testALateFirstAnswerMeetsNothing()

	/**
	 * A target already met or breached keeps its outcome, and a ticket
	 * without an answer changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
	 */
	public function testADecidedTargetAndAnUnansweredTicketStayAsTheyAre(): void {
		$decided = [
			['kind' => 'firstResponse', 'status' => 'met', 'withAt' => '2026-12-02T10:00:00+00:00', 'dueAt' => '2026-12-02T13:00:00+00:00'],
			['kind' => 'firstResponse', 'status' => 'breached', 'dueAt' => '2026-12-02T13:00:00+00:00'],
		];
		$this->stored = self::answeredTicket(answered: '2026-12-02T11:30:00+00:00', targets: $decided);
		$this->reevaluateTicket($this->firstResponseListener());
		$this->assertSame($decided, $this->stored['slaStatus']['targets']);

		$open = [['kind' => 'firstResponse', 'status' => 'on-track', 'dueAt' => '2026-12-02T13:00:00+00:00']];
		$this->stored = self::answeredTicket(answered: null, targets: $open);
		$this->reevaluateTicket($this->firstResponseListener());
		$this->assertSame($open, $this->stored['slaStatus']['targets']);

		$this->stored = self::answeredTicket(answered: 'not a moment', targets: $open);
		$this->reevaluateTicket($this->firstResponseListener());
		$this->assertSame($open, $this->stored['slaStatus']['targets'], 'an unreadable answer moment meets nothing');
	}//end testADecidedTargetAndAnUnansweredTicketStayAsTheyAre()
}//end class
