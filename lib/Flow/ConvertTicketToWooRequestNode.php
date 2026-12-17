<?php

/**
 * Pipelinq Convert Ticket To Woo Request Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Flow node `pipelinq.convert-to-woo-request`: turns each item's question
 * about a dossier into a Woo request in dossiq and marks the ticket
 * converted, as the route `POST /api/tickets/{id}/woo-request` does. The
 * ticket's declared `convert-to-woo-request` action runs it. Only a person
 * with the CRM privilege may convert, and the ticket is read again under
 * their OpenRegister rights; anything but a conversion fails the step with its
 * reason. Each item leaves carrying its `caseReference`.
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
 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-the-employee-turns-a-question-into-a-woo-request-req-qcd-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\WooRequestConversionServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use RuntimeException;

/**
 * Turns each item's question about a dossier into a Woo request.
 *
 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-the-employee-turns-a-question-into-a-woo-request-req-qcd-008
 */
class ConvertTicketToWooRequestNode implements ICallFlowNode {

	/**
	 * The node type.
	 */
	public const TYPE = 'pipelinq.convert-to-woo-request';

	/**
	 * The statuses of a conversion that made the Woo request.
	 */
	private const CONVERTED = ['converted', 'converted-unsynced'];

	/**
	 * Constructor.
	 *
	 * @param WooRequestConversionServiceInterface $conversion Starts the Woo request and marks the ticket.
	 * @param MainRegisterReaderInterface          $tickets    Reads the ticket under the person's rights.
	 * @param CrmPrivilegeCheck                    $privilege  Whether the person holds the CRM privilege.
	 * @param IL10N                                $l10n       Translations.
	 * @param IURLGenerator                        $urls       Builds the icon URL.
	 */
	public function __construct(
		private readonly WooRequestConversionServiceInterface $conversion,
		private readonly MainRegisterReaderInterface $tickets,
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
		return $this->l10n->t('Turn a question into a Woo request');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t('Start a Woo request in the case app for a question about a dossier, and mark the question converted.');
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
	 * Convert each item's ticket; each item leaves with its `caseReference`.
	 *
	 * @param FlowNodeCall $call The items.
	 *
	 * @return array The items, each carrying `caseReference`.
	 *
	 * @throws RuntimeException With the reason a ticket was not converted.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-the-employee-turns-a-question-into-a-woo-request-req-qcd-008
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoverNodeItems is the shared, pure item reader of the handover nodes.
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		if ($this->privilege->refusal() !== null) {
			throw new RuntimeException('Only a CRM colleague can turn a question into a Woo request.');
		}

		$out = [];
		foreach ($call->items as $item) {
			$id     = HandoverNodeItems::itemId(item: $item);
			$ticket = $this->tickets->findAsCaller(schemaKey: 'ticket', id: $id);
			if ($ticket === null) {
				throw new RuntimeException('not-found');
			}

			$result = $this->conversion->convert(ticketId: $id, ticket: $ticket);
			if (in_array($result['status'], self::CONVERTED, true) === false) {
				throw new RuntimeException((string)$result['status']);
			}

			$out[] = HandoverNodeItems::with(item: $item, fields: ['caseReference' => (string)($result['caseReference'] ?? '')]);
		}

		return $out;
	}//end execute()
}//end class
