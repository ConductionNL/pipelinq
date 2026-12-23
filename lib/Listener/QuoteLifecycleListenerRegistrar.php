<?php

/**
 * Pipelinq QuoteLifecycleListenerRegistrar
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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for the quote lifecycle, product variants, template guards, Forms answers and call events.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class QuoteLifecycleListenerRegistrar {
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
		// A sent quote taken back to draft loses its sent and expiry dates (product-catalog-quoting, Recall quote for editing).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: QuoteRecallListener::class);
		// A quote the client accepted sets its lead's value to the quote subtotal (product-catalog-quoting, Accept quote updates lead).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuoteAcceptedLeadValueListener::class);
		// A quote the client accepted is the contract: it makes the salesContract once (contract-flow).
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuoteAcceptedContractListener::class);
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: QuoteNotificationListener::class);
		// A quote sent to the client is dated: sent today, expiring after the admin's quote days (product-catalog-quoting, Send quote to client).
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: QuoteSendDatesListener::class);
		// Two variants of one product never share their values or their code,
		// from any screen (specify-capability-rows 29.1).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: ProductVariantGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: ProductVariantGuard::class);
		// A template a scheduled mailing uses cannot be deleted, from any screen
		// (marketing-mail-templates REQ-MMT-001).
		$context->registerEventListener(event: ObjectDeletingEvent::class, listener: TemplateInUseGuard::class);
		// A Nextcloud Forms answer creates the object its binding names (Q6).
		// Forms is optional; a `::class` string does not autoload, and the guard
		// keeps an instance without Forms from registering anything.
		if (class_exists(FormsSubmissionListener::EVENT) === true) {
			$context->registerEventListener(event: FormsSubmissionListener::EVENT, listener: FormsSubmissionListener::class);
		}
		// A call that integriq's telephony adapter reports is mirrored (kcc-agent-panel).
		// Integriq is optional; the guard keeps an instance without it from
		// registering anything.
		if (class_exists(CallEventListener::EVENT) === true) {
			$context->registerEventListener(event: CallEventListener::EVENT, listener: CallEventListener::class);
		}
	}//end register()
}//end class
