<?php

/**
 * Pipelinq competitor watch settings
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * The egress source key and the default batch size of the competitor watches.
 *
 * The controller, the occ command and the flow node need these values but not
 * the watch contract itself, so they live here and those callers no longer
 * depend on the contract for a string and a number.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Constants only, no functional requirement.
 */
final class CompetitorWatchSettings {

	/**
	 * App-config key naming the OpenConnector source competitor reads leave
	 * through.
	 *
	 * @var string
	 */
	public const SOURCE_KEY = 'competitor.egress_source';

	/**
	 * Watches run in one pass, at most.
	 *
	 * @var int
	 */
	public const DEFAULT_LIMIT = 25;
}//end class
