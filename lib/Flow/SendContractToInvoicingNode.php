<?php

/**
 * Pipelinq Send Contract To Invoicing Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Flow node `pipelinq.send-to-invoicing`: sends each item's running contract
 * to the invoicing app through the declared `send-to-invoicing` handoff and
 * records the invoice on the contract, as the route
 * `POST /api/handoff/contract/{id}/send-to-invoicing` does. The contract's
 * declared `send-to-invoicing` action runs it. Only the contract's owner or a
 * privileged colleague may send it, as on the route; anything but a send
 * fails the step with its reason. Each item leaves carrying its
 * `invoiceReference`.
 *
 * @category Flow
 * @package  OCA\Pipelinq\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use RuntimeException;

/**
 * Sends each item's contract to invoicing.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
 */
class SendContractToInvoicingNode implements ICallFlowNode {

	/**
	 * The node type.
	 */
	public const TYPE = 'pipelinq.send-to-invoicing';

	/**
	 * Constructor.
	 *
	 * @param SemanticHandover  $handover  Sends a contract to invoicing.
	 * @param CrmPrivilegeCheck $privilege The person the run acts for.
	 * @param IL10N             $l10n      Translations.
	 * @param IURLGenerator     $urls      Builds the icon URL.
	 */
	public function __construct(
		private readonly SemanticHandover $handover,
		private readonly CrmPrivilegeCheck $privilege,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string
	 */
	#[Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette name.
	 *
	 * @return string
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Send a contract to invoicing');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Hand a running contract over to the invoicing app, and note the invoice on the contract.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/external.svg');
	}//end getIcon()

	/**
	 * Available in admin and personal flows; a run acts for the person who started it.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return bool
	 */
	#[Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * The node takes no configuration.
	 *
	 * @param array $config The step's configuration.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) — $config required by ICallFlowNode; this node takes no configuration
	 */
	#[Override]
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * Send each item's contract; each item leaves with its `invoiceReference`.
	 *
	 * @param FlowNodeCall $call The items.
	 *
	 * @return array The items, each carrying `invoiceReference`.
	 *
	 * @throws RuntimeException With the reason a contract was not sent.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoverNodeItems is the shared, pure item reader of the handover nodes.
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$uid = $this->privilege->actingUserId();
		if ($uid === '') {
			throw new RuntimeException('unauthorized');
		}

		$out = [];
		foreach ($call->items as $item) {
			$id       = HandoverNodeItems::itemId(item: $item);
			$contract = $this->handover->loadContract(id: $id);
			if ($contract === null) {
				throw new RuntimeException('not-found');
			}

			// Authorise before the status gate, as the route does.
			if ($this->handover->mayActOnContract(uid: $uid, contract: $contract) === false) {
				throw new RuntimeException('forbidden');
			}

			$body  = HandoverNodeItems::succeeded(result: $this->handover->invoice(id: $id, uid: $uid, contract: $contract));
			$out[] = HandoverNodeItems::with(item: $item, fields: ['invoiceReference' => (string)($body['invoiceReference'] ?? '')]);
		}

		return $out;
	}//end execute()
}//end class
