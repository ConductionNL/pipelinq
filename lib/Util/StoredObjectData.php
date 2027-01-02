<?php

/**
 * Pipelinq StoredObjectData.
 *
 * The data of an OpenRegister row, whether it came back as an array or as an entity.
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
 * Row data reader for the quote services.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
 */
trait StoredObjectData {

	/**
	 * An object's data, whether OpenRegister returned an array or an entity.
	 *
	 * @param mixed $row The object.
	 *
	 * @return array<string, mixed> Its data, with the entity's uuid as `id` when it has none.
	 */
	private static function dataOf(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		$data = (array) $row->getObject();
		if (isset($data['id']) === false && method_exists($row, 'getUuid') === true) {
			$data['id'] = $row->getUuid();
		}

		return $data;
	}//end dataOf()
}//end trait
