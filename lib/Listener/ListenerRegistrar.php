<?php

/**
 * Pipelinq Listener Registrar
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

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The Listener component's own registration: which listener handles which
 * event. Registration order is the order listeners of one event run in.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class ListenerRegistrar {
	/**
	 * Register the event listeners, in the order their handlers run.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		(new StandaloneListenerRegistrar())->register(context: $context);
		(new RecordListenerRegistrar())->register(context: $context);
		(new TicketListenerRegistrar())->register(context: $context);
		(new QuoteAndClientListenerRegistrar())->register(context: $context);
		(new LinePricingListenerRegistrar())->register(context: $context);
		(new IntakeListenerRegistrar())->register(context: $context);
		(new QuoteLifecycleListenerRegistrar())->register(context: $context);
		(new QuoteContractListenerRegistrar())->register(context: $context);
		(new FollowUpListenerRegistrar())->register(context: $context);
		(new IntegrationListenerRegistrar())->register(context: $context);
		(new ErasureAndMergeListenerRegistrar())->register(context: $context);
		// Portaliq owns the portal account link and raises these events (contact-keeps-portal-subject);
		// named by string, so with portaliq absent they are never dispatched.
		$context->registerEventListener(event: PortalSubjectLinkListener::LINKED_EVENT, listener: PortalSubjectLinkListener::class);
		$context->registerEventListener(event: PortalSubjectLinkListener::UNLINKED_EVENT, listener: PortalSubjectLinkListener::class);
	}//end register()
}//end class
