<?php

/**
 * Test-only mirror of OpenRegister's FileTarget, loaded when OpenRegister itself is absent.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Test stub of an OpenRegister value object; behaviour owned by OpenRegister.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object a file goes to, and its register when the object does not name it.
 */
final class FileTarget {

	/**
	 * @param ObjectEntity|string $object     The object, or its id.
	 * @param int|string|null     $registerId The register, when the object does not name it.
	 */
	public function __construct(
		public readonly ObjectEntity|string $object,
		public readonly int|string|null $registerId=null,
	) {
	}//end __construct()
}//end class
