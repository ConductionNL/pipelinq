<?php

/**
 * Test stand-in for OpenRegister's CompanyLookupRun.
 *
 * Declares only what pipelinq's CompanyRegistryLeaf calls, with OpenRegister's
 * signature, so the unit suite runs without the OpenRegister app. The real one
 * lives in openregister `lib/Service/Integration/Providers/CompanyLookupRun.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * Stub: one company lookup operation with its page, in OpenRegister main's shape.
 */
final class CompanyLookupRun {
	/**
	 * Constructor.
	 *
	 * @param string $operation The leaf operation.
	 * @param int    $limit     The page size, 0 for none.
	 * @param int    $page      The 1-based page, 0 for none.
	 */
	public function __construct(
		public readonly string $operation,
		public readonly int $limit = 0,
		public readonly int $page = 0,
	) {
	}//end __construct()
}//end class
