<?php

/**
 * Test stub for OpenRegister's BulkJob.
 *
 * Declares only the surface pipelinq calls, so unit tests can mock it when
 * OpenRegister is not installed. The real class wins whenever it is loaded.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Minimal BulkJob stub.
 */
class BulkJob {
	/**
	 * The uid that started the job.
	 *
	 * @return string The uid.
	 */
	public function getStartedBy(): string {
		return '';
	}//end getStartedBy()

	/**
	 * The job as OpenRegister serialises it.
	 *
	 * @return array<string, mixed> The job.
	 */
	public function jsonSerialize(): array {
		return [];
	}//end jsonSerialize()
}//end class
