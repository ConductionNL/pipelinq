<?php

/**
 * Pipelinq FollowUpListenerRegistrar
 *
 * @category  Listener
 * @package   OCA\Pipelinq\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for call reviews, deal updates, task creators, event cancellations, availability caches and Berichtenbox status.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class FollowUpListenerRegistrar {
	/**
	 * Register the listeners, in the order their handlers run.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		// A new task records who created it (round3-review-points).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TaskCreatedByCreatingListener::class);
		// A call review carries its weighted total and, once every coaching
		// point is agreed, the agreed status, whoever saved it
		// (contact-moments-call-review D3).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: CallReviewSaveListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: CallReviewSaveListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: DealUpdatedListener::class);
		// A cancelled campaign event tells everyone with a place or on the
		// waiting list, in the deferred job (marketing-events, task 3.1).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: EventCancelledListener::class);
		// A changed resource or service expires the cached availability it
		// made wrong, for every writer (appointment-booking, REQ-APT-015).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		$context->registerEventListener(event: ObjectDeletedEvent::class, listener: AvailabilityCacheInvalidationListener::class);
		// Burgerportaal / MijnOverheid Berichtenbox bridge:
		// listen for zaak status transitions and queue an outbound
		// Berichtenbox message via BerichtenboxService
		// (burgerportaal-mijnoverheid-bridge / REQ-OUTBOUND-001).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: BerichtenboxZaakStatusListener::class);
	}//end register()
}//end class
