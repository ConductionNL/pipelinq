<?php

/**
 * Pipelinq PortalQuoteTicks.
 *
 * Reads the accept ticks and rejection of a portal quote.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Portal\PortalQuotes;
use Throwable;

/**
 * Reads the accept ticks and rejection of a portal quote.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait PortalQuoteTicks {

	/**
	 * The statement fields the client ticked: a true or 'true' answer.
	 *
	 * @return array<int, string>
	 */
	private function ticked(): array {
		$ticked = [];
		foreach (array_keys(PortalQuotes::STATEMENTS) as $field) {
			$value = $this->request->getParam($field);
			if ($value === true || $value === 'true') {
				$ticked[] = $field;
			}
		}

		return $ticked;
	}//end ticked()

	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 */
	private function text(string $name): string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * Count a rejected call for brute-force protection.
	 *
	 * @return void
	 */
	private function registerRejected(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: (string)$this->request->getRemoteAddress());
		} catch (Throwable) {
			// Throttling is best effort.
		}
	}//end registerRejected()
}//end trait
