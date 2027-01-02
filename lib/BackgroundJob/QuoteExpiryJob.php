<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Service\Quote\QuoteExpiry;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;

/**
 * Expires overdue sent quotes and warns about quotes that expire soon.
 *
 * Runs every two minutes: the work is one filtered list of sent quotes,
 * and a warning goes out once per expiry date.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-expiry-warning
 */
class QuoteExpiryJob extends TimedJob {
	/**
	 * @param ITimeFactory $time   The clock.
	 * @param QuoteExpiry  $expiry The expiry check.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly QuoteExpiry $expiry,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 120);
	}//end __construct()

	/**
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 */
	#[Override]
	protected function run(mixed $argument): void {
		unset($argument);
		$this->expiry->run();
	}//end run()
}//end class
