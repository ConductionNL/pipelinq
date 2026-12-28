<?php

/**
 * Pipelinq IdentityRecord.
 *
 * One object to save in an identity collection, and the UUID to save it under.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

/**
 * One object to save in an identity collection, and the UUID to save it
 * under (null for a new object).
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityRecord {
	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $object The object to save.
	 * @param string|null         $uuid   The UUID to save it under, or null for a new object.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $object,
		public readonly ?string $uuid=null,
	) {
	}//end __construct()
}//end class
