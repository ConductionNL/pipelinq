<?php

/**
 * Pipelinq ObjectEntityData.
 *
 * The data of an OpenRegister object, whether it came back as an entity or an array.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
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
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * An object's data: an array as it is, an entity's getObject(), else what it
 * serialises to, else nothing.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ObjectEntityData {

	/**
	 * The data of an OpenRegister object, whether it came back as an entity or an array.
	 *
	 * @param mixed $object The object.
	 *
	 * @return array<string, mixed> Its data.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private static function data(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			return (array)$object->getObject();
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end data()
}//end trait
