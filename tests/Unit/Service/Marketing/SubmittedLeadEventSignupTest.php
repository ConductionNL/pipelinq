<?php

/**
 * Unit tests for SubmittedLeadEventSignup.
 *
 * A lead a campaign's landing-page form submitted signs its submitter up for
 * the campaign's event: registered while a seat is free, the closed notice
 * when the event is closed, nothing without an address, a campaign or an
 * event, and a failure is logged and never reaches the lead.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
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
 * A form-submitted lead's sign-up for its campaign's event.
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
	 * The sign-up over a campaign with one event and the real registration service.
	 *
	 * @param array<string, mixed>          $event         Event fields over the defaults.
	 * @param EventRegistrationService|null $registrations A registration service to use instead of the real one.
	 * @param bool                          $withMails     Whether a mailer is wired.
	 *
	 * @return SubmittedLeadEventSignup
	 */
	private function build(array $event = [], ?EventRegistrationService $registrations = null, bool $withMails = true): SubmittedLeadEventSignup {
		$this->store = new InMemoryListObjectStore(
			seed: [
				'campaign' => [['uuid' => 'camp-1', 'name' => 'Webinar AI voor gemeenten']],
				'campaignEvent' => [array_merge(['uuid' => 'ev-1', 'campaign' => 'camp-1', 'signupStatus' => 'open', 'capacity' => 100], $event)],
			]
		);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1793527200);
		$this->mails = $this->createMock(originalClassName: EventEmailService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$mails = null;
		if ($withMails === true) {
			$mails = $this->mails;
		}

		$registrations ??= new EventRegistrationService(
			store: $this->store,
			touchpoints: new TouchpointService(store: $this->store),
			time: $time
		);

		return new SubmittedLeadEventSignup(registrations: $registrations, logger: $this->logger, mails: $mails);
	}//end build()

	/**
	 * A lead as a campaign's landing-page form stores it.
	 *
	 * @param array<string, mixed> $over Fields over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function lead(array $over = []): array {
		return array_merge(
			[
				'title' => 'Webinar AI voor gemeenten: J. de Vries',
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
	public function testASignUpRegistersForTheEventAndIsConfirmed(): void {
		$signup = $this->build();
		$isTheEvent = static fn (array $e): bool => $e['uuid'] === 'ev-1';
		$isConfirmed = static fn (array $r): bool => $r['status'] === 'confirmed';
		$this->mails->expects($this->once())->method('sendConfirmation')
			->with($this->callback(callback: $isTheEvent), $this->callback(callback: $isConfirmed))
			->willReturn(true);

		$status = $signup->register(leadId: 'lead-1', lead: self::lead());

		$this->assertSame(expected: EventRegistrationOutcome::REGISTERED, actual: $status);
		$registration = array_values($this->store->rows['eventRegistration'])[0];
		$this->assertSame(expected: 'ev-1', actual: $registration['event']);
		$this->assertSame(expected: 'jane.doe@example.com', actual: $registration['email']);
		$this->assertSame(expected: 'J. de Vries', actual: $registration['name']);
		$this->assertSame(expected: 'confirmed', actual: $registration['status']);
		$this->assertSame(expected: 'web-form', actual: $registration['source']);
		$this->assertSame(expected: 'lead-1', actual: $registration['lead']);
		$this->assertSame(expected: 'contact-1', actual: $registration['contact']);
		$this->assertSame(expected: '2026-11-01T10:00:00+00:00', actual: $registration['confirmationSentAt']);
	}//end testASignUpRegistersForTheEventAndIsConfirmed()

	/**
	 * A second sign-up with the same address takes no second seat and is not mailed again.
	 *
	 * @return void
	 */
	public function testTheSameAddressTakesNoSecondSeat(): void {
		$signup = $this->build();
		$this->mails->expects($this->once())->method('sendConfirmation')->willReturn(true);

		$signup->register(leadId: 'lead-1', lead: self::lead());
		$status = $signup->register(leadId: 'lead-2', lead: self::lead(over: ['submitterEmail' => 'jane.doe@example.com', 'nonce' => 'nonce-2']));

		$this->assertSame(expected: EventRegistrationOutcome::DUPLICATE, actual: $status);
		$this->assertCount(expectedCount: 1, haystack: $this->store->rows['eventRegistration']);
	}//end testTheSameAddressTakesNoSecondSeat()

	/**
	 * A sign-up after the last seat goes on the waiting list and is told so.
	 *
	 * @return void
	 */
	public function testASignUpAfterTheLastSeatIsWaitlisted(): void {
		$signup = $this->build(event: ['capacity' => 1]);
		$this->mails->expects($this->exactly(count: 2))->method('sendConfirmation')->willReturn(true);

		$signup->register(leadId: 'lead-1', lead: self::lead());
		$status = $signup->register(leadId: 'lead-2', lead: self::lead(over: ['submitterEmail' => 'a.jansen@example.com', 'nonce' => 'nonce-2']));

		$this->assertSame(expected: EventRegistrationOutcome::WAITLISTED, actual: $status);
	}//end testASignUpAfterTheLastSeatIsWaitlisted()

	/**
	 * A closed event registers nobody and sends the closed notice.
	 *
	 * @return void
	 */
	public function testAClosedEventSendsTheClosedNotice(): void {
		$signup = $this->build(event: ['signupStatus' => 'closed']);
		$this->mails->expects($this->never())->method('sendConfirmation');
		$isThePerson = static fn (array $p): bool => $p['email'] === 'jane.doe@example.com' && $p['lead'] === 'lead-1';
		$this->mails->expects($this->once())->method('sendClosed')
			->with($this->anything(), $this->callback(callback: $isThePerson));

		$status = $signup->register(leadId: 'lead-1', lead: self::lead());

		$this->assertSame(expected: EventRegistrationOutcome::CLOSED, actual: $status);
		$this->assertArrayNotHasKey(key: 'eventRegistration', array: $this->store->rows);
	}//end testAClosedEventSendsTheClosedNotice()

	/**
	 * Without an address, a campaign or a lead id there is nothing to register, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testNothingToRegisterWithoutAnAddressACampaignOrALead(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->expects($this->never())->method($this->anything());
		$signup = $this->build(registrations: $registrations);

		$this->assertNull(actual: $signup->register(leadId: 'lead-1', lead: self::lead(over: ['submitterEmail' => ' '])));
		$this->assertNull(actual: $signup->register(leadId: 'lead-1', lead: self::lead(over: ['campaignId' => ''])));
		$this->assertNull(actual: $signup->register(leadId: '', lead: self::lead()));
	}//end testNothingToRegisterWithoutAnAddressACampaignOrALead()

	/**
	 * A campaign without an event registers nobody and mails nobody.
	 *
	 * @return void
	 */
	public function testACampaignWithoutAnEventRegistersNobody(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->expects($this->once())->method('eventForCampaign')->with('camp-1')->willReturn(null);
		$registrations->expects($this->never())->method('register');
		$signup = $this->build(registrations: $registrations);
		$this->mails->expects($this->never())->method($this->anything());

		$this->assertNull(actual: $signup->register(leadId: 'lead-1', lead: self::lead()));
	}//end testACampaignWithoutAnEventRegistersNobody()

	/**
	 * Without a mailer the sign-up is registered but never stamped as confirmed.
	 *
	 * @return void
	 */
	public function testWithoutAMailerTheSignUpIsRegisteredButNotConfirmed(): void {
		$signup = $this->build(withMails: false);

		$signup->register(leadId: 'lead-1', lead: self::lead());

		$registration = array_values($this->store->rows['eventRegistration'])[0];
		$this->assertSame(expected: 'confirmed', actual: $registration['status']);
		$this->assertArrayNotHasKey(key: 'confirmationSentAt', array: $registration);
	}//end testWithoutAMailerTheSignUpIsRegisteredButNotConfirmed()

	/**
	 * A new outcome that came back without its registration is not mailed and not stamped.
	 *
	 * @return void
	 */
	public function testARegistrationlessOutcomeIsNotMailed(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->method('eventForCampaign')->willReturn(['uuid' => 'ev-1']);
		$registrations->method('register')->willReturn(new EventRegistrationOutcome(status: EventRegistrationOutcome::REGISTERED, registration: null));
		$registrations->expects($this->never())->method('stamp');
		$signup = $this->build(registrations: $registrations);
		$this->mails->expects($this->never())->method('sendConfirmation');

		$signup->register(leadId: 'lead-1', lead: self::lead());
	}//end testARegistrationlessOutcomeIsNotMailed()

	/**
	 * A failing registration is logged with the lead and the reason, and nothing is thrown.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationIsLoggedAndNeverThrown(): void {
		$registrations = $this->createMock(originalClassName: EventRegistrationService::class);
		$registrations->method('eventForCampaign')->willThrowException(new RuntimeException(message: 'store down'));
		$signup = $this->build(registrations: $registrations);
		$this->logger->expects($this->once())->method('warning')->with(
			'Pipelinq: a submitted lead could not be registered for its event',
			['lead' => 'lead-1', 'reason' => 'store down']
		);

		$this->assertNull(actual: $signup->register(leadId: 'lead-1', lead: self::lead()));
	}//end testAFailingRegistrationIsLoggedAndNeverThrown()
}//end class
