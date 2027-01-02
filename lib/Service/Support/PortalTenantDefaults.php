<?php

/**
 * Pipelinq portal tenant defaults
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
 * The tenant id a single-tenant portal uses.
 *
 * The portal admin and resident view controllers need this id but not the
 * tenant contract for it, so it lives here and those callers no longer
 * depend on the contract for a string.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Constants only, no functional requirement.
 */
final class PortalTenantDefaults {

	/**
	 * The default tenant id for single-tenant instances.
	 *
	 * @var string
	 */
	public const DEFAULT_TENANT = 'default';
}//end class
