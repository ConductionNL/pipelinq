<?php

/**
 * Unit tests for the FollowUpReminders trait: which follow-up tasks and linked meetings send a reminder.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper trait of the follow-up reminder job, the job's own spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\BackgroundJob\FollowUpSweep;
use OCA\Pipelinq\Service\Support\FollowUpReminders;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Reminders go to the assignees of open follow-up tasks that fall due, once per occurrence.
 */
class FollowUpRemindersTest extends TestCase {

	private const NOW = 1798372800;

	/**
	 * A host of the trait with recording collaborators.
	 *
	 * @param array<string,mixed> $leaf Optional calendar leaf events by lead id, null for no leaf.
	 *
	 * @return object The host, exposing the trait's methods publicly.
	 */
	private function host(?object $leaf=null): object {
		return new class ($leaf) {
			use FollowUpReminders;

			private const CALENDAR_LEAF = 'leaf';
			private const SUBJECT_EVENT = 'event';
			private const SUBJECT_TASK = 'task';
			private const OPEN_TASK_STATUSES = ['open', 'in_progress'];

			/** @var array<int,array<string,mixed>> */
			public array $sent = [];

			/** @var array<int,string> */
			public array $marked = [];

			/** @var array<int,string> */
			public array $notified = [];

			public object $logger;

			public object $notificationService;

			/**
			 * Constructor.
			 *
			 * @param object|null $leaf The calendar leaf.
			 */
			public function __construct(private ?object $leaf) {
				$this->logger = new NullLogger();
				$sent = &$this->sent;
				$this->notificationService = new class ($sent) {
					public function __construct(private array &$sent) {
					}

					public function sendNotification(string $userId, string $subject, array $parameters, string $objectType, string $objectId): void {
						$this->sent[] = compact('userId', 'subject', 'parameters', 'objectType', 'objectId');
					}
				};
			}

			public function optionalService(string $serviceId): ?object {
				return $this->leaf;
			}

			public function inWindow(mixed $moment, int $now, int $windowEnd): bool {
				$time = is_string($moment) ? strtotime($moment) : false;
				return $time !== false && $time >= $now && $time <= $windowEnd;
			}

			public function wasRecentlyNotified(string $occurrence): bool {
				return in_array($occurrence, $this->notified, true);
			}

			public function markNotified(string $occurrence): void {
				$this->marked[] = $occurrence;
			}

			public function assignees(array $task): array {
				return array_filter([(string) ($task['assigneeUserId'] ?? '')]);
			}

			public function toArray(mixed $object): array {
				return (array) $object;
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}

	/**
	 * A sweep window of one day from the fixed now.
	 *
	 * @return FollowUpSweep
	 */
	private function sweep(): FollowUpSweep {
		return new FollowUpSweep(new \stdClass(), 'reg', self::NOW, (self::NOW + 86400));
	}

	/**
	 * Only open follow-up tasks count, in an open status.
	 *
	 * @return void
	 */
	public function testIsOpenFollowUp(): void {
		$host = $this->host();

		$this->assertTrue($host->call('isOpenFollowUp', ['type' => 'followUpTask']));
		$this->assertTrue($host->call('isOpenFollowUp', ['type' => 'followUpTask', 'status' => 'in_progress']));
		$this->assertFalse($host->call('isOpenFollowUp', ['type' => 'followUpTask', 'status' => 'done']));
		$this->assertFalse($host->call('isOpenFollowUp', ['type' => 'call']));
	}

	/**
	 * A task is linked to its lead when it has one, otherwise to itself.
	 *
	 * @return void
	 */
	public function testTaskLink(): void {
		$host = $this->host();

		$this->assertSame(['lead', 'L1'], $host->call('taskLink', ['leadId' => 'L1'], 'T1'));
		$this->assertSame(['task', 'T1'], $host->call('taskLink', [], 'T1'));
	}

	/**
	 * The object id comes from id, uuid or the metadata block, in that order.
	 *
	 * @return void
	 */
	public function testObjectId(): void {
		$host = $this->host();

		$this->assertSame('a', $host->call('objectId', ['id' => 'a', 'uuid' => 'b']));
		$this->assertSame('b', $host->call('objectId', ['uuid' => 'b']));
		$this->assertSame('c', $host->call('objectId', ['@self' => ['id' => 'c']]));
		$this->assertSame('', $host->call('objectId', []));
	}

	/**
	 * A due open task reminds its assignee once and marks the occurrence.
	 *
	 * @return void
	 */
	public function testRemindTaskSendsAndMarks(): void {
		$host = $this->host();
		$task = ['id' => 'T1', 'type' => 'followUpTask', 'subject' => 'Call back', 'deadline' => '2026-12-27 18:00:00', 'assigneeUserId' => 'alice', 'leadId' => 'L1'];

		$host->call('remindTask', $task, $this->sweep());

		$this->assertCount(1, $host->sent);
		$this->assertSame('alice', $host->sent[0]['userId']);
		$this->assertSame('lead', $host->sent[0]['objectType']);
		$this->assertSame('L1', $host->sent[0]['objectId']);
		$this->assertSame('Call back', $host->sent[0]['parameters']['title']);
		$this->assertSame(['task|T1|2026-12-27 18:00:00'], $host->marked);
	}

	/**
	 * A task already reminded, outside the window or without an id sends nothing.
	 *
	 * @return void
	 */
	public function testRemindTaskSkipsWhenNotDue(): void {
		$host = $this->host();
		$base = ['id' => 'T1', 'type' => 'followUpTask', 'deadline' => '2026-12-27 18:00:00', 'assigneeUserId' => 'alice'];

		$host->notified[] = 'task|T1|2026-12-27 18:00:00';
		$host->call('remindTask', $base, $this->sweep());
		$host->call('remindTask', ['deadline' => '2027-02-01'] + $base, $this->sweep());
		$host->call('remindTask', ['id' => ''] + $base, $this->sweep());

		$this->assertSame([], $host->sent);
		$this->assertSame([], $host->marked);
	}

	/**
	 * Without the calendar leaf no meeting reminder is sent and nothing fails.
	 *
	 * @return void
	 */
	public function testRemindLeadsWithoutLeafDoesNothing(): void {
		$host = $this->host();

		$host->call('remindLeads', $this->sweep());

		$this->assertSame([], $host->sent);
	}

	/**
	 * A linked meeting inside the window reminds the lead's assignee once.
	 *
	 * @return void
	 */
	public function testRemindEvent(): void {
		$host  = $this->host();
		$lead  = ['id' => 'L1', 'title' => 'Big deal', 'assignee' => 'bob'];
		$event = ['uid' => 'u1', 'summary' => 'Kick-off', 'dtstart' => '2026-12-27 15:00:00'];

		$host->call('remindEvent', $event, $lead);
		$host->call('remindEvent', ['uid' => ''] + $event, $lead);

		$this->assertCount(1, $host->sent);
		$this->assertSame('bob', $host->sent[0]['userId']);
		$this->assertSame('Kick-off', $host->sent[0]['parameters']['title']);
		$this->assertSame('Big deal', $host->sent[0]['parameters']['lead']);
		$this->assertSame(['event|L1|u1|2026-12-27 15:00:00'], $host->marked);
	}

	/**
	 * Linked events that are not arrays are dropped, a failing leaf reads as no events.
	 *
	 * @return void
	 */
	public function testLinkedEvents(): void {
		$host = $this->host();

		$good = new class () {
			public function getLinkedEvents(string $objectUuid): array {
				return [['uid' => 'a'], 'junk', ['uid' => 'b']];
			}
		};
		$bad  = new class () {
			public function getLinkedEvents(string $objectUuid): array {
				throw new \RuntimeException('down');
			}
		};

		$this->assertSame([['uid' => 'a'], ['uid' => 'b']], $host->call('linkedEvents', $good, 'L1'));
		$this->assertSame([], $host->call('linkedEvents', $bad, 'L1'));
	}
}
