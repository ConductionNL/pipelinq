<?php

/**
 * Pipelinq ClientMergeFollowCard.
 *
 * Follows a merged-away client's card to the survivor.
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
use OCA\Pipelinq\Listener\MergeMove;
use Throwable;

/**
 * Follows a merged-away client's card to the survivor.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ClientMergeFollowCard {

	/**
	 * Keep the merged-away record's address book card with a note where it went, or take the note off.
	 *
	 * The card is never deleted during the reversal window, so a reversal links
	 * the restored record to its own card again. A card that cannot be written
	 * is logged; it never stops the merge.
	 *
	 * @param MergeMove $move     The merged-away record and the record that stays.
	 * @param bool      $reversal Whether the merge is being undone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/clients-reversible-merge/tasks.md#2.3
	 */
	private function followCard(MergeMove $move, bool $reversal): void {
		$intoUuid = $move->intoUuid;
		$contactsUid = trim((string)($move->record->getObject()['contactsUid'] ?? ''));
		if ($contactsUid === '') {
			return;
		}

		try {
			if ($reversal === true) {
				$this->card->unmark(contactsUid: $contactsUid);
				return;
			}

			$this->card->mark(contactsUid: $contactsUid, intoUuid: $intoUuid, intoName: $this->nameOf(uuid: $intoUuid));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq merge: the address book card of a merged record could not be updated',
				['uid' => $contactsUid, 'survivor' => $intoUuid, 'reversal' => $reversal, 'error' => $e->getMessage()]
			);
		}
	}//end followCard()

	/**
	 * The name of a record, or its uuid when it has none.
	 *
	 * @param string $uuid The record.
	 *
	 * @return string
	 */
	private function nameOf(string $uuid): string {
		$record = $this->objects->find(id: $uuid, options: new ObjectFindOptions(render: false, audit: false), _rbac: false, _multitenancy: false);
		$name = trim((string)($record?->getObject()['name'] ?? ''));
		if ($name === '') {
			return $uuid;
		}

		return $name;
	}//end nameOf()
}//end trait
