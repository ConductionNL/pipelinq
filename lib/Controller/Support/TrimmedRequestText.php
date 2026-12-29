<?php

/**
 * Pipelinq TrimmedRequestText.
 *
 * A trimmed string parameter of the request.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

/**
 * Reads a request parameter as trimmed text. The using class provides `$request`.
 *
 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
 */
trait TrimmedRequestText {
	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
	 */
	private function text(string $name): string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end trait
