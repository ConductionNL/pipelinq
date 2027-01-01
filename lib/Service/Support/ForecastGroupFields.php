<?php

/**
 * Pipelinq ForecastGroupFields.
 *
 * The forecast access-group settings: the config key of each field the admin
 * settings save and read.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\ForecastAccessPolicyInterface;
use OCA\Pipelinq\Kernel\Contracts\SnapshotGenerationServiceInterface;

/**
 * The access-group fields of the forecast settings, in save order.
 */
final class ForecastGroupFields {
	/**
	 * The fields: request name to cast and config key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public const FIELDS = [
		'manager_group' => ['type' => 'string', 'key' => ForecastAccessPolicyInterface::MANAGER_GROUP_KEY],
		'team_groups' => ['type' => 'string', 'key' => SnapshotGenerationServiceInterface::TEAMS_KEY],
	];
}//end class
