<?php

/**
 * BsnErasableInterface
 *
 * The public surface of BsnErasableInterface that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use SensitiveParameter;

/**
 * Something that stores rows keyed by a BSN hash and can delete them all (AVG art. 17).
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */
interface BsnErasableInterface {

	/**
	 * Delete every row stored for a BSN.
	 *
	 * @param string $rawBsn Raw BSN of the citizen exercising the right to erasure.
	 *
	 * @return int Number of rows deleted.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	public function erase(
		#[SensitiveParameter]
		string $rawBsn,
	): int;
}//end interface
