<?php

/**
 * Test stub for OpenRegister's Register entity.
 *
 * Only the id is stubbed, which the retention back-fill reads to scope an object lookup. OpenRegister is not a test-time dependency; the signature follows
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
 * Minimal Register stub exposing its id.
 */
class Register {
	/**
	 * The register id.
	 *
	 * @var int|null
	 */
	private ?int $id = null;

	/**
	 * Set the register id, as the real entity's magic setter does.
	 *
	 * @param int $id The register id.
	 *
	 * @return void
	 */
	public function setId(int $id): void {
		$this->id = $id;
	}//end setId()

	/**
	 * The register id.
	 *
	 * @return int|null The id.
	 */
	public function getId(): ?int {
		return $this->id;
	}//end getId()
}//end class
