<?php

/**
 * Pipelinq UndoRequest.
 *
 * One user undoing one of their bulk changes.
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

/**
 * The user, the bulk job and the reason of one undo.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
final class UndoRequest {
	/**
	 * Constructor.
	 *
	 * @param string $uid    The user.
	 * @param int    $id     The bulk job id.
	 * @param string $reason The reason.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly int $id,
		public readonly string $reason,
	) {
	}//end __construct()
}//end class
