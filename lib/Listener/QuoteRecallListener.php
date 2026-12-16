<?php

/**
 * Pipelinq QuoteRecallListener.
 *
 * A sent quote taken back to draft ("Take back to edit", the lifecycle's
 * backToDraft) loses its sent date and its expiry date, so the next send
 * stamps fresh ones and the quote page reads "Not yet sent" again.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Clears sentAt and expiresAt when a quote moves from sent back to draft.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteRecallListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config, source of the quote schema id.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Handle an object-updating event: a recalled quote loses its dates.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$entity = $event->getNewObject();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$data = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$old  = (array)($event->getOldObject()?->getObject() ?? []);
		if ((string)($old['status'] ?? '') !== 'sent' || (string)($data['status'] ?? '') !== 'draft') {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(
			array_merge((array)$event->getModifiedData(), ['sentAt' => null, 'expiresAt' => null])
		);
	}//end handle()
}//end class
