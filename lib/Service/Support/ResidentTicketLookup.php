<?php

/**
 * Pipelinq ResidentTicketLookup.
 *
 * Reads the ticket behind a resident view.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * Reads the ticket behind a resident view.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ResidentTicketLookup {

	/**
	 * Read a ticket as the calling user, or null when absent or not readable.
	 *
	 * @param string $id The ticket id.
	 *
	 * @return mixed The ticket entity, or null.
	 */
	private function findTicket(string $id): mixed {
		$ticket = null;
		if ($id !== '') {
			// OpenRegister's facade reads under the caller's register RBAC
			// (no `_rbac: false`), which is the per-object guard.
			$objectService = $this->objectService();
			try {
				$ticket = $objectService->find(
					id: $id,
					options: new ObjectFindOptions(
						register: $this->tickets->getRegisterId(),
						schema: $this->tickets->getSchemaId()
					)
				);
			} catch (Throwable) {
				$ticket = null;
			}
		}

		return $ticket;
	}//end findTicket()
}//end trait
