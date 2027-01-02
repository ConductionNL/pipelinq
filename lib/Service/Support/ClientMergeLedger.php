<?php

/**
 * Pipelinq ClientMergeLedger.
 *
 * Moves party references of a merged-away client onto the survivor.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Pipelinq\Kernel\Contracts\PartyReferencesInterface;
use OCA\Pipelinq\Listener\MergeMove;

/**
 * Moves party references of a merged-away client onto the survivor.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ClientMergeLedger {

	/**
	 * Move the merged-away party's references onto the survivor and keep the ledger on the merged-away record.
	 *
	 * @param MergeMove $move      The merged-away record and the survivor.
	 * @param string    $partyType The party type.
	 *
	 * @return void
	 */
	private function moveForward(MergeMove $move, string $partyType): void {
		$moved = $this->mover->move(partyType: $partyType, fromUuid: $move->fromUuid, intoUuid: $move->intoUuid);
		$this->objects->patchObject(
			new ObjectPatch(
				objectId: $move->fromUuid,
				data: [PartyReferencesInterface::LEDGER_FIELD => $moved]
			),
			_rbac: false,
			_multitenancy: false
		);
		$this->followCard(move: $move, reversal: false);
	}//end moveForward()

	/**
	 * Move the references in the merged-away record's ledger back, logging rows that changed since.
	 *
	 * @param ObjectsMergedEvent $event The reversal.
	 * @param MergeMove          $move  The merged-away record and the survivor.
	 *
	 * @return void
	 */
	private function moveBack(ObjectsMergedEvent $event, MergeMove $move): void {
		$ledger = $this->mergeLedger(record: $move->record);

		$result = $this->mover->restore(ledger: $ledger, fromUuid: $move->fromUuid, intoUuid: $move->intoUuid);
		foreach ($result['skipped'] as $skipped) {
			$this->logger->warning(
				'Pipelinq merge: a row changed since the merge was not moved back',
				['mergedFrom' => $move->fromUuid, 'survivor' => $move->intoUuid, 'operation' => $event->getMergeOperationId()] + $skipped
			);
		}

		$this->objects->patchObject(
			new ObjectPatch(objectId: $move->fromUuid, data: [PartyReferencesInterface::LEDGER_FIELD => null]),
			_rbac: false,
			_multitenancy: false
		);
		$this->followCard(move: $move, reversal: true);
	}//end moveBack()

	/**
	 * The merge ledger stored on the merged-away record.
	 *
	 * @param ObjectEntityInterface $record The merged-away record.
	 *
	 * @return array<mixed>
	 */
	private function mergeLedger(ObjectEntityInterface $record): array {
		$ledger = $record->getObject()[PartyReferencesInterface::LEDGER_FIELD] ?? [];
		if (is_array($ledger) === false) {
			$ledger = [];
		}

		return $ledger;
	}//end mergeLedger()
}//end trait
