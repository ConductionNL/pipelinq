<?php

/**
 * Unit tests for SubmittedLeadEventSignup.
 *
 * A form-made lead of a campaign with an event registers its submitter for
 * that event and mails them; a closed event gets the closed notice and no
 * registration; a lead without an address or a campaign registers nobody; a
 * second sign-up with the same address takes no second seat; and a failing
 * registration is logged on its own.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\EventEmailService;
use OCA\Pipelinq\Service\Marketing\EventRegistrationOutcome;
use OCA\Pipelinq\Service\Marketing\EventRegistrationService;
use OCA\Pipelinq\Service\Marketing\SubmittedLeadEventSignup;
use OCA\Pipelinq\Service\TouchpointService;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/../../Support/InMemoryListObjectStore.php';

/**
 * Tests for the event leg of a form-made lead.
 */
class SubmittedLeadEventSignupTest extends TestCase {

	/**
	 * The store every write lands in.
	 *
	 * @var InMemoryListObjectStore
	 */
	private InMemoryListObjectStore $store;

	/**
	 * The mail double.
	 *
	 * @var EventEmailService&MockObject
	 */
	private EventEmailService $mails;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the sign-up over a campaign with one event.
	 *
	 * @param array<string, mixed>          $event         Event fields over the defaults.
	 * @param EventRegistrationService|null $registrations A registration service to use instead of the real one.
	 * @param bool                          $withMailer    Whether a mailer is wired.
	 *
	 * @return SubmittedLeadEventSignup
	 */
	private function build(array $event=[], ?EventRegistrationService $registrations=null, bool $withMailer=true): SubmittedLeadEventSignup {
		$this->store = new InMemoryListObjectStore(
			seed: [
				'campaign' => [['uuid' => 'camp-1', 'name' => 'Webinar AI voor gemeenten']],
				'campaignEvent' => [array_merge(['uuid' => 'ev-1', 'campaign' => 'camp-1', 'signupStatus' => 'open', 'capacity' => 100], $event)],
			]
		);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1793527200);
		$this->mails  = $this->createMock(originalClassName: EventEmailService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$mails = null;
		if ($withMailer === true) {
			$mails = $this->mails;
		}

		return new SubmittedLeadEventSignup(
			registrations: ($registrations ?? new EventRegistrationService(
				store: $this->store,
				touchpoints: new TouchpointService(store: $this->store),
				time: $time
			)),
			logger: $this->logger,
			mails: $mails
		);
	}//end build()

	/**
	 * A stored lead as a campaign form makes it.
	 *
	 * @param array<string, mixed> $over Fields over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function lead(array $over=[]): array {
		return array_merge(
			[
				'campaignId' => 'camp-1',
				'submitterName' => 'J. de Vries',
				'submitterEmail' => 'JANE.DOE@EXAMPLE.COM',
				'contact' => 'contact-1',
				'nonce' => 'nonce-1',
			],
			$over
		);
	}//end lead()

	/**
	 * The sign-up becomes a registration linked to its contact and lead, and is confirmed by mail.
	 *
	 * @return void
	 */
	public function testASignUpRegistersForTheEvent(): void {
		$signup = $this->build();
		$this->mails->expects($this->once())->method('sendConfirmation')
			->with(
				$this->callback(callback: static fn (array $e): bool => $e['uuid'] === 'ev-1'),
				$this->callback(callback: static fn (array $r): bool => $r['status'] === 'confirmed')
			)
			->willReturn(true);
		$this->logger->expects($this->never())->method('warning');

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());

		$registration = array_values($this->store->rows['eventRegistration'])[0];
		$this->assertSame(expected: 'ev-1', actual: $registration['event']);
		$this->assertSame(expected: 'jane.doe@example.com', actual: $registration['email']);
		$this->assertSame(expected: 'J. de Vries', actual: $registration['name']);
		$this->assertSame(expected: 'confirmed', actual: $registration['status']);
		$this->assertSame(expected: 'web-form', actual: $registration['source']);
		$this->assertSame(expected: 'lead-1', actual: $registration['lead']);
		$this->assertSame(expected: 'contact-1', actual: $registration['contact']);
		$this->assertSame(expected: '2026-11-01T10:00:00+00:00', actual: $registration['confirmationSentAt']);
	}//end testASignUpRegistersForTheEvent()

	/**
	 * A sign-up after the last seat goes on the waiting list, and is told so.
	 *
	 * @return void
	 */
	public function testASignUpAfterTheLastSeatIsWaitlisted(): void {
		$signup = $this->build(event: ['capacity' => 1]);
		$this->mails->expects($this->exactly(count: 2))->method('sendConfirmation')->willReturn(true);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());
		$signup->registerFor(leadId: 'lead-2', lead: self::lead(over: ['submitterEmail' => 'piet@example.com', 'nonce' => 'nonce-2']));

		$statuses = array_column(array_values($this->store->rows['eventRegistration']), 'status', 'email');
		$this->assertSame(expected: ['jane.doe@example.com' => 'confirmed', 'piet@example.com' => 'waitlist'], actual: $statuses);
	}//end testASignUpAfterTheLastSeatIsWaitlisted()

	/**
	 * A second sign-up with the same address takes no second seat and sends no second confirmation.
	 *
	 * @return void
	 */
	public function testASecondSignUpWithTheSameAddressTakesNoSecondSeat(): void {
		$signup = $this->build();
		$this->mails->expects($this->once())->method('sendConfirmation')->willReturn(true);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());
		$signup->registerFor(leadId: 'lead-2', lead: self::lead(over: ['submitterEmail' => 'jane.doe@example.com', 'nonce' => 'nonce-2']));

		$this->assertCount(expectedCount: 1, haystack: $this->store->rows['eventRegistration']);
	}//end testASecondSignUpWithTheSameAddressTakesNoSecondSeat()

	/**
	 * A closed event registers nobody and sends the closed notice.
	 *
	 * @return void
	 */
	public function testAClosedEventSendsTheClosedNotice(): void {
		$signup = $this->build(event: ['signupStatus' => 'closed']);
		$this->mails->expects($this->never())->method('sendConfirmation');
		$this->mails->expects($this->once())->method('sendClosed')
			->with(
				$this->anything(),
				$this->callback(callback: static fn (array $p): bool => $p['email'] === 'jane.doe@example.com' && $p['lead'] === 'lead-1')
			);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());

		$this->assertArrayNotHasKey(key: 'eventRegistration', array: $this->store->rows);
	}//end testAClosedEventSendsTheClosedNotice()

	/**
	 * Without an address, or without a campaign, there is nothing to register.
	 *
	 * @return void
	 */
	public function testALeadWithoutAnAddressOrACampaignRegistersNobody(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->expects($this->never())->method('eventForCampaign');
		$signup = $this->build(registrations: $registrations);
		$this->mails->expects($this->never())->method($this->anything());

		$signup->registerFor(leadId: 'lead-1', lead: self::lead(over: ['submitterEmail' => '  ']));
		$signup->registerFor(leadId: 'lead-2', lead: self::lead(over: ['campaignId' => '']));
	}//end testALeadWithoutAnAddressOrACampaignRegistersNobody()

	/**
	 * A campaign without an event registers nobody and mails nobody.
	 *
	 * @return void
	 */
	public function testACampaignWithoutAnEventRegistersNobody(): void {
		$signup = $this->build();
		$this->mails->expects($this->never())->method($this->anything());

		$signup->registerFor(leadId: 'lead-1', lead: self::lead(over: ['campaignId' => 'camp-without-event']));

		$this->assertArrayNotHasKey(key: 'eventRegistration', array: $this->store->rows);
	}//end testACampaignWithoutAnEventRegistersNobody()

	/**
	 * Without a mailer the sign-up is registered but never stamped as confirmed.
	 *
	 * @return void
	 */
	public function testWithoutAMailerTheSignUpIsRegisteredButNotConfirmed(): void {
		$signup = $this->build(withMailer: false);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());

		$registration = array_values($this->store->rows['eventRegistration'])[0];
		$this->assertSame(expected: 'confirmed', actual: $registration['status']);
		$this->assertArrayNotHasKey(key: 'confirmationSentAt', array: $registration);
	}//end testWithoutAMailerTheSignUpIsRegisteredButNotConfirmed()

	/**
	 * An outcome without a registration is not mailed, and a mail that fails is not stamped.
	 *
	 * @return void
	 */
	public function testARegistrationlessOutcomeIsNotMailedAndAFailedMailIsNotStamped(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->method('eventForCampaign')->willReturn(['uuid' => 'ev-1']);
		$registrations->method('register')->willReturnOnConsecutiveCalls(
			new EventRegistrationOutcome(status: EventRegistrationOutcome::REGISTERED, registration: null),
			new EventRegistrationOutcome(status: EventRegistrationOutcome::REGISTERED, registration: ['uuid' => 'reg-1'])
		);
		$registrations->expects($this->never())->method('stamp');
		$signup = $this->build(registrations: $registrations);
		$this->mails->expects($this->once())->method('sendConfirmation')->willReturn(false);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());
		$signup->registerFor(leadId: 'lead-2', lead: self::lead(over: ['nonce' => 'nonce-2']));
	}//end testARegistrationlessOutcomeIsNotMailedAndAFailedMailIsNotStamped()

	/**
	 * A failing registration is logged on its own, with the lead's id.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationIsLogged(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->method('eventForCampaign')->willThrowException(new RuntimeException('store down'));
		$signup = $this->build(registrations: $registrations);
		$this->logger->expects($this->once())->method('warning')->with(
			'Pipelinq: landing page sign-up could not be registered for the event',
			['lead' => 'lead-1', 'reason' => 'store down']
		);

		$signup->registerFor(leadId: 'lead-1', lead: self::lead());
	}//end testAFailingRegistrationIsLogged()
}//end class
