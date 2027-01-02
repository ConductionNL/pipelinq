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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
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
	 * verifiedBSN is set to false. A contact the BRP reported deceased (`deceasedOn`)
	 * is deleted instead: its retention ran from the date of death (REQ-BSN-008-03).
	 *
	 * @param BrpRetentionSweep $sweep The retention pass.
	 * @param array{contactId: string, persoonUuid: string} $link The contact UUID and the recently-deleted BrpPersoon UUID.
	 *
	 * @return void
	 */
	private function resetContact(BrpRetentionSweep $sweep, array $link): void {
		$contactId = $link['contactId'];
		try {
			$existingArr = $this->contactPointingAt(sweep: $sweep, link: $link);
			if ($existingArr === null) {
				return;
			}

			if ((string)($existingArr['deceasedOn'] ?? '') !== '') {
				$this->deleteContact(sweep: $sweep, contactId: $contactId);
				return;
			}

			$this->saveUnverified(sweep: $sweep, contact: ['id' => $contactId, 'data' => $existingArr]);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BRP retention: contact reset failed',
				['contactId' => $contactId, 'error' => $e->getMessage()]
			);
		}//end try
	}//end resetContact()

	/**
	 * Delete a contact the BRP reported deceased (REQ-BSN-008-03).
	 *
	 * @param BrpRetentionSweep $sweep     The retention pass.
	 * @param string            $contactId The contact UUID.
	 *
	 * @return void
	 */
	private function deleteContact(BrpRetentionSweep $sweep, string $contactId): void {
		$this->eraseRelatedRecords(contactId: $contactId);
		$sweep->objects->setRegister($sweep->register)
			->setSchema($sweep->contactSchema)
			->deleteObject(new ObjectDeletion(uuid: $contactId));
	}//end deleteContact()

	/**
	 * Save the contact with verifiedBSN off; brpPersonId stays (REQ-BSN-008-01: a dangling pointer to the deleted record).
	 *
	 * @param BrpRetentionSweep                           $sweep   The retention pass.
	 * @param array{id: string, data: array<string, mixed>} $contact The contact UUID and its data.
	 *
	 * @return void
	 */
	private function saveUnverified(BrpRetentionSweep $sweep, array $contact): void {
		$data = $contact['data'];
		$data['verifiedBSN'] = false;
		$sweep->objects->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $sweep->register, schema: $sweep->contactSchema),
				uuid: $contact['id']
			)
		);
	}//end saveUnverified()

	/**
	 * The contact when it still points at the deleted persoon, else null.
	 *
	 * @param BrpRetentionSweep $sweep The retention pass.
	 * @param array{contactId: string, persoonUuid: string} $link The contact UUID and the deleted BrpPersoon UUID.
	 *
	 * @return array<string, mixed>|null The contact data, or null when it is gone or points elsewhere.
	 */
	private function contactPointingAt(BrpRetentionSweep $sweep, array $link): ?array {
		$existing = $sweep->objects->find(
			id: $link['contactId'],
			options: new ObjectFindOptions(register: $sweep->register, schema: $sweep->contactSchema)
		);
		$existingArr = $this->recordToArray(rec: $existing);
		if (empty($existingArr) === true || (string)($existingArr['brpPersonId'] ?? '') !== $link['persoonUuid']) {
			return null;
		}

		return $existingArr;
	}//end contactPointingAt()

	/**
	 * Erase or pseudonymise the records that point at a deceased contact, before the contact goes.
	 *
	 * @param string $contactId The contact's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	abstract protected function eraseRelatedRecords(string $contactId): void;
}//end trait
