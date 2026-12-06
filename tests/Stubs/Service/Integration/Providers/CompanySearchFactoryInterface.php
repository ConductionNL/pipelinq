<?php

/**
 * Test stand-in for OpenRegister's CompanySearchFactoryInterface.
 *
 * Declares only what pipelinq's CompanyRegistryLeaf calls, with OpenRegister's
 * signature, so the unit suite runs without the OpenRegister app. The real one
 * lives in openregister `lib/Service/Integration/Providers/CompanySearchFactoryInterface.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * Builds a company search.
 */
interface CompanySearchFactoryInterface {
	/**
	 * A search for free text, one page.
	 *
	 * @param string $query The free text.
	 * @param int    $limit The page size.
	 * @param int    $page  The 1-based page.
	 *
	 * @return CompanySearch
	 */
	public function search(string $query, int $limit, int $page): CompanySearch;
}//end interface
