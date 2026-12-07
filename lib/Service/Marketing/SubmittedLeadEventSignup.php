<?php

/**
 * Registers the person behind a form-submitted lead for its campaign's event.
 *
 * A campaign's landing-page form submits into a lead (decision 179). When the
 * campaign holds an open event, that submission is also a sign-up: the person
 * is registered while a seat is free and waitlisted when none is, and is
 * mailed what happened. A closed event gets the closed notice and no
 * registration. The registration service refuses a second seat for the same
 * address, so a repeated call never takes two seats or sends two mails.
 *
 * It reads only the lead's own properties (`campaignId`, `submitterEmail`,
 * `submitterName`, `contact`), so it works for any lead a form made.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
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
 * A form-submitted lead's sign-up for its campaign's event.
 *
 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
 */
class SubmittedLeadEventSignup {

	/**
	 * What a registration made from a form records as its origin.
	 *
	 * @var string
	 */
	public const SOURCE = 'web-form';

	/**
	 * Constructor.
	 *
	 * @param EventRegistrationServiceInterface $registrations Finds the campaign's event and registers the person.
	 * @param LoggerInterface                   $logger        Logger.
	 * @param EventEmailServiceInterface|null   $mails         Confirms the registration by mail.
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
	 * Register the lead's submitter for its campaign's event, and mail them.
	 *
	 * Nothing for a lead without a submitter address or a campaign, or whose
	 * campaign holds no event. A failure is logged and never reaches the lead.
	 *
	 * @param string               $leadId The stored lead's id.
	 * @param array<string, mixed> $lead   The stored lead.
	 *
	 * @return string|null The outcome's status, or null when nobody was registered.
	 *
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
	 */
	public function register(string $leadId, array $lead): ?string {
		$email = strtolower(trim((string)($lead['submitterEmail'] ?? '')));
		$campaignId = trim((string)($lead['campaignId'] ?? ''));
		if ($leadId === '' || $email === '' || $campaignId === '') {
			return null;
		}

		try {
			$campaignEvent = $this->registrations->eventForCampaign(campaignId: $campaignId);
			if ($campaignEvent === null) {
				return null;
			}

			$person = [
				'name' => trim((string)($lead['submitterName'] ?? '')),
				'email' => $email,
				'contact' => trim((string)($lead['contact'] ?? '')),
				'lead' => $leadId,
				'source' => self::SOURCE,
			];
			$outcome = $this->registrations->register(event: $campaignEvent, person: $person);
			if ($outcome->status === EventRegistrationOutcome::CLOSED) {
				$this->mails?->sendClosed(event: $campaignEvent, person: $person);
				return $outcome->status;
			}

			$this->mailConfirmation(campaignEvent: $campaignEvent, outcome: $outcome);

			return $outcome->status;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: a submitted lead could not be registered for its event',
				['lead' => $leadId, 'reason' => $e->getMessage()]
			);
		}//end try

		return null;
	}//end register()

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
