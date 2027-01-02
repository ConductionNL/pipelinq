<?php

/**
 * Pipelinq Handover Node Shell
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the hand-over flow nodes share of the node contract: their id, the
 * palette icon, the scopes they are offered in, and having no configuration.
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
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;

/**
 * Node-contract methods shared by the hand-over nodes (TYPE constant and `$urls` come from the node).
 *
 * @property IURLGenerator $urls Builds the icon URL.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */
trait HandoverNodeShell {

	/**
	 * The node type.
	 *
	 * @return string
	 */
	#[Override]
	public function getId(): string {
		return static::TYPE;
	}//end getId()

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
	 * Run a conversion on each item of the call and collect the results in order.
	 *
	 * @param FlowNodeCall $call    The items.
	 * @param callable     $convert Takes one item and returns the item it leaves with.
	 *
	 * @return array The converted items.
	 */
	private function convertEach(FlowNodeCall $call, callable $convert): array {
		$out = [];
		foreach ($call->items as $item) {
			$out[] = $convert($item);
		}

		return $out;
	}//end convertEach()
}//end trait
