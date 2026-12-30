<?php

/**
 * The organisation's own pages in the client portal.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The pages a client reads on behalf of their organisation: requests (with one
 * ticket opened as its own page and its conversation), complaints, contracts and
 * contactmomenten. A stateless declaration builder over constants, like
 * PortalQuotes and PortalMessages.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PortalOrganisationPages {

	/**
	 * The organisation's own pages: requests, complaints, contracts and contactmomenten.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public static function pages(): array {
		return [
			self::organisationRequestsPage(),
			self::organisationComplaintsPage(),
			self::contractsPage(),
			self::contactmomentsPage(),
		];
	}//end pages()

	/**
	 * The organisation's requests page, with one ticket opened as its own page.
	 *
	 * @return array<string, mixed>
	 */
	private static function organisationRequestsPage(): array {
		return [
			'id' => 'organisationRequests',
			// One ticket opens as its own page with its title, a way back and the
			// conversation (board conduction/PtTicket), as a quote does.
			'record' => ['collection' => 'clientRequests', 'titleFields' => ['title'], 'heading' => 'record'],
			'label' => 'Verzoeken van je organisatie',
			'group' => PortalContributionProvider::GROUP_ORGANISATION,
			'icon' => 'OfficeBuilding',
			'blocks' => self::requestBlocks(),
		];
	}//end organisationRequestsPage()

	/**
	 * The blocks of the organisation's requests page: intro, the intake action, the table,
	 * the month against the service levels, the opened ticket, its conversation and its timeline.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private static function requestBlocks(): array {
		return [
			[
				'type' => 'richText',
				'markdown' => 'Dien een verzoek in namens je organisatie of bekijk de status van haar lopende verzoeken.',
			],
			['type' => 'action', 'action' => 'createRequest'],
			['type' => 'collection', 'collection' => 'clientRequests'],
			// How the operator did this month against the organisation's service
			// levels (board conduction/PtTickets, "De maand tegen de afspraken").
			// The page's record is clientRequests, so the block reads its own
			// collection's row with eachRecord.
			['type' => 'serviceLevels', 'collection' => 'clientOrganisation', 'eachRecord' => true],
			// One ticket opened from the table (board conduction/PtTicket):
			// the card waits quietly until a row is chosen. Its status history
			// is the timeline block below, so the card does not repeat it.
			['type' => 'detail', 'collection' => 'clientRequests', 'timeline' => false],
			// The ticket's lifecycle (Ontvangen .. Gesloten), placed by the site.
			['type' => 'timeline', 'collection' => 'clientRequests'],
			self::conversationBlock(),
		];
	}//end requestBlocks()

	/**
	 * The conversation on the opened ticket, with the reply form above it (board conduction/PtTicket).
	 *
	 * @return array<string, mixed>
	 */
	private static function conversationBlock(): array {
		return [
			'type' => 'messages',
			'collection' => 'clientRequests',
			'askAction' => PortalTicketReply::ID,
			'askLabel' => 'Reageren',
		];
	}//end conversationBlock()

	/**
	 * The organisation's complaints page.
	 *
	 * @return array<string, mixed>
	 */
	private static function organisationComplaintsPage(): array {
		return [
			'id' => 'organisationComplaints',
			'label' => 'Klachten van je organisatie',
			'group' => PortalContributionProvider::GROUP_ORGANISATION,
			'icon' => 'AlertCircle',
			'blocks' => [
				['type' => 'action', 'action' => 'createComplaint'],
				['type' => 'collection', 'collection' => 'clientComplaints'],
			],
		];
	}//end organisationComplaintsPage()

	/**
	 * The organisation's contracts page.
	 *
	 * @return array<string, mixed>
	 */
	private static function contractsPage(): array {
		return [
			'id' => 'contracts',
			// One contract opens as its own page with the portal's head over it
			// (board commonground/PtContractSign), as a ticket does.
			'record' => ['collection' => 'clientContracts', 'titleFields' => ['title'], 'heading' => 'record'],
			'label' => 'Contracten',
			'group' => PortalContributionProvider::GROUP_ORGANISATION,
			'icon' => 'FileDocument',
			'blocks' => [
				['type' => 'collection', 'collection' => 'clientContracts'],
				// The opened contract's terms, placed and worded by the site ("In het kort").
				['type' => 'detail', 'collection' => 'clientContracts', 'timeline' => false],
				self::CONTRACT_PAPERS_BLOCK,
			],
		];
	}//end contractsPage()

	/**
	 * The papers of every contract in one card, headed by folder (board conduction/PtDocuments).
	 */
	private const CONTRACT_PAPERS_BLOCK = [
		'type' => 'documents',
		'collection' => 'clientContracts',
		'label' => 'Documenten',
		'eachRecord' => true,
		'together' => true,
		'groupBy' => 'group',
	];

	/**
	 * The organisation's contactmomenten page.
	 *
	 * @return array<string, mixed>
	 */
	private static function contactmomentsPage(): array {
		return [
			'id' => 'contactmoments',
			'label' => 'Contactmomenten',
			'group' => PortalContributionProvider::GROUP_ORGANISATION,
			'icon' => 'Phone',
			'blocks' => [
				['type' => 'collection', 'collection' => 'clientContactmoments'],
			],
		];
	}//end contactmomentsPage()
}//end class
