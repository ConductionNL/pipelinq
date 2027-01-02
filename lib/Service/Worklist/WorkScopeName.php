<?php

/**
 * Pipelinq WorkScopeName.
 *
 * The names of the scopes a work list can show.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Worklist;

/**
 * The scope names of a work list: whose work it shows (REQ-MW-180).
 *
 * @spec openspec/specs/my-work/spec.md
 */
final class WorkScopeName {

	/**
	 * The user's own work.
	 *
	 * @var string
	 */
	public const MINE = 'mine';

	/**
	 * The work of the user's team.
	 *
	 * @var string
	 */
	public const TEAM = 'team';

	/**
	 * Everyone's work.
	 *
	 * @var string
	 */
	public const ORGANISATION = 'organisation';
}//end class
