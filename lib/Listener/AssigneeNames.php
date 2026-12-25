<?php

/**
 * Pipelinq AssigneeNames.
 *
 * The display name a client may read for a ticket's assignee.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCP\IUserManager;

/**
 * Resolves a ticket assignee to the display name a client may read, shared by
 * TicketHandlerNameListener (first name) and TicketAssignmentsListener (full
 * name). An assignee that is no Nextcloud user (an agent), or whose display
 * name says no more than its uid, has none, so the uid never reaches a client.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
class AssigneeNames {

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves the assignee to a user.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The assignee's display name, or '' when there is none a client may read.
	 *
	 * @param mixed $assignee The ticket's assignee (a Nextcloud uid, or an agent).
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function displayName(mixed $assignee): string {
		if (is_string($assignee) === false || trim($assignee) === '') {
			return '';
		}

		$user = $this->userManager->get(trim($assignee));
		if ($user === null) {
			return '';
		}

		$display = trim($user->getDisplayName());
		if ($display === $user->getUID()) {
			return '';
		}

		return $display;
	}//end displayName()
}//end class
