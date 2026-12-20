<?php

/**
 * Pipelinq BrpRetentionContactReset.
 *
 * Clears the BRP fields on a contact after its person expired.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\BackgroundJob\BrpRetentionSweep;
use Throwable;

/**
 * Clears the BRP fields on a contact after its person expired.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BrpRetentionContactReset {

	/**
	 * Reset Contact.verifiedBSN/brpPersoonId once the linked persoon has been deleted.
	 *
	 * Contact.brpPersoonId is preserved (per spec — it may become a dangling pointer);
	 * verifiedBSN is set to false.
	 *
	 * @param BrpRetentionSweep $sweep The retention pass.
	 * @param array{contactId: string, persoonUuid: string} $link The contact UUID and the recently-deleted BrpPersoon UUID.
	 *
	 * @return void
	 */
	private function resetContact(BrpRetentionSweep $sweep, array $link): void {
		$contactId = $link['contactId'];
		try {
			$existing = $sweep->objects->find(
				id: $contactId,
				options: new ObjectFindOptions(register: $sweep->register, schema: $sweep->contactSchema)
			);
			$existingArr = $this->recordToArray(rec: $existing);

			if (empty($existingArr) === true) {
				return;
			}

			if ((string)($existingArr['brpPersonId'] ?? '') !== $link['persoonUuid']) {
				return;
			}

			$existingArr['verifiedBSN'] = false;
			// Per spec REQ-BSN-008-01: brpPersoonId stays (dangling pointer to deleted record).
			$sweep->objects->saveObject(
				object: $existingArr,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $sweep->register, schema: $sweep->contactSchema),
					uuid: $contactId
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BRP retention: contact reset failed',
				['contactId' => $contactId, 'error' => $e->getMessage()]
			);
		}//end try
	}//end resetContact()
}//end trait
