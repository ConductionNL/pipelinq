<?php

/**
 * Test stand-in for OpenRegister's BRP person leaf contract.
 *
 * Declares only the method pipelinq calls (HaalCentraalClient::lookupPersoon
 * through lookupByBsn), with OpenRegister's signature, so the unit suite can
 * mock the leaf without the OpenRegister app. The real interface lives in
 * openregister `lib/Service/Integration/Providers/BrpPersonProviderInterface.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The methods of OpenRegister's BrpPersonProvider that pipelinq uses.
 */
interface BrpPersonProviderInterface {
	/**
	 * Look up a single person by BSN through the `brp-haalcentraal` source.
	 *
	 * @param string $bsn The 9-digit Burgerservicenummer.
	 *
	 * @return array<string,mixed> `{ results, total, meta }`, or `{ unavailable, cause, results, total }`.
	 */
	public function lookupByBsn(string $bsn): array;
}//end interface
