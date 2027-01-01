<?php

/**
 * Pipelinq BulkScope.
 *
 * Which jobs the Bulk changes page lists, and the moment its undo windows are compared with.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BulkJob;

use DateTimeInterface;

/**
 * The register and schemas whose jobs the page lists, and the moment to compare undo windows with.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
final class BulkScope {
	/**
	 * Constructor.
	 *
	 * @param string            $register The register id.
	 * @param array<int, string> $schemas  The client and contact schema ids.
	 * @param DateTimeInterface $now      The moment the undo window is compared with.
	 */
	public function __construct(
		public readonly string $register,
		public readonly array $schemas,
		public readonly DateTimeInterface $now,
	) {
	}//end __construct()
}//end class
