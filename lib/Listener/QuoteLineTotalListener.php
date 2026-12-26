<?php

/**
 * Pipelinq QuoteLineTotalListener.
 *
 * Stores a quote line's own total (quantity times unit price, less the
 * discount) whenever the line is created or changed, so the Line total column
 * of the quote page and the pdf read it however the line was written. Only the
 * quote form's table computed it before; a line added on the quote page or
 * through the API was stored without one.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\LineTotals\LineTotalMath;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Writes `total` on a quote line that is being stored.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */
class QuoteLineTotalListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig App config, source of the quote line schema id.
	 * @param LineTotalMath $math      The line arithmetic the roll-up uses too.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LineTotalMath $math,
	) {
	}//end __construct()

	/**
	 * Handle an object-creating or -updating event: a quote line gets its total.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = self::entityOf(event: $event);
		if ($this->isQuoteLine(entity: $entity) === false) {
			return;
		}

		$line = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(
			array_merge((array)$event->getModifiedData(), ['total' => $this->math->quoteLineTotal(line: $line)])
		);
	}//end handle()

	/**
	 * The object being saved: the new object of an update, the object of a create.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The save event.
	 *
	 * @return ObjectEntity The object being saved.
	 */
	private static function entityOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ObjectEntity {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end entityOf()

	/**
	 * Whether the object is a sales quote line, by the configured schema.
	 *
	 * @param ObjectEntity $entity The object being saved.
	 *
	 * @return bool True when the quote line schema is set up and the object is of it.
	 */
	private function isQuoteLine(ObjectEntity $entity): bool {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', '');

		return $schema !== '' && (string)$entity->getSchema() === $schema;
	}//end isQuoteLine()
}//end class
