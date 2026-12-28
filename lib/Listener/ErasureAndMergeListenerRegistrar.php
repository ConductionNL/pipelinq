<?php

/**
 * Pipelinq ErasureAndMergeListenerRegistrar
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
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for satisfaction surveys, contact erasure and record merges.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class ErasureAndMergeListenerRegistrar {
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
		// Satisfaction surveys (customer-satisfaction-closed-loop): a ticket
		// that reaches a status an enabled survey rule names gets its
		// invitations written, in the deferred job (pipelinq#2072). Created as
		// well as updated, because a ticket can be logged already closed.
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: SurveyDispatchListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: SurveyDispatchListener::class);

		// BRP retention (REQ-BSN-008-01): a ticket that closes starts the
		// retention period of the BRP persons fetched for it, in the deferred job.
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: BrpRequestClosedListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: BrpRequestClosedListener::class);

		// A carried-out AVG erasure of a BSN erases its BRP rows, opt-outs and audit hashes
		// (REQ-BSN-008-02). Named by class, so with OpenRegister older than the event it is never dispatched.
		$this->registerBsnErasure(context: $context);

		// Contact erasure keeps the opt-out in integriq (opt-out-before-send REQ-CII-005).
		// An API delete is a soft delete, which OpenRegister reports as an update
		// (erase-on-soft-delete REQ-CII-008); the purge is the deleted event.
		$context->registerEventListener(event: ObjectDeletedEvent::class, listener: ContactErasedListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: ContactErasedListener::class);
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: ObjectsMergedSyncListener::class);
		// Before the stamp listener: a reversal reads the moved rows before the stamp is cleared.
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: ClientMergeReferenceListener::class);
		$context->registerEventListener(event: \OCA\OpenRegister\Event\ObjectsMergedEvent::class, listener: MergedAwayRecordListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: MergedAwayRecordGuard::class);
	}//end register()

	/**
	 * Register the BSN erasure on OpenRegister's erased-subject event.
	 *
	 * Named by string, so with OpenRegister older than the event nothing is ever dispatched.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	private function registerBsnErasure(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: 'OCA\\OpenRegister\\Event\\DataSubjectErasedEvent',
			listener: 'OCA\\Pipelinq\\Listener\\BsnErasureRequestListener'
		);
	}//end registerBsnErasure()
}//end class
