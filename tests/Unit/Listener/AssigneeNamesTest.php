<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\AssigneeNames;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An assignee reads as its display name, never as its uid.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
#[CoversClass(\OCA\Pipelinq\Listener\AssigneeNames::class)]
class AssigneeNamesTest extends TestCase {

	/**
	 * A user with a display name reads as it; no user, a uid-only name or no assignee read as ''.
	 *
	 * @return void
	 */
	public function testOnlyADisplayNameAClientMayReadComesBack(): void {
		$users = [];
		foreach (['jules' => ' Jules Bakker ', 'bare' => 'bare'] as $uid => $display) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getDisplayName')->willReturn($display);
			$users[$uid] = $user;
		}

		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));
		$names = new AssigneeNames($manager);

		$this->assertSame('Jules Bakker', $names->displayName(assignee: ' jules '));
		foreach (['bare', 'agent-7', '', '  ', null, ['jules']] as $assignee) {
			$this->assertSame('', $names->displayName(assignee: $assignee));
		}
	}//end testOnlyADisplayNameAClientMayReadComesBack()
}//end class
