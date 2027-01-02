<?php

/**
 * Unit tests for the deadline in the Notifier's task assignment notifications.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Notification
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
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Notification;

use OCA\Pipelinq\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A task assigned, reassigned, completed or expired carries its deadline or result in the notification's message;
 * a request that moved to a colleague names who has it now.
 */
#[CoversClass(\OCA\Pipelinq\Notification\Notifier::class)]
class NotifierAssignmentMessageTest extends TestCase {

	/**
	 * Setter calls recorded on the notification.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Prepare a notification and record what was set.
	 *
	 * @param string               $subject    The subject.
	 * @param array<string, mixed> $params     The parameters.
	 * @param string               $objectType The object type.
	 * @param string               $objectId   The object id.
	 *
	 * @return array<string, array<int, mixed>> The setter calls.
	 */
	private function prepare(string $subject, array $params, string $objectType, string $objectId): array {
		$this->calls = [];
		$notification = $this->createStub(INotification::class);
		$notification->method('getApp')->willReturn('pipelinq');
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($params);
		$notification->method('getObjectType')->willReturn($objectType);
		$notification->method('getObjectId')->willReturn($objectId);
		foreach (['setParsedSubject', 'setRichSubject', 'setParsedMessage', 'setIcon', 'setLink'] as $setter) {
			$notification->method($setter)->willReturnCallback(
				function (mixed ...$args) use ($setter, $notification): INotification {
					$this->calls[$setter] = $args;
					return $notification;
				}
			);
		}

		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => vsprintf($text, (array)$parameters)
		);
		$l10n->method('l')->willReturnCallback(
			// Nextcloud's L10N::l() formats only a \DateTime; any other object becomes timestamp 0.
			static fn (string $type, mixed $data): string => $data instanceof \DateTime ? $type.' '.$data->format('Y-m-d H:i') : $type.' 1970-01-01 00:00'
		);
		$factory = $this->createStub(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/pipelinq/');

		(new Notifier(l10nFactory: $factory, urlGenerator: $urls))->prepare(notification: $notification, languageCode: 'nl');

		return $this->calls;
	}//end prepare()

	/**
	 * A reassigned task names its subject and, in the message, its deadline as a date and time.
	 *
	 * @return void
	 */
	public function testAReassignedTaskNamesItsDeadline(): void {
		$calls = $this->prepare(
			subject: 'task_reassigned',
			params: ['title' => 'Bel mevrouw Jansen terug', 'deadline' => '2027-01-15T17:00:00+00:00'],
			objectType: 'task',
			objectId: 'task-3'
		);

		$this->assertSame(['Task reassigned to you: Bel mevrouw Jansen terug'], $calls['setParsedSubject']);
		$this->assertSame(['Deadline: datetime 2027-01-15 17:00'], $calls['setParsedMessage']);
	}//end testAReassignedTaskNamesItsDeadline()

	/**
	 * An assigned task names its deadline too; a deadline that is no date is shown as stored.
	 *
	 * @return void
	 */
	public function testAnAssignedTaskNamesItsDeadline(): void {
		$calls = $this->prepare(
			subject: 'task_assigned',
			params: ['title' => 'Offerte nabellen', 'deadline' => 'soon'],
			objectType: 'task',
			objectId: 'task-4'
		);

		$this->assertSame(['Deadline: soon'], $calls['setParsedMessage']);
	}//end testAnAssignedTaskNamesItsDeadline()

	/**
	 * Without a deadline, or for a lead, there is no message.
	 *
	 * @return void
	 */
	public function testNoDeadlineNoMessage(): void {
		$this->assertArrayNotHasKey('setParsedMessage', $this->prepare(subject: 'task_reassigned', params: ['title' => 'Bellen'], objectType: 'task', objectId: 'task-5'));
		$this->assertArrayNotHasKey('setParsedMessage', $this->prepare(subject: 'lead_assigned', params: ['title' => 'Glasvezel', 'deadline' => '2027-01-15'], objectType: 'lead', objectId: 'lead-5'));
	}//end testNoDeadlineNoMessage()

	/**
	 * A notification links to the detail view of its own entity type, in the
	 * form `#/{objectType}s/{objectId}`.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 *
	 * @return void
	 */
	public function testTheLinkOpensTheDetailViewOfTheEntityType(): void {
		$cases = [
			['lead_assigned', 'lead', 'leads'],
			['request_assigned', 'request', 'requests'],
			['ticket_assigned', 'ticket', 'tickets'],
			['ticket_status_changed', 'ticket', 'tickets'],
			['note_added', 'client', 'clients'],
			['note_added', 'contact', 'contacts'],
		];
		foreach ($cases as [$subject, $type, $path]) {
			$calls = $this->prepare(subject: $subject, params: ['title' => 'Acme', 'entityType' => $type], objectType: $type, objectId: 'obj-1');
			$this->assertSame(expected: ['https://cloud/apps/pipelinq/#/'.$path.'/obj-1'], actual: $calls['setLink'], message: $subject.' for '.$type);
		}
	}//end testTheLinkOpensTheDetailViewOfTheEntityType()

	/**
	 * A completed task carries its result as the message, an expired one its deadline.
	 *
	 * @return void
	 */
	public function testACompletedTaskCarriesItsResultAndAnExpiredOneItsDeadline(): void {
		$calls = $this->prepare(subject: 'task_completed', params: ['title' => 'Bellen', 'resultText' => 'Burger geinformeerd'], objectType: 'task', objectId: 'task-6');
		$this->assertSame(['Result: Burger geinformeerd'], $calls['setParsedMessage']);
		$this->assertArrayNotHasKey('setParsedMessage', $this->prepare(subject: 'task_completed', params: ['title' => 'Bellen', 'resultText' => ' '], objectType: 'task', objectId: 'task-7'));

		$calls = $this->prepare(subject: 'task_expired', params: ['title' => 'Bellen', 'deadline' => '2027-01-15T17:00:00+00:00'], objectType: 'task', objectId: 'task-8');
		$this->assertSame(['Deadline: datetime 2027-01-15 17:00'], $calls['setParsedMessage']);
	}//end testACompletedTaskCarriesItsResultAndAnExpiredOneItsDeadline()

	/**
	 * An assigned task linked to a client names the client after the deadline.
	 *
	 * @return void
	 */
	public function testAnAssignedTaskNamesItsClient(): void {
		$calls = $this->prepare(subject: 'task_assigned', params: ['title' => 'Bellen', 'deadline' => '2027-01-15T17:00:00+00:00', 'client' => 'Bakkerij'], objectType: 'task', objectId: 'task-9');
		$this->assertSame(['Deadline: datetime 2027-01-15 17:00 · Client: Bakkerij'], $calls['setParsedMessage']);
		$calls = $this->prepare(subject: 'task_assigned', params: ['title' => 'Bellen', 'client' => 'Bakkerij'], objectType: 'task', objectId: 'task-10');
		$this->assertSame(['Client: Bakkerij'], $calls['setParsedMessage']);
	}//end testAnAssignedTaskNamesItsClient()

	/**
	 * The previous handler of a request is told which colleague has it now.
	 *
	 * @return void
	 */
	public function testAReassignedAwayRequestNamesTheNewHandler(): void {
		$calls = $this->prepare(
			subject: 'ticket_reassigned_away',
			params: ['title' => 'Storing waterleiding', 'entityType' => 'ticket', 'author' => 'admin', 'newAssignee' => 'maria'],
			objectType: 'ticket',
			objectId: 'req-1'
		);

		$this->assertSame(["Request 'Storing waterleiding' has been reassigned to maria"], $calls['setParsedSubject']);
		$this->assertSame(["Request '{title}' has been reassigned to maria", ['title' => ['type' => 'highlight', 'id' => 'req-1', 'name' => 'Storing waterleiding']]], $calls['setRichSubject']);
	}//end testAReassignedAwayRequestNamesTheNewHandler()
}//end class
