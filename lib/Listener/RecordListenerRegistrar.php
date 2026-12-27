<?php

/**
 * Pipelinq RecordListenerRegistrar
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
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for saved records: object events, client risk, portal answers, new deals and lead stage.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class RecordListenerRegistrar {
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
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: ObjectEventListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ObjectEventListener::class);
		// A contract status change or a detractor answer recomputes the
		// client's risk at once (clients-history-summary-and-risk D2).
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: ClientRiskChangeListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ClientRiskChangeListener::class);
		// A saved answer on a resident's portal question tells them, with
		// pipelinq's own message (portal-questions-in-dutch).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuestionAnsweredListener::class);
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: DealCreatedListener::class);
		// Every new lead sits in a pipeline stage (pipeline-numbers-tell-the-truth).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: LeadStageCreatingListener::class);
		// An outage report from the portal is a P1 (portal-outage-priority).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: OutagePriorityCreatingListener::class);
	}//end register()
}//end class
