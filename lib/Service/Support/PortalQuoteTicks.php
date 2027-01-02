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

use OCA\Pipelinq\Portal\PortalQuoteStatements;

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
		foreach (array_keys(PortalQuoteStatements::TICKED) as $field) {
			$value = $this->request->getParam($field);
			if ($value === true || $value === 'true') {
				$ticked[] = $field;
			}
		}

		return $ticked;
	}//end ticked()
}//end trait
