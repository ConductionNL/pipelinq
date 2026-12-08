<?php

/**
 * Contract of LeadScoreCriteriaService
 *
 * The public surface of LeadScoreCriteriaService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaException;

/**
 * Contract of LeadScoreCriteriaService.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface LeadScoreCriteriaServiceInterface {

	/**
	 * The criteria in force: the stored ones, or the defaults.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int}
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function current(): array;

	/**
	 * Store the criteria, put them in the lead schema's score calculation
	 * and queue the recalculation of the open leads.
	 *
	 * @param array<string, mixed> $data   The submitted criteria.
	 * @param string               $userId The administrator saving them.
	 *
	 * @return array<string, mixed> The set as stored, with `recalculation`: `queued` or `on-next-save`.
	 *
	 * @throws LeadScoreCriteriaException When the set is invalid (400), needs an operator OpenRegister
	 *                                    lacks (409) or the lead schema cannot be updated (503).
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function save(array $data, string $userId): array;
}//end interface
