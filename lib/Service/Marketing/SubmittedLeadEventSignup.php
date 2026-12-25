<?php

/**
 * Pipelinq SubmittedLeadEventSignup
 *
 * Registers the person behind a form-made lead for the event of the lead's
 * campaign, and mails them what happened.
 *
 * A campaign's landing-page form submits into a lead (decision 179). When the
 * campaign has an event, that same sign-up is also a registration: registered
 * while a seat is free, waitlisted when none is, refused with a notice when
 * sign-up is closed. This runs once the lead and its `submit` touchpoint are
 * stored, and a failure here is logged on its own: the lead stands whatever
 * happens to the registration.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Kernel\Contracts\EventEmailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EventRegistrationServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a form-made lead of a campaign with an event into a registration.
 *
 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
 */
class SubmittedLeadEventSignup {

	/**
	 * Constructor.
	 *
	 * @param EventRegistrationServiceInterface $registrations Finds the campaign's event and registers the person.
	 * @param LoggerInterface                   $logger        PSR logger.
	 * @param EventEmailServiceInterface|null   $mails         Confirms the registration by mail; none sends nothing.
	 *
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
	 */
	public function __construct(
		private readonly EventRegistrationServiceInterface $registrations,
		private readonly LoggerInterface $logger,
		private readonly ?EventEmailServiceInterface $mails=null,
	) {
	}//end __construct()

	/**
	 * Register the submitter of a stored lead for its campaign's event.
	 *
	 * Nothing for a lead without a campaign or a submitter address, and
	 * nothing for a campaign without an event. The registration service keeps
	 * one seat per address per event, so a second sign-up never takes two.
	 *
	 * @param string               $leadId The stored lead's id.
	 * @param array<string, mixed> $lead   The stored lead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
	 */
	public function registerFor(string $leadId, array $lead): void {
		$campaignId = trim((string)($lead['campaignId'] ?? ''));
		$person     = $this->personOf(leadId: $leadId, lead: $lead);
		if ($campaignId === '' || $person['email'] === '') {
			return;
		}

		try {
			$this->signUp(campaignId: $campaignId, person: $person);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: landing page sign-up could not be registered for the event',
				['lead' => $leadId, 'reason' => $e->getMessage()]
			);
		}
	}//end registerFor()

	/**
	 * The person a landing page sign-up stands for.
	 *
	 * @param string               $leadId The stored lead's id.
	 * @param array<string, mixed> $lead   The stored lead.
	 *
	 * @return array{name: string, email: string, contact: string, lead: string, source: string} The person.
	 */
	private function personOf(string $leadId, array $lead): array {
		return [
			'name'    => trim((string)($lead['submitterName'] ?? '')),
			'email'   => strtolower(trim((string)($lead['submitterEmail'] ?? ''))),
			'contact' => trim((string)($lead['contact'] ?? '')),
			'lead'    => $leadId,
			'source'  => 'web-form',
		];
	}//end personOf()

	/**
	 * Register the person for the campaign's event, mailing the closed notice or the confirmation.
	 *
	 * @param string               $campaignId The campaign.
	 * @param array<string, string> $person     The person.
	 *
	 * @return void
	 */
	private function signUp(string $campaignId, array $person): void {
		$campaignEvent = $this->registrations->eventForCampaign(campaignId: $campaignId);
		if ($campaignEvent === null) {
			return;
		}

		$outcome = $this->registrations->register(event: $campaignEvent, person: $person);
		if ($outcome->status === EventRegistrationOutcome::CLOSED) {
			$this->mails?->sendClosed(event: $campaignEvent, person: $person);
			return;
		}

		$this->mailConfirmation(campaignEvent: $campaignEvent, outcome: $outcome);
	}//end signUp()

	/**
	 * Mail the person the confirmation of a new registration or waiting-list place.
	 *
	 * @param array<string, mixed>     $campaignEvent The event.
	 * @param EventRegistrationOutcome $outcome       What the registration did; not CLOSED.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
	 */
	private function mailConfirmation(array $campaignEvent, EventRegistrationOutcome $outcome): void {
		if ($this->mails === null) {
			return;
		}

		$isNew = in_array($outcome->status, [EventRegistrationOutcome::REGISTERED, EventRegistrationOutcome::WAITLISTED], true);
		if ($isNew === false || $outcome->registration === null) {
			return;
		}

		if ($this->mails->sendConfirmation(event: $campaignEvent, registration: $outcome->registration) === true) {
			$this->registrations->stamp(registration: $outcome->registration, field: 'confirmationSentAt');
		}
	}//end mailConfirmation()
}//end class
