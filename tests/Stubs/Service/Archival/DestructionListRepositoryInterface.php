<?php

/**
 * Test stub for OpenRegister's DestructionListRepositoryInterface.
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

namespace OCA\OpenRegister\Service\Archival;

/**
 * Minimal DestructionListRepositoryInterface stub.
 */
interface DestructionListRepositoryInterface {
	/**
	 * The destruction lists, optionally of the given statuses.
	 *
	 * @param array<int, string>|null $statuses The statuses, or null for every status.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\ObjectEntity> The lists.
	 */
	public function findLists(?array $statuses = null): array;

	/**
	 * Whether OpenRegister has a register for destruction lists.
	 *
	 * @return bool True when it does.
	 */
	public function isConfigured(): bool;
}//end interface

