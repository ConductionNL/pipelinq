<?php

/**
 * Pipelinq Convert Request To Case Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Flow node `pipelinq.convert-to-case`: converts each item's request ticket
 * into a case through the declared `convert-to-case` handoff, as the route
 * `POST /api/handoff/request/{id}/convert-to-case` does. The request ticket's
 * declared `convert-to-case` action runs it. The action's inputs carry the
 * chosen case type and the two choices (`keepOpen`, `informCustomer`). Only a
 * person with the CRM privilege may convert, as on the route; anything but a
 * conversion fails the step with its reason. Each item leaves carrying its
 * `caseReference`.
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
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\IL10N;
use OCP\IURLGenerator;
use Override;
use RuntimeException;

/**
 * Converts each item's request ticket into a case.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */
class ConvertRequestToCaseNode implements ICallFlowNode {

	use HandoverNodeShell;

	/**
	 * The node type.
	 */
	public const TYPE = 'pipelinq.convert-to-case';

	/**
	 * Constructor.
	 *
	 * @param SemanticHandover  $handover  Converts a request into a case.
	 * @param CrmPrivilegeCheck $privilege The person the run acts for, and whether they hold the CRM privilege.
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
	 * The palette name.
	 *
	 * @return string
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Convert a request to a case');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Hand a request over to the case app as a new case, and note the case on the request.');
	}//end getDescription()

	/**
	 * Convert each item's request; each item leaves with its `caseReference`.
	 *
	 * @param FlowNodeCall $call The items, and the action's inputs in the context.
	 *
	 * @return array The items, each carrying `caseReference`.
	 *
	 * @throws RuntimeException With the reason a request was not converted.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoverNodeItems is the shared, pure item reader of the handover nodes.
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		if ($this->privilege->refusal() !== null) {
			throw new RuntimeException('Only a CRM colleague can convert a request to a case.');
		}

		$inputs = (array)($call->context['inputs'] ?? []);

		return $this->convertEach(
			call: $call,
			convert: fn (mixed $item): array => $this->convertItem(item: $item, inputs: $inputs)
		);
	}//end execute()

	/**
	 * Convert one item's request and return the item with its `caseReference`.
	 *
	 * @param mixed $item   The flow item.
	 * @param array $inputs The action's inputs.
	 *
	 * @return array The item carrying `caseReference`.
	 *
	 * @throws RuntimeException With the reason the request was not converted.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoverNodeItems is the shared, pure item reader of the handover nodes.
	 */
	private function convertItem(mixed $item, array $inputs): array {
		$id      = HandoverNodeItems::itemId(item: $item);
		$request = $this->handover->loadRequestTicket(id: $id);
		if ($request === null) {
			throw new RuntimeException('not-found');
		}

		$body = HandoverNodeItems::succeeded(result: $this->handover->convert(...$this->options(inputs: $inputs, id: $id, request: $request)));
		return HandoverNodeItems::with(item: $item, fields: ['caseReference' => (string)($body['caseReference'] ?? '')]);
	}//end convertItem()

	/**
	 * The handover call's named arguments: the request id and the conversion the inputs name.
	 *
	 * @param array  $inputs  The action's inputs.
	 * @param string $id      The request id.
	 * @param array  $request The loaded request ticket.
	 *
	 * @return array The named arguments of the handover call.
	 */
	private function options(array $inputs, string $id, array $request): array {
		return [
			'id'         => $id,
			'conversion' => [
				'request'        => $request,
				'caseType'       => (string)($inputs['caseType'] ?? ''),
				'keepOpen'       => filter_var(($inputs['keepOpen'] ?? false), FILTER_VALIDATE_BOOLEAN),
				'informCustomer' => filter_var(($inputs['informCustomer'] ?? false), FILTER_VALIDATE_BOOLEAN),
			],
		];
	}//end options()
}//end class
