<?php

/**
 * Pipelinq RenewedContractSuccessorAction.
 *
 * OpenRegister lifecycle action on the salesContract `renew` transition: a
 * renewed contract gets a successor draft. Referenced from the salesContract
 * schema's x-openregister-lifecycle.transitions.renew.actions[] in
 * lib/Settings/register.d/96-contract-renewal.json.
 *
 * @category Lifecycle
 * @package  OCA\Pipelinq\Lifecycle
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

namespace OCA\Pipelinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\ContextLifecycleActionInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Pipelinq\Service\ContractSuccessorDrafter;
use Override;

/**
 * Drafts the successor of a contract that moves to `renewed`.
 *
 * Runs whichever way the contract is renewed: from OpenRegister's action list,
 * by a direct status edit, or by the renewal engine's save. The engine also
 * asks for the draft after its save, so the draft is made once: a contract
 * that another contract already names as `predecessorContractRef` is skipped.
 * The contract itself is returned unchanged.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */
class RenewedContractSuccessorAction implements ContextLifecycleActionInterface {
	/**
	 * Constructor.
	 *
	 * @param ContractSuccessorDrafter $drafter Drafts the successor once.
	 */
	public function __construct(
		private ContractSuccessorDrafter $drafter,
	) {
	}//end __construct()

	/**
	 * Draft the successor, unless the contract already has one.
	 *
	 * @param LifecycleActionContext $context The transition's object, stored object and parameters.
	 *
	 * @return array<string,mixed> The incoming object, unchanged.
	 *
	 * @throws \RuntimeException When the draft cannot be saved (the transition then rolls back).
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	#[Override]
	public function execute(LifecycleActionContext $context): array {
		$this->drafter->draftOnce(
			predecessor: $this->predecessor(context: $context)
		);

		return $context->objectData;
	}//end execute()

	/**
	 * The renewed contract as it will be saved, carrying its stored id.
	 *
	 * @param LifecycleActionContext $context The action context.
	 *
	 * @return array<string,mixed>
	 */
	private function predecessor(LifecycleActionContext $context): array {
		$contract = array_merge($context->previousData, $context->objectData);
		$self = $contract['@self'] ?? [];
		$id = (string)($contract['id'] ?? ($contract['uuid'] ?? ''));
		if ($id === '' && is_array($self) === true) {
			$id = (string)($self['id'] ?? ($self['uuid'] ?? ''));
		}

		$contract['id'] = $id;

		return $contract;
	}//end predecessor()
}//end class
