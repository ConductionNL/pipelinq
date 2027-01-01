<?php

/**
 * Pipelinq LeadLinePricingListener.
 *
 * Before a lead's product line is stored, the server writes its price.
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
 * @spec openspec/changes/products-price-lists/tasks.md#task-1.4
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\LinePricing\LeadLinePricer;
use OCA\Pipelinq\Service\LinePricing\LeadLineVariantCheck;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;

/**
 * Prices a lead line from the client's price lists before it is written, and
 * refuses a line that names a variant code its product does not carry.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
 */
class LeadLinePricingListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * The pricer and the variant check are resolved from the container only
	 * for a lead line: this listener runs on every object create and update
	 * of every app, and building them for the rest is work nobody asked for.
	 *
	 * @param IAppConfig         $appConfig Holds the lead line schema id.
	 * @param ContainerInterface $container Builds the pricer and the variant check for a lead line.
	 *
	 * @spec openspec/changes/products-price-lists/tasks.md#task-1.4
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#29.1
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Merge the line's price into what will be stored.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatingEvent) {
			$this->priceLine(event: $event, entity: $event->getNewObject(), old: $event->getOldObject()?->getObject());
			return;
		}

		if ($event instanceof ObjectCreatingEvent) {
			$this->priceLine(event: $event, entity: $event->getObject(), old: null);
		}
	}//end handle()

	/**
	 * Price a lead line that is being created or updated.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntity                            $entity The line being written.
	 * @param array<string, mixed>|null               $old    The line before the update, null on create.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 * @spec openspec/specs/product-catalog/spec.md#requirement-a-product-keeps-attributes-and-variants-with-their-own-code-and-price
	 */
	private function priceLine(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity, ?array $old): void {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'leadProduct_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$line    = array_merge((array)$entity->getObject(), $event->getModifiedData());
		$refusal = $this->container->get(LeadLineVariantCheck::class)->refusal(line: $line);
		if ($refusal !== null) {
			$event->setErrors(['message' => $refusal]);
			$event->stopPropagation();
			return;
		}

		$figures = $this->container->get(LeadLinePricer::class)->figures(line: $line, old: $old);
		if ($figures !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $figures));
		}
	}//end priceLine()
}//end class
