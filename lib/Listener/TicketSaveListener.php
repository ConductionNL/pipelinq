<?php

/**
 * Pipelinq TicketSaveListener.
 *
 * The shared entry of the listeners that enrich a ticket while it is saved.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * A listener on object-creating and object-updating events that acts only on
 * tickets: it hands the ticket save to record() and ignores every other
 * schema and event.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
abstract class TicketSaveListener implements IEventListener {

	/**
	 * Handle an object-creating or object-updating event of a ticket.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectSave::from is the pure reader of the object a save carries.
	 */
	#[Override]
	final public function handle(Event $event): void {
		$save = ObjectSave::from(event: $event, schemaId: $this->config()->getValueString(AppIdentity::APP_ID, 'ticket_schema', ''));
		if ($save !== null) {
			$this->record(save: $save);
		}
	}//end handle()

	/**
	 * Enrich the ticket being saved.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	abstract protected function record(ObjectSave $save): void;

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	abstract protected function config(): IAppConfig;
}//end class
