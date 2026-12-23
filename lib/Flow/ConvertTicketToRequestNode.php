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
use Override;
use RuntimeException;

/**
 * Turns each item's question about a dossier into a Woo request.
 *
 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-the-employee-turns-a-question-into-a-woo-request-req-qcd-008
 */
class ConvertTicketToRequestNode implements ICallFlowNode {

	use HandoverNodeShell;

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
			$out[] = $this->convertItem(item: $item);
		}

		return $out;
	}//end execute()

	/**
	 * Convert one item's ticket and return the item with its `caseReference`.
	 *
	 * @param mixed $item The flow item.
	 *
	 * @return array The item carrying `caseReference`.
	 *
	 * @throws RuntimeException With the reason the ticket was not converted.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoverNodeItems is the shared, pure item reader of the handover nodes.
	 */
	private function convertItem(mixed $item): array {
		$id     = HandoverNodeItems::itemId(item: $item);
		$ticket = $this->tickets->findAsCaller(schemaKey: 'ticket', id: $id);
		if ($ticket === null) {
			throw new RuntimeException('not-found');
		}

		$result = $this->conversion->convert(ticketId: $id, ticket: $ticket);
		if (in_array($result['status'], self::CONVERTED, true) === false) {
			throw new RuntimeException((string)$result['status']);
		}

		return HandoverNodeItems::with(item: $item, fields: ['caseReference' => (string)($result['caseReference'] ?? '')]);
	}//end convertItem()
}//end class
