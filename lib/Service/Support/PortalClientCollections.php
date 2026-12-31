<?php

/**
 * Pipelinq PortalClientCollections.
 *
 * The client portal collections: requests, complaints, contracts, organisation and contact moments.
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

use OCA\Pipelinq\Portal\PortalContractSigning;

/**
 * The client portal collections: requests, complaints, contracts, organisation and contact moments.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait PortalClientCollections {

	/**
	 * The organisation's requests, scoped to its client id.
	 * @return array<string, mixed>
	 */
	private function clientRequestsCollection(): array {
		return [
			'id' => 'clientRequests',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Narrowing filter on the supertype discriminator: only the
			// subject's REQUEST tickets. Merged before the scope filter, so
			// it can only subset the subject's own rows, never widen them.
			'filter' => ['ticketType' => 'request'],
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			'label' => 'Verzoeken van je organisatie',
			'listable' => true,
			// Read-side field projection (the DATA authority): only these
			// client-safe fields (+ identifiers) leave the server. The
			// back-office `assignee`, `pipeline`, `stage` and `contact`
			// fields are dropped here — columns alone are presentation-only
			// and would NOT stop them being returned. `priority` is shown
			// to the organisation on purpose (client-request-priority: the
			// response time in its SLA depends on it, board conduction/
			// PtTickets draws it), on this collection only.
			// `ticket` is a supertype, so it also carries the complaint and
			// contactmoment properties; this whitelist is what keeps them
			// out of the request surface.
			// `customerMessage` is the handler's message to the customer
			// (pipelinq#2074); the internal `notes` stay behind.
			'fields' => self::clientRequestFields(),
			// Contribution-manifest-v3 UI (ADR-063), presentation-only:
			// a column set, a detail layout, and a newest-first sort,
			// over the projected fields above.
			'columns' => $this->clientRequestColumns(),
			'detail' => ['layout' => 'card', 'fields' => self::CLIENT_REQUEST_DETAIL_FIELDS],
			'defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc'],
			// The counted sentences above the tickets table (portaliq `lead`, board
			// conduction/PtTickets: "3 open. 1 wacht op je antwoord."). A sentence
			// with nothing to count is left out.
			'lead' => self::CLIENT_REQUEST_LEAD,
			// The words the ticket card shows for a field without a column.
			'fieldConfigs' => self::CLIENT_REQUEST_FIELD_CONFIGS,
			// The conversation on one ticket (board conduction/PtTicket):
			// read only after the ticket is proven to be the organisation's.
			'messages' => ['label' => 'Gesprek', 'provider' => 'requestMessages'],
			// Every status the ticket took, with the moment (board
			// conduction/PtTicket 'Tijdlijn'). Read server-side from the
			// ticket's statusChanges, which hold no actor; the field itself
			// stays out of the projection above.
			'timeline' => ['label' => 'Tijdlijn', 'provider' => 'requestTimeline'],
		];
	}//end clientRequestsCollection()

	/**
	 * The words the ticket card shows for a field without a column (board conduction/PtTicket).
	 */
	private const CLIENT_REQUEST_FIELD_CONFIGS = [
		'reference'       => ['label' => 'Nummer'],
		'category'        => ['label' => 'Categorie', 'valueLabels' => self::CATEGORY_LABELS],
		'handlerName'     => ['label' => 'Behandelaar'],
		'reporterName'    => ['label' => 'Gemeld door'],
		'description'     => ['label' => 'Omschrijving'],
		'firstResponseAt' => ['label' => 'Eerste antwoord', 'format' => 'date'],
		'resolvedAt'      => ['label' => 'Opgelost', 'format' => 'date'],
		'customerMessage' => ['label' => 'Bericht aan de klant'],
		'followerNames'   => ['label' => 'Volgers'],
		// The app with its installed version (TicketRelationsListener, board conduction/PtTicket 'App').
		'appName'         => ['label' => 'App'],
		// Rows of a title over one line (portaliq detail-link-rows); the portal routes each kind.
		'relations'       => ['label' => 'Hoort bij', 'format' => 'links'],
	];

	/**
	 * The fields of one ticket's card, in order (board conduction/PtTicket).
	 */
	private const CLIENT_REQUEST_DETAIL_FIELDS = [
		'reference',
		'title',
		'category',
		// The app with its installed version (board conduction/PtTicket 'App'); a portal shows it in place of the category.
		'appName',
		'priority',
		'status',
		'handlerName',
		'reporterName',
		'description',
		'occurredAt',
		'firstResponseAt',
		'customerMessage',
		'agreement',
		'followerNames',
		'relations',
	];

	/**
	 * The statuses of a ticket that is still open for the organisation.
	 */
	private const OPEN_STATUSES = ['new', 'open', 'in_progress', 'awaiting_customer'];

	/**
	 * The sentences that lead the organisation's tickets table: how many are
	 * open, how many wait on the organisation's answer, and whether every open
	 * one is within its agreed term.
	 */
	private const CLIENT_REQUEST_LEAD = [
		[
			'where' => ['field' => 'status', 'values' => self::OPEN_STATUSES],
			'one'   => '1 open.',
			'many'  => '{count} open.',
		],
		[
			'where' => ['field' => 'status', 'values' => ['awaiting_customer']],
			'one'   => '1 wacht op je antwoord.',
			'many'  => '{count} wachten op je antwoord.',
		],
		// An open ticket past its agreed term (the `agreement` summary's state).
		[
			'where' => [
				['field' => 'status', 'values' => self::OPEN_STATUSES],
				['field' => 'agreement.state', 'values' => ['breached']],
			],
			'none'  => 'Alles binnen de afgesproken tijd.',
			'one'   => '1 ticket buiten de afgesproken tijd.',
			'many'  => '{count} tickets buiten de afgesproken tijd.',
		],
	];

	/**
	 * The columns of the organisation's requests, as the tickets table and the
	 * overview's "Open tickets" draw them (boards conduction/PtTickets, PtHome).
	 *
	 * @return list<array<string, mixed>>
	 */
	private function clientRequestColumns(): array {
		return [
			['field' => 'title', 'label' => 'Onderwerp'],
			['field' => 'category', 'label' => 'Categorie', 'valueLabels' => self::CATEGORY_LABELS],
			['field' => 'priority', 'label' => 'Prioriteit', 'render' => 'badge', 'valueLabels' => self::PRIORITY_LABELS],
			['field' => 'status', 'label' => 'Status', 'render' => 'badge', 'valueLabels' => self::STATUS_LABELS],
			['field' => 'occurredAt', 'label' => 'Ingediend', 'render' => 'date'],
			// How far the agreed term has run, as a bar (portaliq render 'meter', board conduction/PtTickets).
			['field' => 'agreement', 'label' => 'Afspraak', 'render' => 'meter'],
			// When the ticket last changed, "Vandaag 09:40" (portaliq render 'recent', board conduction/PtTickets).
			['field' => '@self.updated', 'label' => 'Laatste update', 'render' => 'recent'],
			// Who handles it, by first name (boards conduction/PtTickets and PtHome 'Behandelaar').
			// render 'user': portaliq draws the initials beside the name (board 'JB Jules Bakker').
			['field' => 'handlerName', 'label' => 'Behandelaar', 'render' => 'user'],
		];
	}//end clientRequestColumns()

	/**
	 * The client-safe fields of a request ticket that leave the server.
	 *
	 * @var list<string>
	 */
	private const CLIENT_REQUEST_FIELDS = [
		// The ticket number the organisation quotes (client-request-reference, board conduction/PtTicket 'Nummer').
		'reference',
		'title',
		'category',
		// The kind of request (bug, storing, vraag, aanvraag: portal-request-types); a portal tabs the
		// outages apart with it (board commonground/PtTickets 'Storingen en onderhoud').
		'requestType',
		'status',
		'description',
		'occurredAt',
		'customerMessage',
		'priority',
		// The handler's first name only (client-request-handler); the uid in `assignee` stays back.
		'handlerName',
		// The reporting contact's full name (client-request-reporter); the UUID in `contact` stays back.
		'reporterName',
		// "team" when the reporter is not a contact on file (client-request-reporter); a portal words
		// such a ticket's line as "vraag van Team Communicatie" (board commonground/PtStart).
		'reporterKind',
		// How far the agreed term has run, as a summary only (client-request-agreement); slaStatus stays back.
		'agreement',
		// When the organisation first answered (client-request-first-response); a moment, no actor.
		'firstResponseAt',
		// When the ticket was resolved (TicketResolvedAtListener); a moment, no actor. The portal
		// measures the agreed resolution times with it (board conduction/PtTickets 'Oplossing P1').
		'resolvedAt',
		// The customer's own 1-5 rating from the survey about this ticket (client-request-satisfaction).
		'satisfaction',
		// The names of the client's contacts who follow the ticket (client-request-followers); contact UUIDs and `followers` stay back.
		'followerNames',
		// What the ticket belongs to, as words (client-request-relations); `environment` and `contract` stay back.
		'relations',
		// The app the ticket is about with its installed version, as words (client-request-relations).
		'appName',
		// When the ticket last changed (board conduction/PtTickets 'Laatste update'); portaliq keeps only
		// this member of the envelope beside the identifiers, owner and organisation stay back.
		'@self.updated',
	];

	/**
	 * The contract fields a client reads.
	 *
	 * What the client's contract pages read (Mijn Conduction documents,
	 * Mijn commonground.nu contract card). The owner, renewal lead,
	 * predecessor, invoice reference and cancel reason are back-office
	 * fields and stay server-side.
	 *
	 * @var list<string>
	 */
	private const CLIENT_CONTRACT_FIELDS = [
		'contractNumber',
		'title',
		'status',
		'lineItems',
		'billingInterval',
		'valuePerInterval',
		'value',
		'currency',
		'startDate',
		'endDate',
		'autoRenew',
		'noticePeriodDays',
		'purchaseOrderNumber',
		'processingAgreementSignedOn',
		'responseTimeHours',
		'availability',
		'paymentTermDays',
		'pageCount',
		'signers',
		'preparedByName',
		'preparedAt',
		'clientName',
		'signatureStatus',
		'signedName',
		'signedAt',
		'refusedAt',
	];

	/**
	 * The client-safe fields of a request ticket that leave the server.
	 *
	 * @return list<string> The projected field names.
	 */
	private static function clientRequestFields(): array {
		return self::CLIENT_REQUEST_FIELDS;
	}//end clientRequestFields()

	/**
	 * The organisation's complaints, scoped to its client id.
	 * @return array<string, mixed>
	 */
	private function clientComplaintsCollection(): array {
		return [
			'id' => 'clientComplaints',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Only the subject's COMPLAINT tickets (see clientRequests).
			'filter' => ['ticketType' => 'complaint'],
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			'label' => 'Klachten van je organisatie',
			'listable' => true,
			// This collection was UNPROJECTED while it read the narrow
			// `complaint` schema. `ticket` is a supertype whose property set
			// is a strict superset of it, so leaving it unprojected would
			// newly hand the client the contactmoment CTI internals
			// (recording URL, disposition notes, caller numbers), the
			// internal `notes` and the back-office assignee/pipeline/stage
			// fields. The whitelist below restores the pre-unification
			// surface: complaint facts only.
			'fields' => [
				'title',
				'complaintCategory',
				'status',
				'description',
				'occurredAt',
				'customerMessage',
			],
		];
	}//end clientComplaintsCollection()

	/**
	 * The organisation's sales contracts, scoped to its client id.
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalContractSigning is the pure declaration of the signing actions, shared with the contribution provider.
	 */
	private function clientContractsCollection(): array {
		return [
			'id' => 'clientContracts',
			'register' => self::REGISTER,
			'schema' => 'salesContract',
			// The contract's released papers (signed contract, SLA, processing
			// agreement, reports), opened through portaliq's per-object route
			// after the contract is proven to be the organisation's.
			'documents' => ['label' => 'Documenten', 'provider' => 'contractDocuments'],
			'scopeField' => 'clientRef',
			'scopeClaim' => 'clientId',
			'label' => 'Contracten',
			'listable' => true,
			'fields' => self::CLIENT_CONTRACT_FIELDS,
			// Board conduction/PtContractSign 'Ondertekenen': the sign form as a
			// card under the contract, only while it awaits the client's signature.
			'rowActions' => PortalContractSigning::rowActionIds(),
			'detailAction' => PortalContractSigning::detailAction(),
		];
	}//end clientContractsCollection()

	/**
	 * The organisation's own record, for its billing address (board commonground/PtInvoices
	 * 'Factuuradres'). Scoped on the row's own id, so a contact person reads only the
	 * organisation their clientId claim names, and projected to the address facts.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function clientOrganisationCollection(): array {
		return [
			'id' => 'clientOrganisation',
			'register' => self::REGISTER,
			'schema' => 'client',
			'scopeField' => 'id',
			'scopeClaim' => 'clientId',
			'label' => 'Organisatie',
			'listable' => true,
			// The address card and the portal team (board conduction/PtHome
			// 'Je team bij Conduction'). Account owner, lifecycle, segment,
			// notes, churn risk and the other back-office fields stay
			// server-side; `portalTeam` is written for the client on purpose.
			// `website` is the client's own domain and `customerNumber` the
			// number the supplier knows them by (board conduction/PtTeam
			// 'Organisatie' card, Domein and Klantnummer).
			'fields' => ['name', 'address', 'email', 'website', 'customerNumber', 'portalTeam'],
			// This month against the agreed service levels (board conduction/
			// PtTickets, "De maand tegen de afspraken"): computed server-side
			// over the organisation's own request tickets. The record is the
			// organisation itself (scoped id = clientId), so portaliq hands the
			// provider an id it has already proven to be the caller's.
			'serviceLevels' => ['label' => 'De maand tegen de afspraken', 'provider' => 'clientServiceLevels'],
		];
	}//end clientOrganisationCollection()

	/**
	 * The organisation's contactmomenten, field-projected so back-office internals never reach the client.
	 * @return array<string, mixed>
	 */
	private function clientContactmomentsCollection(): array {
		return [
			'id' => 'clientContactmoments',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Only the subject's CONTACTMOMENT tickets (see clientRequests).
			'filter' => ['ticketType' => 'interaction'],
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			'label' => 'Contactmomenten',
			'listable' => true,
			// Client-safe interaction facts only. The internal `notes`, raw
			// `channelMetadata`, `duration`, `assignee` identity, the
			// `parentTicket` backlink and the CTI call internals (recording
			// URL, disposition notes) all stay server-side.
			'fields' => [
				'title',
				'channel',
				'outcome',
				'occurredAt',
			],
		];
	}//end clientContactmomentsCollection()
}//end trait
