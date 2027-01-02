<?php

/**
 * Test stub for OpenRegister's RegisterSchema value.
 *
 * The register and schema pair that names one magic table. OpenRegister is not a test-time dependency; the signature follows
 * openregister main.
 *
 * @category Test
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * A register and one of its schemas.
 */
final class RegisterSchema {
	/**
	 * Constructor.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 */
	public function __construct(
		public readonly Register $register,
		public readonly Schema $schema,
	) {
	}//end __construct()
}//end class
