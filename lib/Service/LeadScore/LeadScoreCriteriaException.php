<?php

/**
 * Pipelinq LeadScoreCriteriaException.
 *
 * A refused save of the lead score criteria, with the HTTP status that
 * answers it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\LeadScore
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\LeadScore;

use RuntimeException;

/**
 * A refused save of the lead score criteria.
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
class LeadScoreCriteriaException extends RuntimeException {
	/**
	 * A refusal and the HTTP status that answers it: 400 for an invalid set,
	 * 409 for a criterion OpenRegister cannot count yet, 503 when the lead
	 * schema cannot be reached or saved.
	 *
	 * @param string  $message    What was refused, in English; the page translates it.
	 * @param integer $httpStatus The HTTP status.
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function __construct(string $message, public readonly int $httpStatus) {
		parent::__construct(message: $message, code: $httpStatus);
	}//end __construct()
}//end class
