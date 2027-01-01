<?php

/**
 * Test stub for OpenRegister's ArchivistRole.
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
 * Minimal ArchivistRole stub.
 */
final class ArchivistRole {
	public const GROUP = 'archivaris';

	/**
	 * Constructor.
	 *
	 * @param \OCP\IGroupManager $groupManager Answers group membership and the administrator role.
	 */
	public function __construct(private readonly \OCP\IGroupManager $groupManager) {
	}//end __construct()

	/**
	 * Whether a user is an archivist or a Nextcloud administrator.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool
	 */
	public function isArchivistOrAdmin(string $uid): bool {
		return $this->groupManager->isInGroup($uid, self::GROUP) === true || $this->groupManager->isAdmin($uid) === true;
	}//end isArchivistOrAdmin()
}//end class

