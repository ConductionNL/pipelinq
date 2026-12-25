<?php

/**
 * Pipelinq ResidentObjectService.
 *
 * The OpenRegister object service of the resident view.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * The OpenRegister object service of the resident view.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ResidentObjectService {

	/**
	 * OpenRegister's object facade, which reads under the caller's RBAC.
	 *
	 * @return ObjectServiceInterface The facade.
	 */
	private function objectService(): ObjectServiceInterface {
		return $this->tickets->getObjectService();
	}//end objectService()
}//end trait
