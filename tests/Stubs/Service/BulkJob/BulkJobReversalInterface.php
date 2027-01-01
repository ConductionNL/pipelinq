<?php

/**
 * Test stub for OpenRegister's BulkJobReversalInterface.
 *
 * Declares only the surface pipelinq calls, so unit tests can mock it when
 * OpenRegister is not installed. The real one wins whenever it is loaded.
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

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;

/**
 * Minimal BulkJobReversalInterface stub.
 */
interface BulkJobReversalInterface {
	/**
	 * Start the reversal of a job.
	 *
	 * @param ReversalRequest $request The reversal.
	 *
	 * @return BulkJob The previewed reversal job.
	 */
	public function reverse(ReversalRequest $request): BulkJob;
}//end interface
