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
	 * Constructor.
	 *
	 * @param string  $message What was refused, for the administrator.
	 * @param integer $status  The HTTP status: 400, 409 or 503.
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function __construct(string $message, private int $status) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * The HTTP status that answers the refusal.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function getStatus(): int {
		return $this->status;
	}//end getStatus()
}//end class
