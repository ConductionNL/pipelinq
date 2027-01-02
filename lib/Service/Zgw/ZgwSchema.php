<?php

/**
 * Pipelinq ZgwSchema.
 *
 * The slugs of the register schemas the ZGW notification code reads and writes.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Zgw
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
 * @spec exclude Schema slugs, no functional requirement of their own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Zgw;

/**
 * Schema slugs of the ZGW register objects.
 *
 * @spec exclude Schema slugs, no functional requirement of their own.
 */
final class ZgwSchema {

	/**
	 * The notification endpoint schema.
	 *
	 * @var string
	 */
	public const ENDPOINT = 'zgwEndpoint';

	/**
	 * The notification subscription (abonnement) schema.
	 *
	 * @var string
	 */
	public const SUBSCRIPTION = 'nrcAbonnement';

	/**
	 * The resource mapping schema.
	 *
	 * @var string
	 */
	public const MAPPING = 'zgwResourceMapping';
}//end class
