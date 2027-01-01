<?php

/**
 * Pipelinq PosLinePricingListener.
 *
 * Before a till line is stored, the server writes its VAT and total.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-12-till-server-priced-lines/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Service\PosCart\PosCartObjects;
use OCA\Pipelinq\Service\PosCart\PosLinePricer;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Overwrites the figures of a posTransactionLine being created or changed with the server's.
 *
 * A pre-save hook: the figures go into the same write, so no client-sent
 * taxAmount or lineTotal is ever stored.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-12-till-server-priced-lines/tasks.md#task-1
 */
class PosLinePricingListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * The pricer (and the till service behind it) is resolved from the
	 * container only for a till line: this listener runs on every object
	 * create and update of every app, and building it for the rest is work
	 * nobody asked for.
	 *
	 * @param PosCartObjects     $objects   Knows the till line schema.
	 * @param ContainerInterface $container Builds the pricer for a till line.
	 *
	 * @spec openspec/changes/archive/2026-11-12-till-server-priced-lines/tasks.md#task-1
	 */
	public function __construct(
		private readonly PosCartObjects $objects,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Price a till line on its way into the store.
	 *
	 * @param Event $event The creating or updating event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-12-till-server-priced-lines/tasks.md#task-1
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = $this->entityOf(event: $event);
		if ($this->objects->isLineSchema(schemaId: (string)$entity->getSchema()) === false) {
			return;
		}

		$pricer = $this->container->get(PosLinePricer::class);
		$line   = array_merge($entity->getObject(), $event->getModifiedData());
		$event->setModifiedData(array_merge($event->getModifiedData(), $pricer->figures(line: $line)));
	}//end handle()

	/**
	 * The object being stored.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return ObjectEntityInterface The object.
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntityInterface {
		if ($event instanceof ObjectCreatingEvent) {
			return $event->getObject();
		}

		return $event->getNewObject();
	}//end entityOf()
}//end class
