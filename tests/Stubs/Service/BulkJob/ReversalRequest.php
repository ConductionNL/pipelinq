<?php

/**
 * Test stub for OpenRegister's ReversalRequest.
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
 * Minimal ReversalRequest stub.
 */
final class ReversalRequest {
	/**
	 * Constructor.
	 *
	 * @param BulkJob     $original      The job to reverse.
	 * @param string      $actorUid      The acting user.
	 * @param string|null $justification The reason.
	 */
	public function __construct(
		public readonly BulkJob $original,
		public readonly string $actorUid,
		public readonly ?string $justification = null,
	) {
	}//end __construct()
}//end class
