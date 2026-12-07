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
			[
				'campaign' => [['uuid' => 'camp-1', 'name' => 'Webinar AI voor gemeenten']],
				'campaignEvent' => [array_merge(['uuid' => 'ev-1', 'campaign' => 'camp-1', 'signupStatus' => 'open', 'capacity' => 100], $event)],
			]
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1793527200);
		$this->mails = $this->createMock(EventEmailService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new SubmittedLeadEventSignup(
			($registrations ?? new EventRegistrationService($this->store, new TouchpointService($this->store), $time)),
			$this->logger,
			($withMails === true) ? $this->mails : null
		);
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
		$this->mails->expects($this->once())->method('sendConfirmation')
			->with($this->callback(static fn (array $e): bool => $e['uuid'] === 'ev-1'), $this->callback(static fn (array $r): bool => $r['status'] === 'confirmed'))
			->willReturn(true);

		$status = $signup->register(leadId: 'lead-1', lead: self::lead());

		$this->assertSame(EventRegistrationOutcome::REGISTERED, $status);
		$registration = array_values($this->store->rows['eventRegistration'])[0];
		$this->assertSame('ev-1', $registration['event']);
		$this->assertSame('jane.doe@example.com', $registration['email']);
		$this->assertSame('J. de Vries', $registration['name']);
		$this->assertSame('confirmed', $registration['status']);
		$this->assertSame('web-form', $registration['source']);
		$this->assertSame('lead-1', $registration['lead']);
		$this->assertSame('contact-1', $registration['contact']);
		$this->assertSame('2026-11-01T10:00:00+00:00', $registration['confirmationSentAt']);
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
		$status = $signup->register(leadId: 'lead-2', lead: self::lead(['submitterEmail' => 'jane.doe@example.com', 'nonce' => 'nonce-2']));

		$this->assertSame(EventRegistrationOutcome::DUPLICATE, $status);
		$this->assertCount(1, $this->store->rows['eventRegistration']);
	}//end testTheSameAddressTakesNoSecondSeat()

	/**
	 * A sign-up after the last seat goes on the waiting list and is told so.
	 *
	 * @return void
	 */
	public function testASignUpAfterTheLastSeatIsWaitlisted(): void {
		$signup = $this->build(event: ['capacity' => 1]);
		$this->mails->expects($this->exactly(2))->method('sendConfirmation')->willReturn(true);

		$signup->register(leadId: 'lead-1', lead: self::lead());
		$status = $signup->register(leadId: 'lead-2', lead: self::lead(['submitterEmail' => 'a.jansen@example.com', 'nonce' => 'nonce-2']));

		$this->assertSame(EventRegistrationOutcome::WAITLISTED, $status);
	}//end testASignUpAfterTheLastSeatIsWaitlisted()

	/**
	 * A closed event registers nobody and sends the closed notice.
	 *
	 * @return void
	 */
	public function testAClosedEventSendsTheClosedNotice(): void {
		$signup = $this->build(event: ['signupStatus' => 'closed']);
		$this->mails->expects($this->never())->method('sendConfirmation');
		$this->mails->expects($this->once())->method('sendClosed')
			->with($this->anything(), $this->callback(static fn (array $p): bool => $p['email'] === 'jane.doe@example.com' && $p['lead'] === 'lead-1'));

		$status = $signup->register(leadId: 'lead-1', lead: self::lead());

		$this->assertSame(EventRegistrationOutcome::CLOSED, $status);
		$this->assertArrayNotHasKey('eventRegistration', $this->store->rows);
	}//end testAClosedEventSendsTheClosedNotice()

	/**
	 * Without an address, a campaign or a lead id there is nothing to register, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testNothingToRegisterWithoutAnAddressACampaignOrALead(): void {
		$registrations = $this->createMock(EventRegistrationService::class);
		$registrations->expects($this->never())->method($this->anything());
		$signup = $this->build(registrations: $registrations);

		$this->assertNull($signup->register(leadId: 'lead-1', lead: self::lead(['submitterEmail' => ' '])));
		$this->assertNull($signup->register(leadId: 'lead-1', lead: self::lead(['campaignId' => ''])));
		$this->assertNull($signup->register(leadId: '', lead: self::lead()));
	}//end testNothingToRegisterWithoutAnAddressACampaignOrALead()

	/**
	 * A campaign without an event registers nobody and mails nobody.
	 *
	 * @return void
	 */
	public function testACampaignWithoutAnEventRegistersNobody(): void {
		$registrations = $this->createMock(EventRegistrationService::class);
		$registrations->expects($this->once())->method('eventForCampaign')->with('camp-1')->willReturn(null);
		$registrations->expects($this->never())->method('register');
		$signup = $this->build(registrations: $registrations);
		$this->mails->expects($this->never())->method($this->anything());

		$this->assertNull($signup->register(leadId: 'lead-1', lead: self::lead()));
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
		$this->assertSame('confirmed', $registration['status']);
		$this->assertArrayNotHasKey('confirmationSentAt', $registration);
	}//end testWithoutAMailerTheSignUpIsRegisteredButNotConfirmed()

	/**
	 * A new outcome that came back without its registration is not mailed and not stamped.
	 *
	 * @return void
	 */
	public function testARegistrationlessOutcomeIsNotMailed(): void {
		$registrations = $this->createMock(EventRegistrationService::class);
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
		$registrations = $this->createMock(EventRegistrationService::class);
		$registrations->method('eventForCampaign')->willThrowException(new RuntimeException('store down'));
		$signup = $this->build(registrations: $registrations);
		$this->logger->expects($this->once())->method('warning')->with(
			'Pipelinq: a submitted lead could not be registered for its event',
			['lead' => 'lead-1', 'reason' => 'store down']
		);

		$this->assertNull($signup->register(leadId: 'lead-1', lead: self::lead()));
	}//end testAFailingRegistrationIsLoggedAndNeverThrown()
}//end class
