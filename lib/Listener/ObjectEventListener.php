<?php

/**
 * Pipelinq ObjectEventListener.
 *
 * Listener for OpenRegister object events to trigger Pipelinq notifications and activity.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\ObjectEventHandlerServiceInterface;
use OCA\Pipelinq\Listener\Support\QuietWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Listener for OpenRegister object create/update events.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-events/tasks.md#task-2
 */
class ObjectEventListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ObjectEventHandlerServiceInterface $handlerService The event handler service.
	 */
	public function __construct(
		private ObjectEventHandlerServiceInterface $handlerService,
	) {
	}//end __construct()

	/**
	 * Handle an incoming event.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 * @spec   openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-events/tasks.md#task-2
	 */
	#[Override]
	public function handle(Event $event): void {
		// A lead or ticket a resync re-imports notifies nobody and adds no activity.
		if ((new QuietWrite())->silences(event: $event) === true) {
			return;
		}

		if ($event instanceof ObjectCreatedEvent) {
			$this->handlerService->handleCreated(objectEntity: $event->getObject());
		} elseif ($event instanceof ObjectUpdatedEvent) {
			$this->handlerService->handleUpdated(
				newObject: $event->getNewObject(),
				oldObject: $event->getOldObject()
			);
		}
	}//end handle()
}//end class
