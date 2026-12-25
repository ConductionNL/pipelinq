<?php

/**
 * Pipelinq StandaloneListenerRegistrar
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

use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\Pipelinq\BulkAction\FillFromKvkRegistrationListener;
use OCA\Pipelinq\Kernel\Contracts\BrpMutationWebhookListenerInterface;
use OCA\Pipelinq\Kernel\Contracts\NrcNotificationListenerInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the service aliases of the listeners and the listeners that have an event of their own.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class StandaloneListenerRegistrar {
	/**
	 * Register the service aliases and the listeners of an event of their own.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(BrpMutationWebhookListenerInterface::class, BrpMutationWebhookListener::class);
		$context->registerServiceAlias(NrcNotificationListenerInterface::class, NrcNotificationListener::class);
		// The Fill in from KvK bulk action (clients-registry-numbers-and-enrichment D4); by name, so pipelinq boots without OpenRegister.
		$context->registerEventListener(event: 'OCA\\OpenRegister\\Event\\BulkActionRegistrationEvent', listener: FillFromKvkRegistrationListener::class);
		$context->registerEventListener(event: ArticleUsageListener::EVENT, listener: ArticleUsageListener::class);
		$context->registerEventListener(event: QuoteSigningConcludedListener::EVENT, listener: QuoteSigningConcludedListener::class);
		$context->registerEventListener(event: SchemaUpdatedEvent::class, listener: SchemaChangeListener::class);
		// New lead and New customer ticket as Nextcloud 35 app-menu actions, read by the app menu and a theme's New button.
		$context->registerEventListener(event: AppMenuCreateActionListener::EVENT, listener: AppMenuCreateActionListener::class);
	}//end register()
}//end class
