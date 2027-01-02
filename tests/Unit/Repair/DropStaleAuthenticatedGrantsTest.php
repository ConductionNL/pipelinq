<?php

/**
 * Unit tests for DropStaleAuthenticatedGrants.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Kernel\Contracts\RegisterAccessSyncInterface;
use OCA\Pipelinq\Repair\DropStaleAuthenticatedGrants;
use OCA\Pipelinq\Service\Access\StaleAuthenticatedGrants;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The repair step drops the grants and writes the CRM groups again only after a change.
 */
#[CoversClass(DropStaleAuthenticatedGrants::class)]
class DropStaleAuthenticatedGrantsTest extends TestCase {

	/**
	 * Schemas written by the cleanup, and whether the CRM groups are written again.
	 *
	 * @return array<string, array{int, int}>
	 */
	public static function outcomes(): array {
		return [
			'schemas repaired'      => [3, 1],
			'nothing stale'         => [0, 0],
			'openregister missing'  => [-1, 0],
		];
	}//end outcomes()

	/**
	 * The CRM groups are written again only when a schema changed.
	 *
	 * @param int $written The schemas the cleanup wrote.
	 * @param int $syncs   The expected sync calls.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testTheGroupsAreWrittenAgainOnlyAfterAChange(int $written, int $syncs): void {
		$grants = $this->createMock(StaleAuthenticatedGrants::class);
		$grants->expects($this->once())->method('drop')->willReturn($written);
		$access = $this->createMock(RegisterAccessSyncInterface::class);
		$access->expects($this->exactly($syncs))->method('sync')->with(true)->willReturn(1);

		$step = new DropStaleAuthenticatedGrants($grants, $access);
		$step->run($this->createMock(IOutput::class));

		$this->assertNotSame('', $step->getName());
	}//end testTheGroupsAreWrittenAgainOnlyAfterAChange()
}//end class
