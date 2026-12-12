<?php

/**
 * Pipelinq QuoteLineTotalListener.
 *
 * Before a quote line is stored, the server writes its line total.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;

/**
 * Writes a quote line's `total`: quantity times unit price, less the discount.
 *
 * The quote's subtotal is summed from the same figure (LineRollUp), so the
 * Line total column and the quote's totals cannot disagree.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */
class QuoteLineTotalListener implements IEventListener {

	/**
	 * The figure the quote's own totals are summed from.
	 *
	 * @var LineTotalMath
	 */
	private readonly LineTotalMath $math;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config, which names the quote line schema.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
		$this->math = new LineTotalMath();
	}//end __construct()

	/**
	 * Write the line total into a quote line about to be stored.
	 *
	 * @param Event $event The creating or updating event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', '');
		$entity = $this->entityOf(event: $event);
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$line = array_merge($entity->getObject(), $event->getModifiedData());
		$event->setModifiedData(array_merge($event->getModifiedData(), ['total' => $this->math->quoteLineTotal(line: $line)]));
	}//end handle()

	/**
	 * The line as it will be stored.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event.
	 *
	 * @return ObjectEntityInterface The line.
	 */
	private function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntityInterface {
		if ($event instanceof ObjectCreatingEvent) {
			return $event->getObject();
		}

		return $event->getNewObject();
	}//end entityOf()
}//end class
