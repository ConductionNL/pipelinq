<?php

/**
 * Unit tests for the Pipelinq WorklistService.
 *
 * Verifies the server-side "my work" union ports the client rules
 * verbatim: closed-stage lead exclusion, terminal request exclusion,
 * per-source overdue semantics, the overdue -> priority -> dueDate
 * comparator, the ?limit cap and the assignee scoping pushed into the
 * OpenRegister query.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-my-work-widget
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCA\Pipelinq\Service\WorklistService;
use OCA\Pipelinq\Service\Worklist\WorkScope;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests WorklistService union / exclusion / overdue / sort semantics and
 * the OpenRegister query shape (assignee filter + limits).
 */
class WorklistServiceTest extends TestCase {
	/**
	 * The fake ObjectService of the most recently built service — exposes
	 * the captured findAll() configs via its public $calls property.
	 *
	 * @var object|null
	 */
	private ?object $objectService = null;

	/**
	 * Captured TicketService::findByType() calls of the most recently built
	 * service, in call order: {ticketType, filters, limit}.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $ticketCalls = [];

	/**
	 * Build a service with deterministic config and a fake ObjectService.
	 *
	 * Request fixtures are keyed `ticket_schema:request`: requests are a
	 * subtype of the unified `ticket` schema, narrowed with a `ticketType`
	 * filter rather than read from a schema of their own.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $byCollection Per-collection fixture rows.
	 * @param bool $registerMissing Force the app-config `register` empty.
	 * @param bool $throwFromObjectService Force the fake to throw on findAll.
	 * @param WorkScope|null $workScope The scope resolver; default one where nobody manages a team.
	 *
	 * @return WorklistService
	 */
	private function buildService(
		array $byCollection = [],
		bool $registerMissing = false,
		bool $throwFromObjectService = false,
		?WorkScope $workScope = null,
	): WorklistService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = '') use ($registerMissing): string {
				if ($key === 'register') {
					return $registerMissing === true ? '' : 'register-1';
				}
				return $key;
			}
		);

		// Extends the ObjectService stub so the double satisfies the
		// ObjectServiceInterface type hint WorklistService now declares
		// (ADR-084). findAll() must repeat the parent signature verbatim —
		// PHP checks compatibility at class-load time, so a narrowed override
		// is a fatal, not a test failure.
		$this->objectService = new class($byCollection, $throwFromObjectService) extends ObjectService {
			/**
			 * Captured findAll() configs, in call order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $byCollection
			 */
			public function __construct(
				private array $byCollection,
				private bool $throwAlways,
			) {
			}

			/**
			 * Captured find() ids, in call order.
			 *
			 * @var array<int, int|string>
			 */
			public array $finds = [];

			/**
			 * When true, a findAll() that reads by `ids` throws.
			 *
			 * @var boolean
			 */
			public bool $failIdReads = false;

			/**
			 * Records the id; the record is never found.
			 *
			 * @param int|string                                            $id            The id.
			 * @param ObjectFindOptions|PublishedObjectFindOptions|null      $options       The options.
			 * @param boolean                                               $_rbac         Whether to enforce RBAC checks.
			 * @param boolean                                               $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return ObjectEntityInterface|null
			 */
			public function find(
				int|string $id,
				ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?ObjectEntityInterface {
				$this->finds[] = $id;
				return null;
			}

			/**
			 * @param array{filters?: array<string, mixed>, limit?: int} $config
			 * @param boolean                                           $_rbac         Whether to enforce RBAC checks.
			 * @param boolean                                           $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(
				array $config = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				$this->calls[] = $config;
				if ($this->throwAlways === true || ($this->failIdReads === true && isset($config['ids']) === true)) {
					throw new \RuntimeException('boom');
				}
				$filters = ($config['filters'] ?? []);
				$key = (string)($filters['schema'] ?? '');
				if (isset($filters['ticketType']) === true && is_array($filters['ticketType']) === true) {
					// One read of several subtypes: every subtype's fixtures, each row naming its subtype.
					$rows = [];
					foreach ($filters['ticketType'] as $ticketType) {
						foreach (($this->byCollection[$key . ':' . $ticketType] ?? []) as $row) {
							$rows[] = $row + ['ticketType' => $ticketType];
						}
					}
					return $rows;
				}
				if (isset($filters['ticketType']) === true) {
					$key .= ':' . (string)$filters['ticketType'];
				}
				return $this->byCollection[$key] ?? [];
			}
		};

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []): string {
				return vsprintf($text, $parameters);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				return str_replace('%n', (string)$count, ($count === 1 ? $singular : $plural));
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		// TicketService stub serving the `ticket_schema:<ticketType>` fixtures.
		// It records its calls so the pushed-down assignee filter and fetch cap
		// stay assertable, and mirrors the real resolver's fail-soft contract
		// (unconfigured register / OR failure -> empty row set, never a throw).
		$this->ticketCalls = [];
		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('getObjectService')->willReturn($this->objectService);
		$ticketService->method('getRegisterId')->willReturn($registerMissing === true ? '' : 'register-1');
		$ticketService->method('getSchemaId')->willReturn('ticket_schema');
		$ticketService->method('isConfigured')->willReturn($registerMissing === false);
		$ticketService->method('findByType')->willReturnCallback(
			function (string $ticketType, array $extraFilters = [], int $limit = 10000) use ($byCollection,
				$registerMissing,
				$throwFromObjectService
			): array {
				$this->ticketCalls[] = [
					'ticketType' => $ticketType,
					'filters' => $extraFilters,
					'limit' => $limit,
				];

				if ($registerMissing === true || $throwFromObjectService === true) {
					return [];
				}

				return $byCollection['ticket_schema:' . $ticketType] ?? [];
			}
		);

		return new WorklistService(
			appConfig: $appConfig,
			l10n: $l10n,
			logger: $logger,
			ticketService: $ticketService,
			workScope: $workScope ?? $this->workScope(),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}

	/**
	 * Every ticket read of the most recently built service, one entry per
	 * subtype `{ticketType, filters, limit}`: the findByType() calls, and each
	 * subtype of a one-query read of several (its limit per subtype).
	 *
	 * @return array<int, array<string, mixed>> The reads, in call order.
	 */
	private function ticketCalls(): array {
		$calls = $this->ticketCalls;
		foreach ($this->objectService->calls as $config) {
			$filters = ($config['filters'] ?? []);
			if (is_array($filters['ticketType'] ?? null) === false) {
				continue;
			}

			$types = $filters['ticketType'];
			unset($filters['register'], $filters['schema'], $filters['ticketType']);
			foreach ($types as $ticketType) {
				$calls[] = ['ticketType' => $ticketType, 'filters' => $filters, 'limit' => intdiv((int)$config['limit'], count($types))];
			}
		}

		return $calls;
	}//end ticketCalls()

	/**
	 * A scope resolver over one team manager group `leads` holding the given
	 * members, with `admin` as the only Nextcloud administrator.
	 *
	 * @param array<int, string> $members The UIDs in the `leads` group.
	 *
	 * @return WorkScope
	 */
	private function workScope(array $members = []): WorkScope {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$setting = '';
		if ($members !== []) {
			$setting = 'leads';
		}

		$appConfig->method('getValueString')->willReturn($setting);

		$users = array_map(
			function (string $uid): IUser {
				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			},
			$members
		);
		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getUsers')->willReturn($users);

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => $gid === 'leads' && in_array($uid, $members, true)
		);
		$groupManager->method('get')->willReturn($group);

		return new WorkScope(appConfig: $appConfig, groupManager: $groupManager);
	}

	/**
	 * The assignee filters of the lead queries the last built service ran.
	 *
	 * @return array<int, string|null> One assignee per lead query; null for a query without one.
	 */
	private function leadQueryAssignees(): array {
		$assignees = [];
		foreach ($this->objectService->calls as $config) {
			if (($config['filters']['schema'] ?? '') === 'lead_schema') {
				$assignees[] = $config['filters']['assignee'] ?? null;
			}
		}

		return $assignees;
	}

	/**
	 * The team scope reads the work of every member of the manager's team,
	 * and each member's tickets with that member as assignee (REQ-MW-180).
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testTeamScopeListsTheWorkOfEveryMember(): void {
		$service = $this->buildService(
			byCollection: ['lead_schema' => [['id' => 'lead-1', 'title' => 'Deal', 'stage' => 'New']]],
			workScope: $this->workScope(members: ['manager', 'bob', 'carol']),
		);

		$result = $service->getMine(userId: 'manager', scope: WorkScope::TEAM);

		$this->assertSame(expected: ['bob', 'carol', 'manager'], actual: $this->leadQueryAssignees());
		$ticketAssignees = array_values(array_unique(array_map(static fn (array $call): string => $call['filters']['assignee'], $this->ticketCalls())));
		$this->assertSame(expected: ['bob', 'carol', 'manager'], actual: $ticketAssignees);
		// The fake answers every query with the same lead, once per member.
		$this->assertSame(expected: 3, actual: $result['leadCount']);
	}

	/**
	 * A manager narrows the team to one member; a user outside the team is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testTeamScopeNarrowsToOneMember(): void {
		$service = $this->buildService(workScope: $this->workScope(members: ['manager', 'bob']));

		$service->getMine(userId: 'manager', scope: WorkScope::TEAM, member: 'bob');
		$this->assertSame(expected: ['bob'], actual: $this->leadQueryAssignees());

		$this->expectException(exception: InvalidArgumentException::class);
		$service->getMine(userId: 'manager', scope: WorkScope::TEAM, member: 'mallory');
	}

	/**
	 * An administrator's organisation scope asks for everyone's work: no assignee filter.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testOrganisationScopeDropsTheAssigneeFilter(): void {
		$service = $this->buildService();

		$service->getMine(userId: 'admin', scope: WorkScope::ORGANISATION);

		$this->assertSame(expected: [null], actual: $this->leadQueryAssignees());
		foreach ($this->ticketCalls() as $call) {
			$this->assertArrayNotHasKey(key: 'assignee', array: $call['filters']);
		}
	}

	/**
	 * A user in no manager group cannot ask for the team's work.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testAnAgentCannotAskForTheTeamScope(): void {
		$service = $this->buildService();

		$this->expectException(exception: InvalidArgumentException::class);
		$service->getMine(userId: 'alice', scope: WorkScope::TEAM);
	}

	/**
	 * ISO-8601 date string relative to now.
	 *
	 * @param string $modifier Date modifier (e.g. '-31 days').
	 *
	 * @return string
	 */
	private static function iso(string $modifier): string {
		return (new DateTimeImmutable($modifier))->format(DateTimeInterface::ATOM);
	}

	/**
	 * The union merges leads and requests into normalized rows with the
	 * documented shape, entity types and route names.
	 *
	 * @return void
	 */
	public function testMineUnionsLeadsAndRequestsIntoNormalizedRows(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				[
					'id' => 'lead-1',
					'title' => 'Big deal',
					'stage' => 'Proposal',
					'priority' => 'high',
					'expectedCloseDate' => self::iso('+5 days'),
				],
			],
			'ticket_schema:request' => [
				[
					'id' => 'req-1',
					'title' => 'Support question',
					'status' => 'in_progress',
					'priority' => 'low',
					'occurredAt' => self::iso('-2 days'),
				],
			],
		]);

		$result = $service->getMine(userId: 'alice');

		$this->assertSame(2, $result['total']);
		$this->assertSame(1, $result['leadCount']);
		$this->assertSame(1, $result['requestCount']);
		$this->assertCount(2, $result['items']);

		$lead = $result['items'][0];
		$this->assertSame('lead', $lead['entityType']);
		$this->assertSame('lead-1', $lead['id']);
		$this->assertSame('Big deal', $lead['title']);
		$this->assertSame('Proposal', $lead['stageOrStatus']);
		$this->assertSame('high', $lead['priority']);
		$this->assertFalse($lead['isOverdue']);
		$this->assertSame('LeadDetail', $lead['routeName']);
		$this->assertArrayNotHasKey('dueTimestamp', $lead);

		$request = $result['items'][1];
		$this->assertSame('request', $request['entityType']);
		$this->assertSame('req-1', $request['id']);
		// Status label mirrors the client STATUS_LABELS map (requestStatus.js:15-21).
		$this->assertSame('In progress', $request['stageOrStatus']);
		$this->assertFalse($request['isOverdue']);
		// unify-ticket-supertype: request-type tickets open on the single unified
		// detail page; the RequestDetail page was retired with its schema.
		$this->assertSame('TicketDetail', $request['routeName']);
	}

	/**
	 * Leads sitting in a stage flagged isClosed on any pipeline are
	 * excluded (MyWorkWidget.vue:76 + dashboardData.js getClosedStageNames).
	 *
	 * @return void
	 */
	public function testLeadsInClosedPipelineStagesAreExcluded(): void {
		$service = $this->buildService(byCollection: [
			'pipeline_schema' => [
				[
					'id' => 'pipe-1',
					'stages' => [
						['name' => 'Intake', 'isClosed' => false],
						['name' => 'Won', 'isClosed' => true],
						['name' => 'Lost', 'isClosed' => true],
					],
				],
			],
			'lead_schema' => [
				['id' => 'lead-open', 'title' => 'Open', 'stage' => 'Intake'],
				['id' => 'lead-won', 'title' => 'Won deal', 'stage' => 'Won'],
				['id' => 'lead-lost', 'title' => 'Lost deal', 'stage' => 'Lost'],
			],
		]);

		$result = $service->getMine(userId: 'alice');

		$this->assertSame(1, $result['total']);
		$this->assertSame('lead-open', $result['items'][0]['id']);
	}

	/**
	 * A lead is overdue when expectedCloseDate is strictly in the past;
	 * future or absent dates are not overdue (MyWorkWidget.vue:77,85).
	 *
	 * @return void
	 */
	public function testLeadOverdueWhenExpectedCloseDateInPast(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				['id' => 'past', 'title' => 'Past', 'expectedCloseDate' => self::iso('-1 day')],
				['id' => 'future', 'title' => 'Future', 'expectedCloseDate' => self::iso('+1 day')],
				['id' => 'none', 'title' => 'No date'],
			],
		]);

		$result = $service->getMine(userId: 'alice');
		$byId = [];
		foreach ($result['items'] as $item) {
			$byId[$item['id']] = $item;
		}

		$this->assertTrue($byId['past']['isOverdue']);
		$this->assertFalse($byId['future']['isOverdue']);
		$this->assertFalse($byId['none']['isOverdue']);
		$this->assertNull($byId['none']['dueDate']);
	}

	/**
	 * Requests in a terminal status (completed / rejected / converted)
	 * are excluded from the worklist (MyWorkWidget.vue:90).
	 *
	 * @return void
	 */
	public function testTerminalRequestsAreExcluded(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [
				['id' => 'r-new', 'title' => 'A', 'status' => 'new'],
				['id' => 'r-progress', 'title' => 'B', 'status' => 'in_progress'],
				['id' => 'r-completed', 'title' => 'C', 'status' => 'completed'],
				['id' => 'r-rejected', 'title' => 'D', 'status' => 'rejected'],
				['id' => 'r-converted', 'title' => 'E', 'status' => 'converted'],
			],
		]);

		$result = $service->getMine(userId: 'alice');

		$ids = array_column($result['items'], 'id');
		sort($ids);
		$this->assertSame(['r-new', 'r-progress'], $ids);
	}

	/**
	 * A request is overdue only when its occurredAt (the ticket-schema name of
	 * the request's requestedAt) is older than 30 days
	 * (MyWorkWidget.vue:99 — strictly greater than the 30-day window).
	 *
	 * @return void
	 */
	public function testRequestOverdueOnlyWhenOccurredAtOlderThanThirtyDays(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [
				['id' => 'old', 'title' => 'Old', 'status' => 'new', 'occurredAt' => self::iso('-31 days')],
				['id' => 'recent', 'title' => 'Recent', 'status' => 'new', 'occurredAt' => self::iso('-29 days')],
				['id' => 'undated', 'title' => 'Undated', 'status' => 'new'],
			],
		]);

		$result = $service->getMine(userId: 'alice');
		$byId = [];
		foreach ($result['items'] as $item) {
			$byId[$item['id']] = $item;
		}

		$this->assertTrue($byId['old']['isOverdue']);
		$this->assertFalse($byId['recent']['isOverdue']);
		$this->assertFalse($byId['undated']['isOverdue']);
	}

	/**
	 * Rows sort overdue first, then by priority (urgent > high > normal >
	 * low, unknown treated as normal), then by due date ascending with
	 * date-less rows last (MyWorkWidget.vue:103-112).
	 *
	 * @return void
	 */
	public function testSortsOverdueThenPriorityThenDueDate(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				[
					'id' => 'lead-normal-later',
					'title' => 'Normal later',
					'priority' => 'normal',
					'expectedCloseDate' => self::iso('+10 days'),
				],
				[
					'id' => 'lead-normal-sooner',
					'title' => 'Normal sooner',
					'priority' => 'normal',
					'expectedCloseDate' => self::iso('+2 days'),
				],
				[
					'id' => 'lead-unknown-priority-no-date',
					'title' => 'Unknown priority',
					'priority' => 'whatever',
				],
				[
					'id' => 'lead-overdue-normal',
					'title' => 'Overdue normal',
					'priority' => 'normal',
					'expectedCloseDate' => self::iso('-3 days'),
				],
				[
					'id' => 'lead-urgent-no-date',
					'title' => 'Urgent no date',
					'priority' => 'urgent',
				],
			],
			'ticket_schema:request' => [
				[
					'id' => 'req-overdue-urgent',
					'title' => 'Overdue urgent',
					'status' => 'new',
					'priority' => 'urgent',
					'occurredAt' => self::iso('-40 days'),
				],
				[
					'id' => 'req-low',
					'title' => 'Low prio',
					'status' => 'new',
					'priority' => 'low',
					'occurredAt' => self::iso('-1 day'),
				],
			],
		]);

		$result = $service->getMine(userId: 'alice');

		$this->assertSame(
			[
				// Overdue block first: urgent request before normal lead.
				'req-overdue-urgent',
				'lead-overdue-normal',
				// Non-overdue: urgent first (even without a due date) ...
				'lead-urgent-no-date',
				// ... then normal priority by due date ascending ...
				'lead-normal-sooner',
				'lead-normal-later',
				// ... unknown priority ranks as normal, date-less rows last ...
				'lead-unknown-priority-no-date',
				// ... and low priority sorts after normal despite having a date.
				'req-low',
			],
			array_column($result['items'], 'id')
		);
	}

	/**
	 * `limit` caps the returned rows while total / leadCount /
	 * requestCount keep reflecting the full union (widget top-5 vs the
	 * full MyWork page).
	 *
	 * @return void
	 */
	public function testLimitCapsItemsButCountsReflectFullUnion(): void {
		$leads = [];
		for ($i = 0; $i < 4; $i++) {
			$leads[] = [
				'id' => sprintf('lead-%d', $i),
				'title' => sprintf('Lead %d', $i),
				'expectedCloseDate' => self::iso(sprintf('+%d days', $i + 1)),
			];
		}

		$requests = [];
		for ($i = 0; $i < 3; $i++) {
			$requests[] = [
				'id' => sprintf('req-%d', $i),
				'title' => sprintf('Request %d', $i),
				'status' => 'new',
			];
		}

		$service = $this->buildService(byCollection: [
			'lead_schema' => $leads,
			'ticket_schema:request' => $requests,
		]);

		$result = $service->getMine(userId: 'alice', limit: 5);

		$this->assertCount(5, $result['items']);
		$this->assertSame(7, $result['total']);
		$this->assertSame(4, $result['leadCount']);
		$this->assertSame(3, $result['requestCount']);
	}

	/**
	 * Assignee scoping and fetch caps are pushed into the OpenRegister
	 * query: leads/requests filter on assignee with limit 200, pipelines
	 * are unscoped with limit 100 (mirrors dashboardData.js:126,160-175).
	 * Requests are queried on the unified ticket schema with a
	 * `ticketType: request` discriminator instead of on `request_schema`.
	 *
	 * @return void
	 */
	public function testAssigneeFilterAndLimitsPushedToOpenRegister(): void {
		$service = $this->buildService(byCollection: []);
		$service->getMine(userId: 'alice');

		// Leads + pipelines go straight to OpenRegister, and every ticket
		// subtype comes from ONE more read of the unified ticket schema.
		$calls = $this->objectService->calls;
		$this->assertCount(3, $calls);

		$byQueriedSchema = [];
		foreach ($calls as $call) {
			$byQueriedSchema[(string)$call['filters']['schema']] = $call;
		}

		$this->assertArrayNotHasKey('request_schema', $byQueriedSchema);

		$this->assertSame('alice', $byQueriedSchema['lead_schema']['filters']['assignee']);
		$this->assertSame(200, $byQueriedSchema['lead_schema']['limit']);
		$this->assertSame('register-1', $byQueriedSchema['lead_schema']['filters']['register']);

		$this->assertArrayNotHasKey('assignee', $byQueriedSchema['pipeline_schema']['filters']);
		$this->assertSame(100, $byQueriedSchema['pipeline_schema']['limit']);

		// The request query narrows the unified ticket schema on ticketType and
		// still pushes the assignee filter + the 200-row cap into OpenRegister.
		// Every ticket type is queried, each narrowed on ticketType, each
		// with the assignee filter + the 200-row cap (pipelinq review G1).
		$expected = [];
		foreach ([TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT, TicketService::TYPE_CONTACTMOMENT] as $type) {
			$expected[] = [
				'ticketType' => $type,
				'filters' => ['assignee' => 'alice'],
				'limit' => 200,
			];
		}

		$this->assertSame($expected, $this->ticketCalls());
	}

	/**
	 * An assigned complaint and contact moment are on the worklist; a resolved one is not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/detail-pages-read-at-a-glance/specs/my-work/spec.md
	 */
	public function testEveryAssignedTicketTypeIsWork(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:complaint' => [
				['id' => 'k1', 'ticketType' => 'complaint', 'title' => 'Late delivery', 'status' => 'new'],
				['id' => 'k2', 'ticketType' => 'complaint', 'title' => 'Done', 'status' => 'resolved'],
			],
			'ticket_schema:interaction' => [
				['id' => 'i1', 'ticketType' => 'interaction', 'title' => 'Call back', 'status' => 'in_progress'],
			],
		]);

		$result = $service->getMine(userId: 'alice');

		$byId = [];
		foreach ($result['items'] as $item) {
			$byId[$item['id']] = $item;
		}

		$this->assertSame(['k1', 'i1'], array_keys($byId));
		$this->assertSame('complaint', $byId['k1']['ticketType']);
		$this->assertSame('TicketDetail', $byId['i1']['routeName']);
	}

	/**
	 * Missing stage / priority / status fall back to the client defaults:
	 * stageOrStatus `-`, priority `normal`, unknown status echoed raw
	 * (MyWorkWidget.vue:82-83, requestStatus.js:89-91).
	 *
	 * @return void
	 */
	public function testDefaultsMirrorClientFallbacks(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				['id' => 'lead-min', 'title' => 'Minimal lead'],
			],
			'ticket_schema:request' => [
				['id' => 'req-odd', 'title' => 'Odd status', 'status' => 'somethingelse'],
			],
		]);

		$result = $service->getMine(userId: 'alice');
		$byId = [];
		foreach ($result['items'] as $item) {
			$byId[$item['id']] = $item;
		}

		$this->assertSame('-', $byId['lead-min']['stageOrStatus']);
		$this->assertSame('normal', $byId['lead-min']['priority']);
		$this->assertSame('somethingelse', $byId['req-odd']['stageOrStatus']);
		$this->assertSame('normal', $byId['req-odd']['priority']);
	}

	/**
	 * Unconfigured register yields an empty worklist without touching
	 * OpenRegister (graceful no-op, same posture as the client's missing
	 * objectTypeRegistry entries).
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterYieldsEmptyWorklist(): void {
		$service = $this->buildService(byCollection: [], registerMissing: true);

		$result = $service->getMine(userId: 'alice');

		$this->assertSame([], $result['items']);
		$this->assertSame(0, $result['total']);
		$this->assertSame(0, $result['leadCount']);
		$this->assertSame(0, $result['requestCount']);
		$this->assertSame([], $this->objectService->calls);
	}

	/**
	 * OpenRegister failures surface as RuntimeException so the controller
	 * maps them onto a 500 with a static message.
	 *
	 * @return void
	 */
	public function testThrowsRuntimeExceptionWhenOpenRegisterFails(): void {
		$service = $this->buildService(byCollection: [], throwFromObjectService: true);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Worklist query failed');
		$service->getMine(userId: 'alice');
	}

	/**
	 * My work's lists hold every kind of work: a ticket, a lead and a
	 * follow-up task, each sorted into its list and filtered by the lens.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testItemsMixTicketsLeadsAndTasksPerList(): void {
		$service = $this->buildService([
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'expectedCloseDate' => self::iso('-1 day'), 'stage' => 'Offerte']],
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'in_progress', 'slaDeadline' => self::iso('-1 day')],
				['id' => 't2', 'title' => 'Klaar', 'ticketType' => 'request', 'status' => 'resolved'],
				['id' => 't3', 'title' => 'Geluidsoverlast', 'ticketType' => 'request', 'status' => 'awaiting_customer'],
			],
			'task_schema' => [['id' => 'k1', 'subject' => 'Terugbellen', 'deadline' => self::iso('+3 days'), 'status' => 'open']],
		]);

		$today = $service->items(userId: 'pieter', view: ['bucket' => 'answer-today']);
		self::assertSame(['l1', 't1'], array_column($today['items'], 'id'));
		self::assertSame(['lead', 'request'], array_column($today['items'], 'kind'));

		self::assertSame(expected: ['k1'], actual: array_column($service->items(userId: 'pieter', view: ['bucket' => 'waiting-on-me'])['items'], 'id'));
		self::assertSame(expected: 'Terugbellen', actual: $service->items(userId: 'pieter', view: ['bucket' => 'waiting-on-me'])['items'][0]['title']);
		$waiting = $service->items(userId: 'pieter', view: ['bucket' => 'waiting-on-customer']);
		self::assertSame(expected: ['t3'], actual: array_column($waiting['items'], 'id'));
		self::assertSame(expected: ['t1', 't3'], actual: array_column($service->items(userId: 'pieter', view: ['lens' => 'tickets'])['items'], 'id'));
	}//end testItemsMixTicketsLeadsAndTasksPerList()

	/**
	 * `bucket=grouped` answers every item plus My work's three lists, each equal
	 * to the list read for that bucket alone, from one read of the work and one
	 * client-name query.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testGroupedItemsAnswerTheThreeListsFromOneRead(): void {
		$collections = [
			'lead_schema' => [
				['id' => 'l1', 'title' => 'Catering', 'client' => 'c1', 'expectedCloseDate' => self::iso(modifier: '-1 day'), 'stage' => 'Offerte'],
			],
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'in_progress', 'slaDeadline' => self::iso(modifier: '-1 day')],
				['id' => 't3', 'title' => 'Geluidsoverlast', 'ticketType' => 'request', 'status' => 'awaiting_customer', 'client' => 'c1'],
			],
			'task_schema' => [['id' => 'k1', 'subject' => 'Terugbellen', 'deadline' => self::iso(modifier: '+3 days'), 'status' => 'open']],
			'client_schema' => [['uuid' => 'c1', 'name' => 'Bakkerij De Graaf']],
		];
		$service = $this->buildService(byCollection: $collections);

		$grouped = $service->items(userId: 'pieter', view: ['bucket' => 'grouped']);

		self::assertSame(expected: ['l1', 't1', 'k1', 't3'], actual: array_column($grouped['items'], 'id'));
		self::assertSame(expected: ['answer-today', 'waiting-on-me', 'waiting-on-customer'], actual: array_keys($grouped['buckets']));
		self::assertSame(expected: ['l1', 't1'], actual: array_column($grouped['buckets']['answer-today'], 'id'));
		self::assertSame(expected: ['k1'], actual: array_column($grouped['buckets']['waiting-on-me'], 'id'));
		self::assertSame(expected: ['t3'], actual: array_column($grouped['buckets']['waiting-on-customer'], 'id'));
		self::assertSame(expected: 'Bakkerij De Graaf', actual: $grouped['buckets']['waiting-on-customer'][0]['clientName']);
		$byIds = array_values(array_filter($this->objectService->calls, static fn (array $config): bool => isset($config['ids'])));
		self::assertCount(expectedCount: 1, haystack: $byIds);

		$one = $this->buildService(byCollection: $collections);
		foreach (['answer-today', 'waiting-on-me', 'waiting-on-customer'] as $bucket) {
			$alone = $one->items(userId: 'pieter', view: ['bucket' => $bucket])['items'];
			self::assertSame(expected: array_column($alone, 'id'), actual: array_column($grouped['buckets'][$bucket], 'id'), message: $bucket);
		}

		self::assertArrayNotHasKey(key: 'buckets', array: $one->items(userId: 'pieter', view: ['bucket' => 'answer-today']));
	}//end testGroupedItemsAnswerTheThreeListsFromOneRead()

	/**
	 * The grouped read also answers the week figures of its scope under
	 * `week`, equal to the week-stats read, so My work's tiles need no
	 * request of their own; a list of one bucket carries none.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090
	 *
	 * @return void
	 */
	public function testGroupedItemsCarryTheWeekFigures(): void {
		$answered = [
			'status' => 'resolved',
			'occurredAt' => self::iso(modifier: 'now'),
			'resolvedAt' => self::iso(modifier: 'now'),
			'slaDeadline' => self::iso(modifier: '+1 day'),
		];
		$collections = [
			'ticket_schema:request' => [
				$answered + ['id' => 'r1', 'title' => 'Afvalpas'],
				['id' => 't1', 'title' => 'Paspoort', 'status' => 'in_progress'],
			],
			'ticket_schema:interaction' => [['id' => 'i1', 'status' => 'converted', 'resolvedAt' => self::iso(modifier: 'now')]],
		];

		$service = $this->buildService(byCollection: $collections);
		$grouped = $service->items(userId: 'pieter', view: ['bucket' => 'grouped']);

		self::assertSame(expected: 1, actual: $grouped['week']['answered']);
		self::assertSame(expected: 1, actual: $grouped['week']['converted']);
		self::assertSame(expected: 'mine', actual: $grouped['week']['scope']);
		$alone = $this->buildService(byCollection: $collections)->getWeekStats(userId: 'pieter');
		self::assertSame(expected: $alone, actual: $grouped['week']);
		self::assertArrayNotHasKey(
			key: 'week',
			array: $service->items(userId: 'pieter', view: ['bucket' => 'answer-today'])
		);
	}//end testGroupedItemsCarryTheWeekFigures()

	/**
	 * The grouped read also answers the header sentence under `text`, equal
	 * to the summary read: from its own items for the user's own open work,
	 * and from a read of its own when the page is filtered, so the sentence
	 * never follows the filter. A list of one bucket carries none.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testGroupedItemsCarryTheHeaderSentence(): void {
		$collections = [
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'priority' => 'normal', 'expectedCloseDate' => self::iso(modifier: '+9 days')]],
			'ticket_schema:request' => [
				[
					'id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'priority' => 'urgent',
					'status' => 'in_progress', 'slaDeadline' => self::iso(modifier: '-1 day'),
				],
				[
					'id' => 't2', 'title' => 'Straatfeest', 'ticketType' => 'request', 'priority' => 'normal',
					'status' => 'new', 'slaDeadline' => self::iso(modifier: '+2 days'),
				],
			],
		];
		$expected = 'three items are with you: two tickets and one lead; one must be answered today';

		$service = $this->buildService(byCollection: $collections);
		self::assertSame(expected: $expected, actual: $service->items(userId: 'pieter', view: ['bucket' => 'grouped', 'sort' => 'newest'])['text']);
		self::assertSame(expected: $expected, actual: $service->items(userId: 'pieter', view: ['bucket' => 'grouped', 'lens' => 'tickets'])['text']);
		self::assertSame(expected: $expected, actual: $service->items(userId: 'pieter', view: ['bucket' => 'grouped', 'priority' => 'urgent'])['text']);
		self::assertSame(expected: $expected, actual: $service->summary(userId: 'pieter'));
		self::assertArrayNotHasKey(
			key: 'text',
			array: $service->items(userId: 'pieter', view: ['bucket' => 'answer-today'])
		);
	}//end testGroupedItemsCarryTheHeaderSentence()

	/**
	 * A grouped read of the user's own open work writes the sentence from the
	 * items it already read: one read of the leads, not two.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testTheHeaderSentenceOfTheOwnWorkReadsNothingMore(): void {
		$this->buildService(byCollection: [
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'expectedCloseDate' => self::iso(modifier: '+9 days')]],
		])->items(userId: 'pieter', view: ['bucket' => 'grouped']);
		$leadReads = array_filter(
			$this->objectService->calls,
			static fn (array $config): bool => ($config['filters']['schema'] ?? '') === 'lead_schema'
		);

		self::assertCount(expectedCount: 1, haystack: $leadReads);
	}//end testTheHeaderSentenceOfTheOwnWorkReadsNothingMore()

	/**
	 * The header sentence counts the work by kind and what is due today.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testSummaryCountsTheWorkByKind(): void {
		$service = $this->buildService([
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'expectedCloseDate' => self::iso('+9 days')]],
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'in_progress', 'slaDeadline' => self::iso('-1 day')],
				['id' => 't2', 'title' => 'Straatfeest', 'ticketType' => 'request', 'status' => 'new', 'slaDeadline' => self::iso('+2 days')],
			],
		]);

		self::assertSame('three items are with you: two tickets and one lead; one must be answered today', $service->summary(userId: 'pieter'));
		self::assertSame('Nothing is with you right now', $this->buildService([])->summary(userId: 'pieter'));
	}//end testSummaryCountsTheWorkByKind()

	/**
	 * Three kinds are listed with commas and a final "and"; nothing due today adds no clause.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testSummaryListsThreeKinds(): void {
		$service = $this->buildService([
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'expectedCloseDate' => self::iso('+9 days')]],
			'ticket_schema:request' => [['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'slaDeadline' => self::iso('+5 days')]],
			'task_schema' => [
				['id' => 'k1', 'subject' => 'Terugbellen', 'deadline' => self::iso('+3 days'), 'status' => 'open'],
				['id' => 'k2', 'subject' => 'Mailen', 'deadline' => self::iso('+4 days'), 'status' => 'open'],
			],
		]);

		self::assertSame('four items are with you: one ticket, one lead and two follow-ups', $service->summary(userId: 'pieter'));
	}//end testSummaryListsThreeKinds()

	/**
	 * Above twenty the count stays in digits.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testSummaryWritesCountsAboveTwentyInDigits(): void {
		$tickets = [];
		for ($index = 0; $index < 21; $index++) {
			$tickets[] = ['id' => 't' . $index, 'title' => 'T' . $index, 'ticketType' => 'request', 'status' => 'new'];
		}

		self::assertSame(
			'21 items are with you: 21 tickets',
			$this->buildService(['ticket_schema:request' => $tickets])->summary(userId: 'pieter')
		);
	}//end testSummaryWritesCountsAboveTwentyInDigits()

	/**
	 * The week figures read every work ticket type of the user, scoped to the
	 * assignee, and count this week's answers (REQ-MW-090).
	 *
	 * @return void
	 */
	public function testWeekStatsCountTheUsersAnswersOfThisWeek(): void {
		$answered = [
			'status' => 'resolved',
			'occurredAt' => self::iso('now'),
			'resolvedAt' => self::iso('now'),
			'slaDeadline' => self::iso('+1 day'),
		];
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [$answered, ['status' => 'in_progress']],
			'ticket_schema:complaint' => [$answered + ['priority' => 'high']],
			'ticket_schema:interaction' => [['status' => 'converted', 'resolvedAt' => self::iso('now')]],
		]);

		$stats = $service->getWeekStats(userId: 'pieter');

		$this->assertSame(2, $stats['answered']);
		$this->assertSame(2, $stats['answeredToday']);
		$this->assertSame(100, $stats['withinDeadline']);
		$this->assertSame(0.0, $stats['averageAnswerDays']);
		$this->assertSame(1, $stats['converted']);
		$this->assertSame('mine', $stats['scope']);
		$this->assertSame(
			['request', 'complaint', 'interaction', 'melding'],
			array_column($this->ticketCalls(), 'ticketType')
		);
		foreach ($this->ticketCalls() as $call) {
			$this->assertSame(['assignee' => 'pieter'], $call['filters']);
		}
	}//end testWeekStatsCountTheUsersAnswersOfThisWeek()

	/**
	 * The priority and pipeline filters narrow the items: only urgent and
	 * high work is listed, and a pipeline drops the other pipeline's leads
	 * while tickets and follow-ups stay.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-priority-and-pipeline-filters-req-mw-200
	 *
	 * @return void
	 */
	public function testItemsHonourThePriorityAndPipelineFilters(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [
				['id' => 'l1', 'title' => 'Catering', 'priority' => 'urgent', 'pipeline' => 'sales', 'stage' => 'Offerte'],
				['id' => 'l2', 'title' => 'Beurs', 'priority' => 'low', 'pipeline' => 'events', 'stage' => 'Offerte'],
			],
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'in_progress', 'priority' => 'high'],
			],
			'task_schema' => [['id' => 'k1', 'subject' => 'Terugbellen', 'status' => 'open']],
		]);

		$ids = static fn (array $result): array => array_column($result['items'], 'id');

		$urgentHigh = $ids($service->items(userId: 'pieter', view: ['priority' => 'urgent,high', 'sort' => 'newest']));
		sort($urgentHigh);
		self::assertSame(expected: ['l1', 't1'], actual: $urgentHigh);

		$sales = $ids($service->items(userId: 'pieter', view: ['pipeline' => 'sales']));
		sort($sales);
		self::assertSame(expected: ['k1', 'l1', 't1'], actual: $sales);
	}//end testItemsHonourThePriorityAndPipelineFilters()

	/**
	 * The team scope of the items reads each member's leads, tickets and
	 * follow-ups (a follow-up names its assignee `assigneeUserId`).
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testItemsInTheTeamScopeReadEveryMember(): void {
		$service = $this->buildService(workScope: $this->workScope(members: ['manager', 'bob']));

		$service->items(userId: 'manager', view: ['scope' => 'team']);

		$this->assertSame(expected: ['bob', 'manager'], actual: $this->leadQueryAssignees());
		$taskAssignees = [];
		foreach ($this->objectService->calls as $config) {
			if (($config['filters']['schema'] ?? '') === 'task_schema') {
				$taskAssignees[] = $config['filters']['assigneeUserId'];
			}
		}

		$this->assertSame(expected: ['bob', 'manager'], actual: $taskAssignees);
	}//end testItemsInTheTeamScopeReadEveryMember()

	/**
	 * The organisation scope of the items asks for every follow-up, not only one assignee's.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testItemsInTheOrganisationScopeDropTheAssignee(): void {
		$service = $this->buildService();

		$service->items(userId: 'admin', view: ['scope' => 'organisation']);

		foreach ($this->objectService->calls as $config) {
			$this->assertArrayNotHasKey(key: 'assignee', array: $config['filters']);
			$this->assertArrayNotHasKey(key: 'assigneeUserId', array: $config['filters']);
		}
	}//end testItemsInTheOrganisationScopeDropTheAssignee()

	/**
	 * The week figures of the team scope count the tickets of every member.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testWeekStatsInTheTeamScopeReadEveryMember(): void {
		$service = $this->buildService(workScope: $this->workScope(members: ['manager', 'bob']));

		$stats = $service->getWeekStats(userId: 'manager', scope: 'team');

		$assignees = array_values(array_unique(array_map(static fn (array $call): string => $call['filters']['assignee'], $this->ticketCalls())));
		$this->assertSame(expected: ['bob', 'manager'], actual: $assignees);
		$this->assertSame(expected: 'team', actual: $stats['scope']);
	}//end testWeekStatsInTheTeamScopeReadEveryMember()

	/**
	 * A scope the user may not choose is refused before anything is read.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-role-based-content-req-mw-180
	 *
	 * @return void
	 */
	public function testWeekStatsRefuseAnotherScope(): void {
		$service = $this->buildService();

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown scope');
		try {
			$service->getWeekStats(userId: 'pieter', scope: 'team');
		} finally {
			$this->assertSame([], $this->ticketCalls());
		}
	}//end testWeekStatsRefuseAnotherScope()

	/**
	 * A caller that shows no client asks for none: no client query is made
	 * and the items carry no clientName (My work's Recent activity).
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 *
	 * @return void
	 */
	public function testItemsWithoutClientNamesMakeNoClientQuery(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c2']],
			'client_schema' => [['uuid' => 'c2', 'name' => 'Café De Kroon']],
		]);

		$items = $service->items(userId: 'pieter', view: ['clientNames' => false])['items'];

		self::assertSame(expected: ['t1'], actual: array_column($items, 'id'));
		self::assertArrayNotHasKey(key: 'clientName', array: $items[0]);
		self::assertSame(
			expected: [],
			actual: array_values(array_filter($this->objectService->calls, static fn (array $config): bool => isset($config['ids'])))
		);
	}//end testItemsWithoutClientNamesMakeNoClientQuery()

	/**
	 * A lens reads only the kinds it keeps: the tickets lens reads no leads,
	 * pipelines or tasks; the leads lens no tickets or tasks; the tasks lens
	 * no tickets, leads or pipelines. The listed items stay the same.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testALensReadsOnlyTheKindsItKeeps(): void {
		$fixtures = [
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'expectedCloseDate' => self::iso('+9 days')]],
			'ticket_schema:request' => [['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new']],
			'task_schema' => [['id' => 'k1', 'subject' => 'Terugbellen', 'deadline' => self::iso('+3 days'), 'status' => 'open']],
		];
		$expected = ['tickets' => ['t1'], 'leads' => ['l1'], 'tasks' => ['k1']];
		$schemasRead = [
			'tickets' => ['ticket_schema'],
			'leads' => ['pipeline_schema', 'lead_schema'],
			'tasks' => ['task_schema'],
		];

		foreach ($expected as $lens => $ids) {
			$service = $this->buildService(byCollection: $fixtures);
			$items = $service->items(userId: 'pieter', view: ['lens' => $lens, 'clientNames' => false])['items'];

			self::assertSame(expected: $ids, actual: array_column($items, 'id'), message: $lens);
			$schemas = array_values(array_unique(array_map(static fn (array $config): string => (string)($config['filters']['schema'] ?? ''), $this->objectService->calls)));
			self::assertSame(expected: $schemasRead[$lens], actual: $schemas, message: $lens);
		}

		$this->buildService(byCollection: $fixtures)->items(userId: 'pieter', view: ['lens' => 'all', 'clientNames' => false]);
		$schemas = array_map(static fn (array $config): string => (string)($config['filters']['schema'] ?? ''), $this->objectService->calls);
		self::assertEqualsCanonicalizing(expected: ['pipeline_schema', 'lead_schema', 'ticket_schema', 'task_schema'], actual: array_values(array_unique($schemas)));
	}//end testALensReadsOnlyTheKindsItKeeps()

	/**
	 * The header sentence names no client, so it reads no client names.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testSummaryMakesNoClientQuery(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c2']],
			'client_schema' => [['uuid' => 'c2', 'name' => 'Café De Kroon']],
		]);

		self::assertSame(expected: 'one item is with you: one ticket', actual: $service->summary(userId: 'pieter'));
		self::assertSame(
			expected: [],
			actual: array_values(array_filter($this->objectService->calls, static fn (array $config): bool => isset($config['ids'])))
		);
	}//end testSummaryMakesNoClientQuery()

	/**
	 * The client names of the items come from ONE query by their ids, not one
	 * read per client (ADR-124: an API answers within 100 ms).
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testItemsReadTheirClientNamesInOneQuery(): void {
		$service = $this->buildService(byCollection: [
			'lead_schema' => [['id' => 'l1', 'title' => 'Catering', 'client' => 'c1', 'expectedCloseDate' => self::iso(modifier: '+9 days')]],
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c2'],
				['id' => 't2', 'title' => 'Straatfeest', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c1'],
			],
			'client_schema' => [['uuid' => 'c1', 'name' => 'Bakkerij De Graaf'], ['uuid' => 'c2', 'name' => 'Café De Kroon']],
		]);

		$items = $service->items(userId: 'pieter')['items'];

		self::assertSame(
			expected: ['l1' => 'Bakkerij De Graaf', 't1' => 'Café De Kroon', 't2' => 'Bakkerij De Graaf'],
			actual: array_column($items, 'clientName', 'id')
		);
		$byIds = array_values(array_filter($this->objectService->calls, static fn (array $config): bool => isset($config['ids'])));
		self::assertCount(expectedCount: 1, haystack: $byIds);
		self::assertSame(expected: ['c1', 'c2'], actual: $byIds[0]['ids']);
		self::assertSame(expected: 'client_schema', actual: $byIds[0]['filters']['schema']);
		self::assertSame(expected: [], actual: $this->objectService->finds);
	}//end testItemsReadTheirClientNamesInOneQuery()

	/**
	 * A client the query does not return (deleted, or not readable) has no
	 * name, and is not looked up again one by one.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testAClientTheQueryDoesNotReturnHasNoName(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'client' => 'gone'],
				['id' => 't2', 'title' => 'Straatfeest', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c1'],
				['id' => 't3', 'title' => 'Zonder klant', 'ticketType' => 'request', 'status' => 'new'],
			],
			'client_schema' => [['uuid' => 'c1', 'name' => 'Bakkerij De Graaf']],
		]);

		$items = $service->items(userId: 'pieter')['items'];

		self::assertSame(
			expected: ['t1' => '', 't2' => 'Bakkerij De Graaf', 't3' => ''],
			actual: array_column($items, 'clientName', 'id')
		);
		self::assertSame(expected: [], actual: $this->objectService->finds);
	}//end testAClientTheQueryDoesNotReturnHasNoName()

	/**
	 * When the query by ids fails, each client is read on its own and the
	 * worklist still answers.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testAFailedClientQueryReadsEachClientOnItsOwn(): void {
		$service = $this->buildService(byCollection: [
			'ticket_schema:request' => [
				['id' => 't1', 'title' => 'Afvalpas', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c1'],
				['id' => 't2', 'title' => 'Straatfeest', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c1'],
				['id' => 't3', 'title' => 'Geluid', 'ticketType' => 'request', 'status' => 'new', 'client' => 'c2'],
			],
		]);
		$this->objectService->failIdReads = true;

		$items = $service->items(userId: 'pieter')['items'];

		self::assertCount(expectedCount: 3, haystack: $items);
		self::assertSame(expected: ['c1', 'c2'], actual: $this->objectService->finds);
	}//end testAFailedClientQueryReadsEachClientOnItsOwn()
	/**
	 * Call a private helper of the service.
	 *
	 * @param WorklistService $service The service.
	 * @param string          $name    The method.
	 * @param array           $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function callPrivate(WorklistService $service, string $name, array $args): mixed {
		return (new \ReflectionMethod($service, $name))->invokeArgs($service, $args);
	}//end callPrivate()

	/**
	 * Due-date ordering: two unparseable dates keep their order, a row with a date sorts
	 * before one without, and an unparseable string has no timestamp.
	 *
	 * @return void
	 */
	public function testDueDateOrderingEdgeCases(): void {
		$service = $this->buildService();
		$dated   = ['dueDate' => '2026-01-01', 'dueTimestamp' => 5];
		$compare = fn (array $a, array $b): int => $this->callPrivate(service: $service, name: 'compareDueDates', args: ['a' => $a, 'b' => $b]);

		self::assertSame(expected: 0, actual: $compare(['dueDate' => 'x', 'dueTimestamp' => null], $dated));
		self::assertSame(expected: 1, actual: $compare(['dueDate' => ''], $dated));
		self::assertSame(expected: -1, actual: $compare($dated, ['dueDate' => null]));
		self::assertNull(actual: $this->callPrivate(service: $service, name: 'toTimestamp', args: ['value' => 'not a date']));
		self::assertNull(actual: $this->callPrivate(service: $service, name: 'toTimestamp', args: ['value' => null]));
	}//end testDueDateOrderingEdgeCases()

	/**
	 * Closed stage names skip pipelines without a stage list and stages that are not records.
	 *
	 * @return void
	 */
	public function testClosedStageNamesSkipMalformedPipelinesAndStages(): void {
		$names = $this->callPrivate(
			service: $this->buildService(),
			name: 'getClosedStageNames',
			args: ['pipelines' => [
				['stages' => 'nope'],
				['title' => 'no stages'],
				['stages' => ['loose', ['name' => 'Won', 'isClosed' => true], ['name' => 'Open', 'isClosed' => false]]],
				['stages' => [['name' => 'Won', 'isClosed' => 1], ['name' => 'Lost', 'isClosed' => true]]],
			]]
		);

		self::assertSame(expected: ['Won', 'Lost'], actual: $names);
	}//end testClosedStageNamesSkipMalformedPipelinesAndStages()
}
