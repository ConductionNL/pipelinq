<?php

/**
 * Pipelinq OutagePriorityCreatingListener.
 *
 * Makes a new outage report a P1 before it is stored. The portal's
 * createRequest action only whitelists the intake fields, `priority` not among
 * them, so a client cannot raise her own ticket; the priority follows from the
 * request type here, on OpenRegister's pre-save event.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\ContractReportPriorityCap;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Stamps priority `urgent` on a new request ticket of type `storing`, or the
 * lower ceiling the client's contract sets (`highestReportPriority`).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */
class OutagePriorityCreatingListener implements IEventListener {

	/**
	 * The request type of an outage report.
	 *
	 * @var string
	 */
	public const OUTAGE_TYPE = 'storing';

	/**
	 * The priority an outage report gets (P1).
	 *
	 * @var string
	 */
	public const OUTAGE_PRIORITY = 'urgent';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                $appConfig App config, source of the ticket schema id.
	 * @param ContractReportPriorityCap $cap       The ceiling a client's contract sets on an outage's priority.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContractReportPriorityCap $cap,
	) {
	}//end __construct()

	/**
	 * Handle an object-creating event.
	 *
	 * Only a request ticket of type `storing` is touched; every other type
	 * keeps whatever priority it had.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false) {
			return;
		}

		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		$entity = $event->getObject();
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$ticket = array_merge($entity->getObject(), $event->getModifiedData());
		if (self::isOutageRequest(ticket: $ticket) === false) {
			return;
		}

		$this->stampPriority(event: $event, ticket: $ticket);
	}//end handle()

	/**
	 * Store the outage priority, capped by the client's contract, on the event.
	 *
	 * Merge, never replace: another listener may already have modified the data.
	 *
	 * @param ObjectCreatingEvent  $event  The creating event.
	 * @param array<string, mixed> $ticket The ticket data.
	 *
	 * @return void
	 */
	private function stampPriority(ObjectCreatingEvent $event, array $ticket): void {
		$priority = $this->cap->capped(clientId: (string)($ticket['client'] ?? ''), wanted: self::OUTAGE_PRIORITY);
		$event->setModifiedData(array_merge($event->getModifiedData(), ['priority' => $priority]));
	}//end stampPriority()

	/**
	 * Whether the ticket is a request that reports an outage.
	 *
	 * @param array<string, mixed> $ticket The ticket data.
	 *
	 * @return bool True for a request of type `storing`.
	 *
	 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
	 */
	public static function isOutageRequest(array $ticket): bool {
		return ($ticket['ticketType'] ?? '') === 'request' && ($ticket['requestType'] ?? '') === self::OUTAGE_TYPE;
	}//end isOutageRequest()
}//end class
