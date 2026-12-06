<?php

/**
 * Test stand-in for OpenRegister's OpenCorporatesSearchInterface.
 *
 * Declares only what pipelinq's CompanyRegistryLeaf calls, with OpenRegister's
 * signature, so the unit suite runs without the OpenRegister app. The real one
 * lives in openregister `lib/Service/Integration/Providers/OpenCorporatesSearchInterface.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The OpenCorporates leaf.
 */
interface OpenCorporatesSearchInterface {
	/**
	 * Search OpenCorporates.
	 *
	 * @param CompanySearch $search The search.
	 *
	 * @return array<string,mixed>
	 */
	public function searchCompanies(CompanySearch $search): array;
}//end interface
