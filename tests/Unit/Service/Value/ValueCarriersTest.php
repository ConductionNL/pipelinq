<?php

/**
 * Behavioural tests for the small immutable value carriers the services pass around.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Value;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\BackgroundJob\ReminderWindow;
use OCA\Pipelinq\Service\Marketing\PreferenceChoice;
use OCA\Pipelinq\Service\NoticedObject;
use OCA\Pipelinq\Service\NoticeRecipient;
use OCA\Pipelinq\Service\Portal\PortalActor;
use OCA\Pipelinq\Service\Portal\PortalClient;
use OCA\Pipelinq\Service\RemainingMinutes;
use OCA\Pipelinq\Service\ShillinqApproval;
use OCA\Pipelinq\Service\Sla\SlaInstant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with and cannot be changed afterwards.
 */
#[CoversClass(\OCA\Pipelinq\Service\RemainingMinutes::class)]
#[CoversClass(\OCA\Pipelinq\Service\Sla\SlaInstant::class)]
#[CoversClass(\OCA\Pipelinq\Service\NoticeRecipient::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalActor::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalClient::class)]
#[CoversClass(\OCA\Pipelinq\Service\ShillinqApproval::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ReminderWindow::class)]
#[CoversClass(\OCA\Pipelinq\Service\Marketing\PreferenceChoice::class)]
#[UsesClass(\OCA\Pipelinq\Service\NoticedObject::class)]
class ValueCarriersTest extends TestCase {

	/**
	 * RemainingMinutes keeps the instant reached and the minutes left.
	 *
	 * @return void
	 */
	public function testRemainingMinutesKeepsInstantAndMinutes(): void {
		$from      = new DateTimeImmutable('2026-12-24 16:30:00');
		$remaining = new RemainingMinutes($from, 45);

		$this->assertSame($from, $remaining->from);
		$this->assertSame(45, $remaining->minutes);
	}//end testRemainingMinutesKeepsInstantAndMinutes()

	/**
	 * SlaInstant keeps the holiday calendar and the evaluation instant.
	 *
	 * @return void
	 */
	public function testSlaInstantKeepsCalendarAndNow(): void {
		$now     = new DateTimeImmutable('2026-12-25 09:00:00');
		$instant = new SlaInstant('nl', $now);

		$this->assertSame('nl', $instant->holidayCalendar);
		$this->assertSame($now, $instant->now);
	}//end testSlaInstantKeepsCalendarAndNow()

	/**
	 * NoticeRecipient pairs a user with the object they are told about.
	 *
	 * @return void
	 */
	public function testNoticeRecipientPairsUserAndObject(): void {
		$object    = new NoticedObject('lead', 'abc-1');
		$recipient = new NoticeRecipient('alice', $object);

		$this->assertSame('alice', $recipient->userId);
		$this->assertSame($object, $recipient->object);
		$this->assertSame('lead', $recipient->object->objectType);
		$this->assertSame('abc-1', $recipient->object->objectId);
	}//end testNoticeRecipientPairsUserAndObject()

	/**
	 * PortalActor keeps account and tenant apart.
	 *
	 * @return void
	 */
	public function testPortalActorKeepsAccountAndTenantApart(): void {
		$actor = new PortalActor('account-1', 'tenant-9');

		$this->assertSame('account-1', $actor->accountId);
		$this->assertSame('tenant-9', $actor->tenantId);
	}//end testPortalActorKeepsAccountAndTenantApart()

	/**
	 * PortalClient keeps the two hashes in the order given.
	 *
	 * @return void
	 */
	public function testPortalClientKeepsHashesInOrder(): void {
		$client = new PortalClient('iphash', 'uahash');

		$this->assertSame('iphash', $client->ipHash);
		$this->assertSame('uahash', $client->userAgentHash);
	}//end testPortalClientKeepsHashesInOrder()

	/**
	 * ShillinqApproval keeps who approved and when.
	 *
	 * @return void
	 */
	public function testShillinqApprovalKeepsApproverAndTime(): void {
		$approval = new ShillinqApproval('bob', '2026-12-24T10:00:00+00:00');

		$this->assertSame('bob', $approval->approvedBy);
		$this->assertSame('2026-12-24T10:00:00+00:00', $approval->approvedAt);
	}//end testShillinqApprovalKeepsApproverAndTime()

	/**
	 * ReminderWindow keeps its start before its end as given.
	 *
	 * @return void
	 */
	public function testReminderWindowKeepsStartAndEnd(): void {
		$window = new ReminderWindow('2026-12-24T00:00:00Z', '2026-12-25T00:00:00Z');

		$this->assertSame('2026-12-24T00:00:00Z', $window->startIso);
		$this->assertSame('2026-12-25T00:00:00Z', $window->endIso);
	}//end testReminderWindowKeepsStartAndEnd()

	/**
	 * PreferenceChoice keeps the selected list, including an empty one.
	 *
	 * @return void
	 */
	public function testPreferenceChoiceKeepsSelection(): void {
		$chosen = new PreferenceChoice('c-1', ['email', 'sms']);
		$none   = new PreferenceChoice('c-2', []);

		$this->assertSame('c-1', $chosen->contactId);
		$this->assertSame(['email', 'sms'], $chosen->selected);
		$this->assertSame([], $none->selected);
	}//end testPreferenceChoiceKeepsSelection()

	/**
	 * A carrier cannot be changed after it is built.
	 *
	 * @return void
	 */
	public function testCarriersAreReadOnly(): void {
		$actor = new PortalActor('account-1', 'tenant-9');

		$this->expectException(Error::class);
		// @phpstan-ignore-next-line Writing a readonly property is the point of this test.
		$actor->tenantId = 'other';
	}//end testCarriersAreReadOnly()
}//end class
