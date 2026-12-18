<?php

/**
 * Pipelinq LinePricingListenerRegistrar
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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners for the line pricing and total listeners of POS, lead and quote lines.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class LinePricingListenerRegistrar {
	/**
	 * Register the listeners, in the order their handlers run.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context): void {

		// A till line gets its VAT and total from the server before it is stored (till-server-priced-lines).
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $lineEvent) {
			$context->registerEventListener(event: $lineEvent, listener: PosLinePricingListener::class);
			// A lead line takes its price from the client's price lists unless it was typed (products-price-lists D3, D4).
			$context->registerEventListener(event: $lineEvent, listener: LeadLinePricingListener::class);
			// A quote line stores its own total, however it was written (product-catalog-quoting, Line item discount calculation).
			$context->registerEventListener(event: $lineEvent, listener: QuoteLineTotalListener::class);
		}
	}//end register()
}//end class
