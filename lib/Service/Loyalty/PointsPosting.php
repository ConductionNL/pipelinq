<?php

/**
 * Pipelinq PointsPosting.
 *
 * The points to credit or debit on one account, and the redemption a debit belongs to.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Loyalty
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Loyalty;

/**
 * The points to credit or debit on one account, and the redemption a debit belongs to.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 */
class PointsPosting {
	/**
	 * Constructor.
	 *
	 * @param string      $accountId    The account UUID.
	 * @param int         $amount       Positive integer points.
	 * @param string|null $redemptionId The Redemption UUID of a debit, null for a credit.
	 */
	public function __construct(
		public readonly string $accountId,
		public readonly int $amount,
		public readonly ?string $redemptionId=null,
	) {
	}//end __construct()
}//end class
