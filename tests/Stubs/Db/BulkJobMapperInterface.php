<?php

/**
 * Test stub for OpenRegister's BulkJobMapperInterface.
 *
 * Declares only the surface pipelinq calls, so unit tests can mock it when
 * OpenRegister is not installed. The real interface wins whenever it is loaded.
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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Minimal BulkJobMapperInterface stub.
 */
interface BulkJobMapperInterface {
	/**
	 * One job.
	 *
	 * @param int $id The job id.
	 *
	 * @return BulkJob The job.
	 */
	public function find(int $id): BulkJob;

	/**
	 * The jobs one user started.
	 *
	 * @param string    $startedBy The actor's uid.
	 * @param ListQuery $query     The page.
	 *
	 * @return BulkJob[] The jobs.
	 */
	public function findJobsOf(string $startedBy, ListQuery $query): array;
}//end interface
