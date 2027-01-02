<?php

/**
 * Pipelinq ResolvesObjectService.
 *
 * OpenRegister's ObjectService for a repair step, or a warning that skips it.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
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
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCP\Migration\IOutput;
use Throwable;

/**
 * Resolves OpenRegister's ObjectService from the host's container, warning
 * with the host class's short name when OpenRegister is unavailable. The host
 * class provides a ContainerInterface `$container` property.
 *
 * @spec exclude shared plumbing of the repair steps that use it, no spec surface of its own.
 */
trait ResolvesObjectService {
	/**
	 * The OpenRegister ObjectService, or null (warned) when it is unavailable.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return object|null The service.
	 *
	 * @spec exclude shared plumbing of the repair steps that use it, no spec surface of its own.
	 */
	private function objectServiceFor(IOutput $output): object|null {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			$output->warning(
				substr(strrchr(self::class, '\\'), 1) . ': OpenRegister ObjectService unavailable, skipping (' . $e->getMessage() . ')'
			);
			return null;
		}
	}//end objectServiceFor()
}//end trait
