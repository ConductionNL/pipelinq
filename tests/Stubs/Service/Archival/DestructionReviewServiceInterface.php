<?php

/**
 * Test stub for OpenRegister's DestructionReviewServiceInterface.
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
 * Minimal DestructionReviewServiceInterface stub.
 */
interface DestructionReviewServiceInterface {
	/**
	 * The entries of a destruction list.
	 *
	 * @param array<string, mixed> $listData The list's stored data.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	public function entries(array $listData): array;
}//end interface

