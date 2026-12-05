<?php

/**
 * Pipelinq ContractSuccessorDrafter.
 *
 * Drafts the successor of a renewed contract once. Both the renew lifecycle
 * action (RenewedContractSuccessorAction) and the renewal engine ask for it,
 * and a renewal by the engine passes through both, so the draft is skipped
 * when a contract already names the renewed one as `predecessorContractRef`.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use RuntimeException;

/**
 * Drafts a renewed contract's successor, unless it already has one.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */
class ContractSuccessorDrafter {
	/**
	 * Constructor.
	 *
	 * @param ContractService $contractService Contract drafting and storage.
	 */
	public function __construct(
		private ContractService $contractService,
	) {
	}//end __construct()

	/**
	 * Draft the successor of a renewed contract, unless it already has one.
	 *
	 * @param array<string,mixed> $predecessor The renewed contract.
	 *
	 * @return bool True when a draft was saved, false when one already existed.
	 *
	 * @throws RuntimeException When the predecessor has no id or the draft cannot be saved.
	 */
	public function draftOnce(array $predecessor): bool {
		$predecessorId = (string)($predecessor['id'] ?? ($predecessor['uuid'] ?? ''));
		if ($predecessorId === '') {
			throw new RuntimeException('A renewed contract without an id cannot get a successor draft.');
		}

		if ($this->hasSuccessor(predecessorId: $predecessorId) === true) {
			return false;
		}

		$successor = $this->contractService->buildSuccessorDraft(predecessor: $predecessor);
		if ($this->contractService->save(data: $successor) === null) {
			throw new RuntimeException('The successor draft of the renewed contract could not be saved.');
		}

		return true;
	}//end draftOnce()

	/**
	 * Whether a contract already names this one as its predecessor.
	 *
	 * @param string $predecessorId The renewed contract's id.
	 *
	 * @return bool
	 */
	private function hasSuccessor(string $predecessorId): bool {
		foreach ($this->contractService->loadAll() as $contract) {
			if ((string)($contract['predecessorContractRef'] ?? '') === $predecessorId) {
				return true;
			}
		}

		return false;
	}//end hasSuccessor()
}//end class
