<?php

/**
 * Tests for WorkBuckets.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Worklist\WorkBuckets;
use PHPUnit\Framework\TestCase;

/**
 * Board PqMyWork sorts every item of the user's work, ticket, lead or
 * follow-up, into "Vandaag beantwoorden", "Wacht op mij" or "Wacht op de
 * klant"; board PqMobile groups the same items by when they are due.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 */
class WorkBucketsTest extends TestCase {

	private const NOW = '2026-10-07T10:00:00+00:00';

	/**
	 * Decorate a row as of NOW.
	 *
	 * @param string               $kind   The row's kind.
	 * @param array<string, mixed> $record The raw record.
	 *
	 * @return array<string, mixed> The decorated row.
	 */
	private function row(string $kind, array $record): array {
		return (new WorkBuckets())->decorate(row: ['kind' => $kind, 'record' => $record], now: new DateTimeImmutable(self::NOW));
	}//end row()

	/**
	 * A ticket due today or earlier is answered today; one waiting on the customer waits on them.
	 *
	 * @return void
	 */
	public function testTicketsSortByTheirDeadlineAndStatus(): void {
		self::assertSame('answer-today', $this->row('request', ['status' => 'in_progress', 'slaDeadline' => '2026-10-06T09:00:00+00:00'])['bucket']);
		self::assertSame('waiting-on-me', $this->row('complaint', ['status' => 'new', 'slaDeadline' => '2026-10-09T09:00:00+00:00'])['bucket']);
		self::assertSame('waiting-on-me', $this->row('request', ['status' => 'new'])['bucket']);
		self::assertSame('waiting-on-customer', $this->row('request', ['status' => 'awaiting_customer', 'slaDeadline' => '2026-10-01'])['bucket']);
	}//end testTicketsSortByTheirDeadlineAndStatus()

	/**
	 * A lead and a follow-up are due by their own date fields.
	 *
	 * @return void
	 */
	public function testLeadsAndTasksAreDueByTheirOwnDate(): void {
		$lead = $this->row('lead', ['expectedCloseDate' => '2026-10-07']);
		self::assertSame('answer-today', $lead['bucket']);
		self::assertSame('today', $lead['dueGroup']);
		$task = $this->row('task', ['deadline' => '2026-10-05T12:00:00+00:00']);
		self::assertSame('answer-today', $task['bucket']);
		self::assertSame('late', $task['dueGroup']);
		self::assertSame('2026-10-05T12:00:00+00:00', $task['dueAt']);
	}//end testLeadsAndTasksAreDueByTheirOwnDate()

	/**
	 * An item without a term, of any kind, waits on the user (specs/my-work "An item without a term").
	 *
	 * @return void
	 */
	public function testAnItemWithoutATermWaitsOnMe(): void {
		foreach (['request' => ['status' => 'in_progress'], 'lead' => ['status' => 'open'], 'task' => ['deadline' => '']] as $kind => $record) {
			self::assertSame(expected: 'waiting-on-me', actual: $this->row(kind: $kind, record: $record)['bucket'], message: $kind);
		}
	}//end testAnItemWithoutATermWaitsOnMe()

	/**
	 * Scenario "The customer has to act": a ticket of any kind waiting for the
	 * customer is in the waiting-on-customer group, even when its term has passed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-grouping-by-what-to-do-mvp
	 */
	public function testATicketWaitingForTheCustomerWaitsOnThem(): void {
		foreach (['request', 'complaint'] as $kind) {
			foreach (['', '2026-10-01T09:00:00+00:00', '2026-10-20T09:00:00+00:00'] as $deadline) {
				self::assertSame(
					expected: 'waiting-on-customer',
					actual: $this->row(kind: $kind, record: ['status' => 'awaiting_customer', 'slaDeadline' => $deadline])['bucket'],
					message: $kind.' '.$deadline
				);
			}
		}
	}//end testATicketWaitingForTheCustomerWaitsOnThem()

	/**
	 * Scenario "The customer has reacted": a ticket back with the user (the
	 * customer replied, so it is no longer waiting for them) whose term is
	 * later waits on the user; a lead or follow-up with a later date too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-grouping-by-what-to-do-mvp
	 */
	public function testAReactedItemWithALaterTermWaitsOnMe(): void {
		self::assertSame('waiting-on-me', $this->row(kind: 'request', record: ['status' => 'in_progress', 'slaDeadline' => '2026-10-09T09:00:00+00:00'])['bucket']);
		self::assertSame('waiting-on-me', $this->row(kind: 'complaint', record: ['status' => 'new', 'slaDeadline' => '2026-10-08T00:00:00+00:00'])['bucket']);
		self::assertSame('waiting-on-me', $this->row(kind: 'lead', record: ['expectedCloseDate' => '2026-10-12'])['bucket']);
		self::assertSame('waiting-on-me', $this->row(kind: 'task', record: ['deadline' => '2026-10-15T08:00:00+00:00'])['bucket']);
	}//end testAReactedItemWithALaterTermWaitsOnMe()

	/**
	 * The phone groups: late, today, this week, later, and none without a date.
	 *
	 * @return void
	 */
	public function testDueGroups(): void {
		self::assertSame('week', $this->row('lead', ['expectedCloseDate' => '2026-10-10'])['dueGroup']);
		self::assertSame('later', $this->row('lead', ['expectedCloseDate' => '2026-10-20'])['dueGroup']);
		self::assertSame('none', $this->row('lead', [])['dueGroup']);
	}//end testDueGroups()

	/**
	 * A lens keeps the kinds it names.
	 *
	 * @return void
	 */
	public function testLensKeepsItsKinds(): void {
		self::assertTrue((new WorkBuckets())->inLens(kind: 'complaint', lens: 'tickets'));
		self::assertFalse((new WorkBuckets())->inLens(kind: 'lead', lens: 'tickets'));
		self::assertTrue((new WorkBuckets())->inLens(kind: 'lead', lens: 'leads'));
		self::assertTrue((new WorkBuckets())->inLens(kind: 'task', lens: 'tasks'));
		self::assertTrue((new WorkBuckets())->inLens(kind: 'task', lens: 'all'));
		self::assertTrue((new WorkBuckets())->inLens(kind: 'task', lens: ''));
	}//end testLensKeepsItsKinds()

	/**
	 * The page's Sortering: by deadline (undated last) or priority first.
	 *
	 * @return void
	 */
	public function testSortsByDeadlineOrPriority(): void {
		$rows = [
			['id' => 'a', 'priority' => 'normal', 'dueAt' => '2026-10-05', 'record' => []],
			['id' => 'b', 'priority' => 'urgent', 'dueAt' => '2026-10-09', 'record' => []],
			['id' => 'c', 'priority' => 'high', 'dueAt' => null, 'record' => []],
		];
		$byDeadline = $rows;
		usort($byDeadline, (new WorkBuckets())->comparator(sort: 'deadline'));
		self::assertSame(['a', 'b', 'c'], array_column($byDeadline, 'id'));
		$byPriority = $rows;
		usort($byPriority, (new WorkBuckets())->comparator(sort: 'priority'));
		self::assertSame(['b', 'c', 'a'], array_column($byPriority, 'id'));
	}//end testSortsByDeadlineOrPriority()

	/**
	 * A lens keeps only its kinds, each kept item keeps its own bucket, and a lens with no item gives an empty list.
	 *
	 * @spec openspec/specs/my-work/spec.md#scenario-filter-by-entity-type
	 * @spec openspec/specs/my-work/spec.md#scenario-filter-with-empty-result
	 *
	 * @return void
	 */
	public function testALensKeepsItsKindsWithTheirBucketsAndMayBeEmpty(): void {
		$rows = [
			['id' => 'r1', 'kind' => 'request', 'priority' => 'normal', 'record' => ['status' => 'in_progress', 'slaDeadline' => '2026-10-06T09:00:00+00:00']],
			['id' => 'r2', 'kind' => 'request', 'priority' => 'normal', 'record' => ['status' => 'awaiting_customer']],
			['id' => 'l1', 'kind' => 'lead', 'priority' => 'normal', 'record' => ['expectedCloseDate' => '2026-10-20']],
		];
		$list  = ['now' => new DateTimeImmutable(self::NOW), 'bucket' => '', 'lens' => 'tickets', 'sort' => 'deadline'];
		$buckets = new WorkBuckets();

		$tickets = $buckets->listed(rows: $rows, list: $list);
		self::assertSame(expected: ['r1', 'r2'], actual: array_column($tickets, 'id'));
		self::assertSame(expected: 'answer-today', actual: $tickets[0]['bucket']);
		self::assertSame(expected: 'waiting-on-customer', actual: $tickets[1]['bucket']);
		self::assertSame(expected: 2, actual: $buckets->countsByLens(items: $tickets)['tickets']);

		$leads = $buckets->listed(rows: $rows, list: ['lens' => 'leads'] + $list);
		self::assertSame(expected: ['l1'], actual: array_column($leads, 'id'));
		self::assertSame(expected: 'waiting-on-me', actual: $leads[0]['bucket']);

		self::assertSame(expected: [], actual: $buckets->listed(rows: $rows, list: ['lens' => 'tasks'] + $list));
	}//end testALensKeepsItsKindsWithTheirBucketsAndMayBeEmpty()

	/**
	 * Within one priority the earlier due date comes first and an undated item last, and the ranks run urgent, high, normal, low.
	 *
	 * @spec openspec/specs/my-work/spec.md#scenario-default-sort-order-within-groups
	 *
	 * @return void
	 */
	public function testPriorityComesFirstThenTheDueDateAscending(): void {
		$rows = [
			['id' => 'low-early', 'priority' => 'low', 'dueAt' => '2026-10-01', 'record' => []],
			['id' => 'normal-none', 'priority' => 'normal', 'dueAt' => null, 'record' => []],
			['id' => 'normal-late', 'priority' => 'normal', 'dueAt' => '2026-10-12', 'record' => []],
			['id' => 'urgent-late', 'priority' => 'urgent', 'dueAt' => '2026-10-20', 'record' => []],
			['id' => 'high-late', 'priority' => 'high', 'dueAt' => '2026-10-15', 'record' => []],
			['id' => 'normal-early', 'priority' => 'normal', 'dueAt' => '2026-10-03', 'record' => []],
			['id' => 'high-early', 'priority' => 'high', 'dueAt' => '2026-10-02', 'record' => []],
		];
		usort($rows, (new WorkBuckets())->comparator(sort: 'priority'));

		self::assertSame(
			expected: ['urgent-late', 'high-early', 'high-late', 'normal-early', 'normal-late', 'normal-none', 'low-early'],
			actual: array_column($rows, 'id')
		);
	}//end testPriorityComesFirstThenTheDueDateAscending()

	/**
	 * An item whose term has passed is answered today, and a dateless item that is not waiting on the customer waits on me.
	 *
	 * @spec openspec/specs/my-work/spec.md#scenario-the-term-is-today-or-has-passed
	 * @spec openspec/specs/my-work/spec.md#scenario-an-item-without-a-term
	 *
	 * @return void
	 */
	public function testAPassedTermIsAnsweredTodayAndNoTermWaitsOnMe(): void {
		$passed = $this->row(kind: 'request', record: ['status' => 'in_progress', 'slaDeadline' => '2026-10-05T09:00:00+00:00']);
		self::assertSame(expected: 'answer-today', actual: $passed['bucket']);
		self::assertSame(expected: 'late', actual: $passed['dueGroup']);

		$today = $this->row(kind: 'request', record: ['status' => 'new', 'slaDeadline' => '2026-10-07T17:00:00+00:00']);
		self::assertSame(expected: 'answer-today', actual: $today['bucket']);
		self::assertSame(expected: 'today', actual: $today['dueGroup']);

		$none = $this->row(kind: 'request', record: ['status' => 'in_progress']);
		self::assertSame(expected: 'waiting-on-me', actual: $none['bucket']);
		self::assertNull(actual: $none['dueAt']);
	}//end testAPassedTermIsAnsweredTodayAndNoTermWaitsOnMe()

	/**
	 * Listing keeps one bucket and lens and sorts what is left.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testListedKeepsOneBucketAndLensAndSorts(): void {
		$rows = [
			['kind' => 'request', 'id' => 'late', 'priority' => 'normal', 'record' => ['status' => 'in_progress', 'slaDeadline' => '2026-10-05']],
			['kind' => 'request', 'id' => 'later', 'priority' => 'normal', 'record' => ['status' => 'new', 'slaDeadline' => '2026-10-20']],
			['kind' => 'lead', 'id' => 'lead', 'priority' => 'normal', 'record' => ['expectedCloseDate' => '2026-10-04']],
			['kind' => 'request', 'id' => 'soon', 'priority' => 'normal', 'record' => ['status' => 'new', 'slaDeadline' => '2026-10-09']],
		];
		$list = [
			'now'    => new DateTimeImmutable(datetime: '2026-10-06T10:00:00+00:00'),
			'bucket' => 'waiting-on-me',
			'lens'   => 'tickets',
			'sort'   => 'deadline',
		];

		$listed = (new WorkBuckets())->listed(rows: $rows, list: $list);

		self::assertSame(expected: ['soon', 'later'], actual: array_column(array: $listed, column_key: 'id'));
		self::assertSame(expected: 'waiting-on-me', actual: $listed[0]['bucket']);
	}//end testListedKeepsOneBucketAndLensAndSorts()
	/**
	 * Grouped items keep every list, each in the order it had, and drop no item of a known list.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testGroupedSplitsTheListsAndKeepsTheirOrder(): void {
		$items = [
			['id' => 'a', 'bucket' => 'waiting-on-me'],
			['id' => 'b', 'bucket' => 'answer-today'],
			['id' => 'c', 'bucket' => 'waiting-on-me'],
			['id' => 'd', 'bucket' => 'someday'],
		];

		$grouped = (new WorkBuckets())->grouped(items: $items);

		$this->assertSame(expected: ['answer-today', 'waiting-on-me', 'waiting-on-customer'], actual: array_keys($grouped));
		$this->assertSame(expected: ['b'], actual: array_column($grouped['answer-today'], 'id'));
		$this->assertSame(expected: ['a', 'c'], actual: array_column($grouped['waiting-on-me'], 'id'));
		$this->assertSame(expected: [], actual: $grouped['waiting-on-customer']);
	}//end testGroupedSplitsTheListsAndKeepsTheirOrder()

	/**
	 * Each grouped list equals the list read for that bucket alone.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testGroupedListsEqualTheListsReadOneByOne(): void {
		$rows = [
			['id' => 't1', 'kind' => 'request', 'record' => ['id' => 't1', 'status' => 'new', 'slaDeadline' => '2026-10-07']],
			['id' => 't2', 'kind' => 'request', 'record' => ['id' => 't2', 'status' => 'awaiting_customer', 'slaDeadline' => '2026-10-20']],
			['id' => 't3', 'kind' => 'request', 'record' => ['id' => 't3', 'status' => 'new']],
			['id' => 't4', 'kind' => 'request', 'record' => ['id' => 't4', 'status' => 'new', 'slaDeadline' => '2026-10-01']],
		];
		$buckets = new WorkBuckets();
		$list    = ['now' => new DateTimeImmutable(self::NOW), 'lens' => '', 'sort' => 'deadline'];

		$grouped = $buckets->grouped(items: $buckets->listed(rows: $rows, list: ['bucket' => ''] + $list));

		foreach (WorkBuckets::LISTS as $bucket) {
			$alone = $buckets->listed(rows: $rows, list: ['bucket' => $bucket] + $list);
			$this->assertSame(expected: array_column($alone, 'id'), actual: array_column($grouped[$bucket], 'id'), message: $bucket);
		}

		$this->assertNotSame(expected: [], actual: $grouped['answer-today']);
	}//end testGroupedListsEqualTheListsReadOneByOne()

}//end class
