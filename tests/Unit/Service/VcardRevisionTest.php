<?php

/**
 * Unit tests for VcardRevision.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\VcardRevision;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A vCard REV as an ISO moment: the compact form, the extended form, nothing and garbage.
 */
#[CoversClass(\OCA\Pipelinq\Service\VcardRevision::class)]
class VcardRevisionTest extends TestCase {

	/**
	 * The compact and extended forms convert; empty and unreadable revisions give null.
	 *
	 * @return void
	 */
	public function testToIso(): void {
		$revision = new VcardRevision();

		$this->assertSame(expected: '2026-11-03T09:15:00+00:00', actual: $revision->toIso(rev: ' 20261103T091500Z '));
		$this->assertSame(expected: '2026-11-03T10:15:00+01:00', actual: $revision->toIso(rev: '2026-11-03T10:15:00+01:00'));
		$this->assertNull(actual: $revision->toIso(rev: '  '));
		$this->assertNull(actual: $revision->toIso(rev: 'not a revision'));
	}//end testToIso()
}//end class
