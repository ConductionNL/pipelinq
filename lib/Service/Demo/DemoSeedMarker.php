<?php

/**
 * Pipelinq DemoSeedMarker.
 *
 * The marker every demo seeder puts on the lookup field of an object it seeds.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Demo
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
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Demo;

/**
 * The marker that tells a seeded demo object from a real one.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */
final class DemoSeedMarker {
	/**
	 * Marker prefix carried by every seeded object's lookup field. Nothing
	 * without it is ever deleted.
	 *
	 * @var string
	 */
	public const PREFIX = '[Demo]';
}//end class
