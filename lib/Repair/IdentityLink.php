<?php

/**
 * Pipelinq IdentityLink.
 *
 * One pipelinq object and the Nextcloud contact it was resolved to.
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
 * One pipelinq object and the contactsUid of the Nextcloud contact it was
 * resolved to.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityLink {
	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $object      The raw pipelinq object.
	 * @param string              $contactsUid The resolved contactsUid.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $object,
		public readonly string $contactsUid,
	) {
	}//end __construct()
}//end class
