<?php

/**
 * Pipelinq QuoteAndClientListenerRegistrar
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
 * Registers the listeners for quote numbers, client identifier formats, relationship ends, ticket followers and relations, and the KvK bulk action.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class QuoteAndClientListenerRegistrar {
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
		// A ticket keeps the names of its client's contacts who follow it, for the client portal (client-request-followers).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketFollowerNamesListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketFollowerNamesListener::class);
		// A ticket keeps what it belongs to as words, never uuids, for the client portal (client-request-relations).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: TicketRelationsListener::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: TicketRelationsListener::class);
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: QuoteNumberCreatingListener::class);
		// A quote made on a lead takes the lead's client and contact (product-catalog-quoting, Create a quote from a lead).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: QuoteFromLeadCreatingListener::class);
		// A client's identifiers keep their schemes' formats on every write (clients-registry-numbers-and-enrichment D2).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: ClientIdentifierFormatGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: ClientIdentifierFormatGuard::class);
		// A relationship points at another party, of the kinds its type accepts (relations-that-travel-and-what-they-expose 2.3).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: RelationshipEndsGuard::class);
		$context->registerEventListener(event: ObjectUpdatingEvent::class, listener: RelationshipEndsGuard::class);
		// A quote's totals and a lead's value follow their lines (line-totals-roll-up).
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $lineEvent) {
			$context->registerEventListener(event: $lineEvent, listener: LineTotalsListener::class);
		}
	}//end register()
}//end class
