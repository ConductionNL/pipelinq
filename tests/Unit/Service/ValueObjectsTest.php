<?php

/**
 * The small immutable carriers hold what they are given and refuse a later write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec: none, no behaviour change (tests only).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\BackgroundJob\ReminderWindow;
use OCA\Pipelinq\Service\Marketing\PreferenceChoice;
use OCA\Pipelinq\Service\NoticedObject;
use OCA\Pipelinq\Service\NoticeRecipient;
use OCA\Pipelinq\Service\Portal\PortalActor;
use OCA\Pipelinq\Service\Portal\PortalClient;
use OCA\Pipelinq\Service\RemainingMinutes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\NoticeRecipient::class)]
#[CoversClass(\OCA\Pipelinq\Service\RemainingMinutes::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalActor::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalClient::class)]
#[CoversClass(\OCA\Pipelinq\Service\Marketing\PreferenceChoice::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ReminderWindow::class)]
#[UsesClass(\OCA\Pipelinq\Service\NoticedObject::class)]
class ValueObjectsTest extends TestCase {

	/**
	 * Notice recipient keeps user and object.
	 *
	 * @return void
	 */
	public function testNoticeRecipientKeepsUserAndObject(): void {
		$object    = new NoticedObject(objectType: 'lead', objectId: 'abc');
		$recipient = new NoticeRecipient(userId: 'alice', object: $object);

		$this->assertSame(expected: 'alice', actual: $recipient->userId);
		$this->assertSame(expected: $object, actual: $recipient->object);
		$this->assertSame(expected: 'lead', actual: $recipient->object->objectType);
		$this->assertSame(expected: 'abc', actual: $recipient->object->objectId);
	}

	/**
	 * Notice recipient cannot be rewritten.
	 *
	 * @return void
	 */
	public function testNoticeRecipientCannotBeRewritten(): void {
		$recipient = new NoticeRecipient(userId: 'alice', object: new NoticedObject(objectType: 'lead', objectId: 'abc'));

		$this->expectException(exception: Error::class);
		$recipient->userId = 'bob';
	}

	/**
	 * Remaining minutes keeps start and minutes.
	 *
	 * @return void
	 */
	public function testRemainingMinutesKeepsStartAndMinutes(): void {
		$from      = new DateTimeImmutable(datetime: '2026-12-27T10:00:00+00:00');
		$remaining = new RemainingMinutes(from: $from, minutes: 45);

		$this->assertSame(expected: $from, actual: $remaining->from);
		$this->assertSame(expected: 45, actual: $remaining->minutes);
	}

	/**
	 * Remaining minutes cannot be rewritten.
	 *
	 * @return void
	 */
	public function testRemainingMinutesCannotBeRewritten(): void {
		$remaining = new RemainingMinutes(from: new DateTimeImmutable(datetime: '2026-12-27'), minutes: 5);

		$this->expectException(exception: Error::class);
		$remaining->minutes = 6;
	}

	/**
	 * Portal actor keeps account and tenant.
	 *
	 * @return void
	 */
	public function testPortalActorKeepsAccountAndTenant(): void {
		$actor = new PortalActor(accountId: 'acc-1', tenantId: 'ten-1');

		$this->assertSame(expected: 'acc-1', actual: $actor->accountId);
		$this->assertSame(expected: 'ten-1', actual: $actor->tenantId);
	}

	/**
	 * Portal actor cannot be rewritten.
	 *
	 * @return void
	 */
	public function testPortalActorCannotBeRewritten(): void {
		$actor = new PortalActor(accountId: 'acc-1', tenantId: 'ten-1');

		$this->expectException(exception: Error::class);
		$actor->tenantId = 'ten-2';
	}

	/**
	 * Portal client keeps both hashes.
	 *
	 * @return void
	 */
	public function testPortalClientKeepsBothHashes(): void {
		$client = new PortalClient(ipHash: 'iphash', userAgentHash: 'uahash');

		$this->assertSame(expected: 'iphash', actual: $client->ipHash);
		$this->assertSame(expected: 'uahash', actual: $client->userAgentHash);
	}

	/**
	 * Portal client cannot be rewritten.
	 *
	 * @return void
	 */
	public function testPortalClientCannotBeRewritten(): void {
		$client = new PortalClient(ipHash: 'iphash', userAgentHash: 'uahash');

		$this->expectException(exception: Error::class);
		$client->ipHash = 'other';
	}

	/**
	 * Preference choice keeps contact and selection.
	 *
	 * @return void
	 */
	public function testPreferenceChoiceKeepsContactAndSelection(): void {
		$choice = new PreferenceChoice(contactId: 'c-1', selected: ['news', 'offers']);

		$this->assertSame(expected: 'c-1', actual: $choice->contactId);
		$this->assertSame(expected: ['news', 'offers'], actual: $choice->selected);
	}

	/**
	 * Preference choice cannot be rewritten.
	 *
	 * @return void
	 */
	public function testPreferenceChoiceCannotBeRewritten(): void {
		$choice = new PreferenceChoice(contactId: 'c-1', selected: []);

		$this->expectException(exception: Error::class);
		$choice->selected = ['x'];
	}

	/**
	 * Reminder window keeps both bounds.
	 *
	 * @return void
	 */
	public function testReminderWindowKeepsBothBounds(): void {
		$window = new ReminderWindow(startIso: '2026-12-27T10:00:00Z', endIso: '2026-12-27T10:15:00Z');

		$this->assertSame(expected: '2026-12-27T10:00:00Z', actual: $window->startIso);
		$this->assertSame(expected: '2026-12-27T10:15:00Z', actual: $window->endIso);
	}

	/**
	 * Reminder window cannot be rewritten.
	 *
	 * @return void
	 */
	public function testReminderWindowCannotBeRewritten(): void {
		$window = new ReminderWindow(startIso: 'a', endIso: 'b');

		$this->expectException(exception: Error::class);
		$window->endIso = 'c';
	}
}
