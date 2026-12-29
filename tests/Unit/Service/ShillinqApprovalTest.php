<?php

/**
 * Unit tests for ShillinqApproval.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\ShillinqApproval;
use PHPUnit\Framework\TestCase;

/**
 * A Shillinq approval records who approved and when.
 */
class ShillinqApprovalTest extends TestCase {

	/**
	 * The approval keeps the approver and the time exactly as given.
	 *
	 * @return void
	 */
	public function testKeepsWhoApprovedAndWhen(): void {
		$approval = new ShillinqApproval(approvedBy: 'carol', approvedAt: '2026-12-27T09:00:00+00:00');

		$this->assertSame(expected: 'carol', actual: $approval->approvedBy);
		$this->assertSame(expected: '2026-12-27T09:00:00+00:00', actual: $approval->approvedAt);
	}

	/**
	 * An approval cannot be rewritten after it was made.
	 *
	 * @return void
	 */
	public function testTheApprovalCannotBeRewritten(): void {
		$approval = new ShillinqApproval(approvedBy: 'carol', approvedAt: '2026-12-27T09:00:00+00:00');

		$this->expectException(exception: Error::class);
		$approval->approvedBy = 'mallory';
	}
}
