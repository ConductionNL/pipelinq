<?php

/**
 * Gives a lead a form submitted its contact, its client and its touchpoint.
 *
 * Decision 179: a form submit creates the lead in the visitor's request, so
 * what used to happen in a relay after the submit happens here, on the
 * lead's own events. Before the lead is stored it gets its contact and
 * client, so it is complete from its first save. Once it is stored, the
 * `submit` touchpoint is appended with the lead's real id.
 *
 * A failure never blocks the lead: the visitor's submission is the thing
 * that must not be lost, and a missing contact can be linked by hand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SubmittedLeadIntakeInterface;
use OCA\Pipelinq\Service\Marketing\SubmittedLeadEventSignup;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lead created by a form: people before the save, touchpoint after it.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class SubmittedLeadListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * The intake and the event sign-up are resolved from the container only
	 * when the saved object is a lead: this listener runs on every object
	 * create of every app, and building them for the rest is work nobody
	 * asked for.
	 *
	 * @param IAppConfig         $appConfig App config, source of the lead schema id.
	 * @param ContainerInterface $container Resolves the intake and the event sign-up on a lead.
	 * @param LoggerInterface    $logger    PSR logger.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a lead being created, or having been created.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — the touchpoint carries the
	 * submission's nonce, and that row is what makes a redelivered submit
	 * recognisable. Written later, a retry inside the gap would get a second
	 * contact match and a second touchpoint. One bounded insert, no outbound call.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-a-landing-page-sign-up-registers-for-the-event-req-mev-002
	 */
	#[Override]
	public function handle(Event $event): void {
		$entity = $this->leadOf(event: $event);
		if ($entity === null) {
			return;
		}

		try {
			$this->takeIn(event: $event, entity: $entity);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: a submitted lead could not get its contact or touchpoint',
				['lead' => (string)$entity->getUuid(), 'reason' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * The lead a creating or created event carries, or null for any other
	 * event or object (or while the lead schema is not set up).
	 *
	 * @param Event $event The event.
	 *
	 * @return object|null The lead's object entity.
	 */
	private function leadOf(Event $event): object|null {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectCreatedEvent) === false) {
			return null;
		}

		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		$entity     = $event->getObject();
		if ($leadSchema === '' || (string)$entity->getSchema() !== $leadSchema) {
			return null;
		}

		return $entity;
	}//end leadOf()

	/**
	 * Before the save the lead gets its contact parties; after it, its touchpoint (and sign-up).
	 *
	 * @param Event  $event  The creating or created event.
	 * @param object $entity The lead's object entity.
	 *
	 * @return void
	 *
	 * @throws Throwable When the intake fails.
	 */
	private function takeIn(Event $event, object $entity): void {
		$intake = $this->container->get(SubmittedLeadIntakeInterface::class);
		if ($event instanceof ObjectCreatingEvent) {
			$this->addParties(event: $event, intake: $intake);
			return;
		}

		$this->recordTouchpoint(intake: $intake, entity: $entity);
	}//end takeIn()

	/**
	 * Add the contact parties to the lead that is being saved.
	 *
	 * @param ObjectCreatingEvent          $event  The creating event.
	 * @param SubmittedLeadIntakeInterface $intake The intake.
	 *
	 * @return void
	 */
	private function addParties(ObjectCreatingEvent $event, SubmittedLeadIntakeInterface $intake): void {
		$patch = $intake->partiesFor(lead: array_merge($event->getObject()->getObject(), $event->getModifiedData()));
		if ($patch !== []) {
			// Merge, never replace: another listener may already have modified the data.
			$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
		}
	}//end addParties()

	/**
	 * Record the saved lead's touchpoint, and register its event sign-up with it.
	 *
	 * @param SubmittedLeadIntakeInterface $intake The intake.
	 * @param object                       $entity The lead's object entity.
	 *
	 * @return void
	 */
	private function recordTouchpoint(SubmittedLeadIntakeInterface $intake, object $entity): void {
		$leadId = (string)$entity->getUuid();
		$lead   = $entity->getObject();
		// The touchpoint is written once per nonce, so a sign-up registers once too.
		if ($intake->recordTouchpoint(leadId: $leadId, lead: $lead) === true) {
			$this->signups()?->registerFor(leadId: $leadId, lead: $lead);
		}
	}//end recordTouchpoint()

	/**
	 * The event sign-up, or null when it cannot be built (it is optional).
	 *
	 * @return SubmittedLeadEventSignup|null
	 */
	private function signups(): ?SubmittedLeadEventSignup {
		try {
			return $this->container->get(SubmittedLeadEventSignup::class);
		} catch (Throwable) {
			return null;
		}
	}//end signups()
}//end class
