<?php

/**
 * Unit tests for RecentActivityService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\MyWork
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\MyWork;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\WorklistService;
use OCA\Pipelinq\Service\MyWork\ActivityTrail;
use OCA\Pipelinq\Service\MyWork\RecentActivityService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The latest audit-trail entries of the user's assigned work, newest first.
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
 */
#[CoversClass(RecentActivityService::class)]
#[CoversClass(ActivityTrail::class)]
class RecentActivityServiceTest extends TestCase {

	/**
	 * A work item as the worklist answers it.
	 *
	 * @param string $uuid    The object uuid.
	 * @param string $kind    The kind.
	 * @param string $title   The title.
	 * @param string $updated When the object last changed.
	 *
	 * @return array<string, mixed> The item.
	 */
	private static function item(string $uuid, string $kind, string $title, string $updated): array {
		$routeName = 'TicketDetail';
		if ($kind === 'lead') {
			$routeName = 'LeadDetail';
		}

		return [
			'kind'      => $kind,
			'id'        => $uuid,
			'title'     => $title,
			'routeName' => $routeName,
			'record'    => ['id' => $uuid, '@self' => ['id' => $uuid, 'updated' => $updated]],
		];
	}//end item()

	/**
	 * A service over the given items and audit trails.
	 *
	 * @param array<int, array<string, mixed>> $items  The user's work items.
	 * @param array<string, mixed>             $trails The audit-trail rows per uuid; a RuntimeException value throws.
	 * @param array<int, string>               $read   Collects the uuids whose trail was read.
	 *
	 * @return RecentActivityService The service.
	 */
	private function service(array $items, array $trails, array &$read=[]): RecentActivityService {
		$worklist = $this->createMock(originalClassName: WorklistService::class);
		$worklist->expects($this->once())->method('items')->with('daan', ['clientNames' => false])->willReturn(['items' => $items, 'total' => count($items)]);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('getLogs')->willReturnCallback(
			static function (string $uuid) use ($trails, &$read): array {
				$read[] = $uuid;
				$trail = ($trails[$uuid] ?? []);
				if ($trail instanceof RuntimeException) {
					throw $trail;
				}

				return $trail;
			}
		);

		return new RecentActivityService(
			worklist: $worklist,
			objectService: $objects,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * A colleague's status change two hours ago lists the ticket, who did it and what changed.
	 *
	 * @return void
	 */
	public function testAStatusChangeOnMyTicket(): void {
		$entries = $this->service(
			items: [self::item(uuid: 't1', kind: 'request', title: 'Parking permit', updated: '2026-11-21T07:00:00+00:00')],
			trails: [
				't1' => [
					[
						'uuid'     => 'a1',
						'action'   => 'update',
						'user'     => 'sanne',
						'userName' => 'Sanne de Vries',
						'created'  => '2026-11-21T07:00:00+00:00',
						'changed'  => ['status' => ['old' => 'new', 'new' => 'in_progress'], '@self' => []],
					],
				],
			]
		)->forUser(userId: 'daan');

		$this->assertSame(
			expected: [
				[
					'id'        => 'a1',
					'action'    => 'update',
					'changes'   => 'status',
					'user'      => 'sanne',
					'userName'  => 'Sanne de Vries',
					'created'   => '2026-11-21T07:00:00+00:00',
					'title'     => 'Parking permit',
					'kind'      => 'request',
					'routeName' => 'TicketDetail',
					'recordId'  => 't1',
				],
			],
			actual: $entries
		);
	}//end testAStatusChangeOnMyTicket()

	/**
	 * A create row names every stored field; the entry shows no field line for it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	public function testACreateRowListsNoFields(): void {
		$entries = $this->service(
			items: [self::item(uuid: 'l1', kind: 'lead', title: 'Implementatie ERP', updated: '2026-11-30T14:00:00+00:00')],
			trails: [
				'l1' => [
					[
						'uuid'    => 'a1',
						'action'  => 'create',
						'created' => '2026-11-30T14:00:00+00:00',
						'changed' => ['id' => ['new' => 'l1'], 'title' => ['new' => 'Implementatie ERP'], 'value' => ['new' => 5000]],
					],
				],
			]
		)->forUser(userId: 'daan');

		$this->assertCount(expectedCount: 1, haystack: $entries);
		$this->assertSame(expected: 'create', actual: $entries[0]['action']);
		$this->assertSame(expected: '', actual: $entries[0]['changes']);
	}//end testACreateRowListsNoFields()

	/**
	 * An update row that carries every field, most of them null to null, names
	 * only the fields whose value changed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	public function testAnUpdateRowNamesOnlyTheFieldsThatChanged(): void {
		$entries = $this->service(
			items: [self::item(uuid: 't9', kind: 'request', title: 'Openingstijden stadhuis', updated: '2026-12-07T12:00:00+00:00')],
			trails: [
				't9' => [
					[
						'uuid'    => 'a9',
						'action'  => 'update',
						'created' => '2026-12-07T12:00:00+00:00',
						'changed' => [
							'status'      => ['old' => 'new', 'new' => 'closed'],
							'agent_skill' => ['old' => null, 'new' => null],
							'answered_at' => ['old' => null, 'new' => null],
							'title'       => ['old' => 'Openingstijden stadhuis', 'new' => 'Openingstijden stadhuis'],
							'priority'    => ['new' => 'high'],
						],
					],
				],
			]
		)->forUser(userId: 'daan');

		$this->assertSame(expected: 'status, priority', actual: $entries[0]['changes']);
	}//end testAnUpdateRowNamesOnlyTheFieldsThatChanged()

	/**
	 * Opening an item is logged as a read row; it is no change and is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	public function testAReadRowIsNoActivity(): void {
		$entries = $this->service(
			items: [self::item(uuid: 't1', kind: 'request', title: 'Parking permit', updated: '2026-11-21T07:00:00+00:00')],
			trails: [
				't1' => [
					['uuid' => 'a2', 'action' => 'read', 'created' => '2026-11-21T09:00:00+00:00'],
					['uuid' => 'a1', 'action' => 'update', 'created' => '2026-11-21T07:00:00+00:00', 'changed' => ['status' => ['new' => 'closed']]],
				],
			]
		)->forUser(userId: 'daan');

		$this->assertSame(expected: ['a1'], actual: array_column($entries, 'id'));
	}//end testAReadRowIsNoActivity()

	/**
	 * Entries of several items come newest first, compared as moments, not as text.
	 *
	 * @return void
	 */
	public function testNewestFirstAcrossItems(): void {
		$entries = $this->service(
			items: [
				self::item(uuid: 't1', kind: 'request', title: 'Parking permit', updated: '2026-11-20T10:00:00+00:00'),
				self::item(uuid: 'l1', kind: 'lead', title: 'Solar panels', updated: '2026-11-21T08:00:00+00:00'),
			],
			trails: [
				't1' => [['uuid' => 'a1', 'action' => 'create', 'created' => '2026-11-20T10:00:00+00:00']],
				// 09:30 at +02:00 is 07:30 UTC, after 07:00 UTC but before it as text.
				'l1' => [
					['uuid' => 'a2', 'action' => 'update', 'created' => '2026-11-21T07:00:00+00:00'],
					['uuid' => 'a3', 'action' => 'update', 'created' => '2026-11-21T09:30:00+02:00'],
				],
			]
		)->forUser(userId: 'daan');

		$this->assertSame(expected: ['a3', 'a2', 'a1'], actual: array_column($entries, 'id'));
		$this->assertSame(expected: 'LeadDetail', actual: $entries[0]['routeName']);
	}//end testNewestFirstAcrossItems()

	/**
	 * At most ten entries, and only the twenty most recently changed items are read.
	 *
	 * @return void
	 */
	public function testTenEntriesFromTheTwentyLatestItems(): void {
		$items = [];
		$trails = [];
		for ($n = 1; $n <= 25; $n++) {
			$uuid = sprintf('t%02d', $n);
			$moment = sprintf('2026-11-%02dT09:00:00+00:00', $n);
			$items[] = self::item(uuid: $uuid, kind: 'request', title: 'Ticket '.$n, updated: $moment);
			$trails[$uuid] = [['uuid' => 'a'.$uuid, 'action' => 'update', 'created' => $moment]];
		}

		$read = [];
		$entries = $this->service(items: $items, trails: $trails, read: $read)->forUser(userId: 'daan');

		$this->assertCount(expectedCount: ActivityTrail::LIMIT, haystack: $entries);
		$this->assertSame(expected: 'at25', actual: $entries[0]['id']);
		$this->assertCount(expectedCount: ActivityTrail::ITEMS_READ, haystack: $read);
		$this->assertNotContains(needle: 't01', haystack: $read);
	}//end testTenEntriesFromTheTwentyLatestItems()

	/**
	 * An item whose trail cannot be read is left out; the others still show.
	 *
	 * @return void
	 */
	public function testABrokenTrailIsLeftOut(): void {
		$entries = $this->service(
			items: [
				self::item(uuid: 't1', kind: 'request', title: 'Broken', updated: '2026-11-21T08:00:00+00:00'),
				self::item(uuid: 't2', kind: 'request', title: 'Fine', updated: '2026-11-20T08:00:00+00:00'),
			],
			trails: [
				't1' => new RuntimeException('gone'),
				't2' => [['uuid' => 'a2', 'action' => 'update', 'created' => '2026-11-20T08:00:00+00:00']],
			]
		)->forUser(userId: 'daan');

		$this->assertSame(expected: ['Fine'], actual: array_column($entries, 'title'));
	}//end testABrokenTrailIsLeftOut()

	/**
	 * An audit-trail entity is read through its JSON form, a DateTime as ISO 8601,
	 * and a missing user name falls back to the uid.
	 *
	 * @return void
	 */
	public function testAnEntityRowWithADateTime(): void {
		$row = new class implements JsonSerializable {

			/**
			 * The row as OpenRegister's AuditTrail serialises it.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'a9', 'action' => 'update', 'user' => 'sanne', 'created' => new DateTime('2026-11-21T07:00:00+00:00')];
			}//end jsonSerialize()
		};

		$entries = $this->service(
			items: [self::item(uuid: 't1', kind: 'request', title: 'Parking permit', updated: '2026-11-21T07:00:00+00:00')],
			trails: ['t1' => [$row]]
		)->forUser(userId: 'daan');

		$this->assertSame(expected: '2026-11-21T07:00:00+00:00', actual: $entries[0]['created']);
		$this->assertSame(expected: 'sanne', actual: $entries[0]['userName']);
		$this->assertSame(expected: '', actual: $entries[0]['changes']);
	}//end testAnEntityRowWithADateTime()

	/**
	 * Without assigned work there is nothing to read and nothing to list.
	 *
	 * @return void
	 */
	public function testNoWorkNoActivity(): void {
		$read = [];
		$this->assertSame(expected: [], actual: $this->service(items: [], trails: [], read: $read)->forUser(userId: 'daan'));
		$this->assertSame(expected: [], actual: $read);
	}//end testNoWorkNoActivity()

	/**
	 * Work that cannot be read answers no entries instead of an error.
	 *
	 * @return void
	 */
	public function testUnreadableWorkIsNoActivity(): void {
		$worklist = $this->createMock(originalClassName: WorklistService::class);
		$worklist->method('items')->willThrowException(exception: new RuntimeException('register down'));
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('getLogs');

		$service = new RecentActivityService(
			worklist: $worklist,
			objectService: $objects,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertSame(expected: [], actual: $service->forUser(userId: 'daan'));
	}//end testUnreadableWorkIsNoActivity()

	/**
	 * An item's trail is read in its own register and schema; one without them is read without filters.
	 *
	 * @return void
	 */
	public function testTheTrailIsReadInTheItemsOwnTable(): void {
		$scoped = self::item(uuid: 't1', kind: 'request', title: 'Parking permit', updated: '2026-11-21T07:00:00+00:00');
		$scoped['record']['@self'] += ['register' => 12, 'schema' => '34'];
		$bare = self::item(uuid: 't2', kind: 'request', title: 'Bin', updated: '2026-11-20T07:00:00+00:00');

		$worklist = $this->createMock(originalClassName: WorklistService::class);
		$worklist->method('items')->willReturn(['items' => [$scoped, $bare], 'total' => 2]);
		$filters = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('getLogs')->willReturnCallback(
			static function (string $uuid, array $given=[]) use (&$filters): array {
				$filters[$uuid] = $given;
				return [];
			}
		);

		(new RecentActivityService(
			worklist: $worklist,
			objectService: $objects,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		))->forUser(userId: 'daan');

		$this->assertSame(expected: ['t1' => ['register' => '12', 'schema' => '34'], 't2' => []], actual: $filters);
	}//end testTheTrailIsReadInTheItemsOwnTable()


	/**
	 * An item without a record is read without filters and sorts as undated;
	 * a row that is neither an array nor JSON-serialisable is an empty entry.
	 *
	 * @return void
	 */
	public function testABareItemAndAScalarRow(): void {
		$filters = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('getLogs')->willReturnCallback(
			static function (string $uuid, array $given=[]) use (&$filters): array {
				$filters[$uuid] = $given;
				return ['junk'];
			}
		);

		$trail   = new ActivityTrail(objectService: $objects, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$dated   = self::item(uuid: 't1', kind: 'request', title: 'Dated', updated: '2026-11-21T07:00:00+00:00');
		$entries = $trail->latest(items: [['id' => 't3', 'title' => 'Bare', 'kind' => 'request'], $dated]);

		$this->assertSame(expected: ['t1' => [], 't3' => []], actual: $filters);
		$this->assertSame(expected: ['t1', 't3'], actual: array_column($entries, 'recordId'));
		$this->assertSame(
			expected: [
				'id'        => '',
				'action'    => '',
				'changes'   => '',
				'user'      => '',
				'userName'  => '',
				'created'   => '',
				'title'     => 'Bare',
				'kind'      => 'request',
				'routeName' => '',
				'recordId'  => 't3',
			],
			actual: $entries[1]
		);
	}//end testABareItemAndAScalarRow()
}//end class
