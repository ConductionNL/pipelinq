<?php

/**
 * Pipelinq TicketSatisfactionListener.
 *
 * Keeps on a ticket the customer's rating from the satisfaction survey about
 * it, so the client portal can show this month's satisfaction.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-the-customers-rating-of-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * On the creation of a survey response about a record (`linkedEntityId`) with
 * an `averageRating` (1 to 5), queues that record; the deferred work writes the
 * rating to the ticket's `satisfaction` when the record is a ticket. A later
 * response replaces it. No answer text, NPS score or contact is copied.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-the-customers-rating-of-it
 */
class TicketSatisfactionListener implements IEventListener, DeferredObjectWork {
	use \OCA\Pipelinq\Service\Support\TicketSatisfactionWork;

	/**
	 * Identifies this listener's entries in the deferral job.
	 *
	 * @var string
	 */
	public const HANDLER_KEY = 'ticket-satisfaction';

	/**
	 * The ticket property that holds the customer's rating.
	 *
	 * @var string
	 */
	public const FIELD = 'satisfaction';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads and saves the rated ticket.
	 * @param IAppConfig              $appConfig     The app configuration (register, schemas).
	 * @param ListenerDeferralService $deferral      Runs the write after the response's save.
	 * @param LoggerInterface         $logger        Logs a ticket that could not be stamped.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly ListenerDeferralService $deferral,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the rated record when a survey response with a rating is created.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-the-customers-rating-of-it
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		try {
			$entry = $this->entryFor(entity: $event->getObject());
			if ($entry === null) {
				return;
			}

			$this->deferral->defer(
				jobClass: DeferredObjectListenerJob::class,
				entry: $entry,
				dedupeKey: self::HANDLER_KEY . '|' . $entry['uuid']
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketSatisfactionListener: the rating could not be queued; the response is unaffected',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

}//end class
