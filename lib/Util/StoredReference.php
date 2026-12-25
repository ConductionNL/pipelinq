<?php

/**
 * Pipelinq StoredReference.
 *
 * A stored user or object reference as a plain id.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

/**
 * Reference reader for the quote services and listeners.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
 */
trait StoredReference {

	/**
	 * A stored reference as a plain id.
	 *
	 * @param mixed $value A string, or an array carrying `id` or `uuid`.
	 *
	 * @return string The id, or '' when there is none.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? '');
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end reference()
}//end trait
