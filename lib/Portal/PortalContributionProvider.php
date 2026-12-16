<?php

/**
 * Pipelinq Portal Contribution Provider
 *
 * Pipelinq's contribution to the shared Portaliq external portal (hydra
 * ADR-046 + contract v2, 2026-07-06 amendment). Portaliq — the ONE shared
 * portal for people WITHOUT Nextcloud accounts — discovers this class by
 * convention FQCN (`OCA\{Namespace}\Portal\PortalContributionProvider`) and
 * duck-types it via method_exists(), never instanceof. This class is therefore
 * deliberately PLAIN: no portaliq imports, no `implements` clause, no info.xml
 * dependency, no required constructor dependencies. Without portaliq installed it is
 * inert and pipelinq behaves exactly as before.
 *
 * It declares — for the `client` (B2B org contact) and `customer` (B2C)
 * audiences — the OpenRegister collections a portal subject may read and the
 * whitelisted create-actions they may perform. Scoping claims
 * (claims.pipelinq.clientId / contactId / customerUid) are pipelinq's STABLE
 * claim contract; see openspec/changes/portal-contribution/design.md. The
 * bespoke in-app portal (lib/Controller/Portal*, lib/Service/Portal/*) is
 * untouched here; its retirement is a later phase on Conduction/pipelinq#343.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalContributionInterface;
use OCA\Pipelinq\Kernel\Contracts\QuestionDetailServiceInterface;
use OCA\Pipelinq\Service\Portal\RequestConversation;

/**
 * Declares what an external portal subject may see and do in pipelinq.
 *
 * The contribution is a declarative manifest (pure data — no I/O, no
 * callbacks). All subject identity (subjectRef, audience, organisation, trust)
 * is derived server-side by portaliq's auth edge and MUST never be trusted
 * from the client (ADR-005). Scoping uses UUID domain refs (client object
 * UUID, contact object UUID, Nextcloud contact UID) — never Nextcloud user
 * ids, because externals have no Nextcloud account by premise.
 *
 * Field-projected surfaces (portaliq now whitelist-projects rows after per-row
 * verification — identifiers always survive, a malformed `fields` declaration
 * degrades to identifiers-only): the client `ticket` collections and `booking`
 * (customer) ship with explicit `fields` whitelists that drop every staff-only/
 * internal property — assignee identity + CTI call internals on the contactmoment
 * collection; `internalNotes`, the audit `statusHistory` and resource assignments
 * on booking. The `berichtenboxMessage` inbox stays excluded (BSN-scoped, not
 * contact/customer-scoped). Rationale + whitelist tables:
 * openspec/changes/portal-projected-collections/design.md.
 *
 * The former `request`, `complaint` and `contactmoment` schemas were unified into
 * the single `ticket` supertype discriminated by `ticketType`. Each client
 * collection therefore declares a narrowing `filter` on `ticketType`, and each
 * create action declares a `defaults` map stamping `ticketType` server-side (it is
 * `required` on the schema and is never client-editable). Because `ticket` is a
 * supertype it also carries the OTHER kinds' properties — the per-collection
 * `fields` whitelist below is what stops them leaking across kinds.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalContributionProvider {
	/**
	 * The OpenRegister register slug every collection below lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * The rule key pipelinq's answer notice carries (QuestionAnsweredNotice).
	 *
	 * @var string
	 */
	public const RULE_QUESTION_ANSWERED = PortalContributionInterface::RULE_QUESTION_ANSWERED;

	/**
	 * The menu heading over a resident's own questions, requests and complaints (portaliq `group`).
	 *
	 * @var string
	 */
	public const GROUP_CONTACT = 'Vragen en contact';

	/**
	 * The menu heading over what a contact person does for their organisation.
	 *
	 * @var string
	 */
	public const GROUP_ORGANISATION = 'Namens je organisatie';

	/**
	 * The menu heading over a customer's appointments and loyalty card.
	 *
	 * @var string
	 */
	public const GROUP_CUSTOMER = 'Afspraken en klantenkaart';

	/**
	 * The ticket priorities in the organisation's words (client-request-priority).
	 *
	 * @var array<string, string>
	 */
	public const PRIORITY_LABELS = [
		'low' => 'Laag',
		'normal' => 'Normaal',
		'high' => 'Hoog',
		'urgent' => 'Urgent',
	];

	/**
	 * The ticket categories in the organisation's words (board conduction/PtTickets 'Categorie').
	 *
	 * A category is the app or area a ticket is about; an id the map does not know reads as it is.
	 *
	 * @var array<string, string>
	 */
	public const CATEGORY_LABELS = [
		'omgeving' => 'Omgeving',
		'integriq' => 'IntegrIQ',
		'opencatalogi' => 'OpenCatalogi',
		'dossiq' => 'DossIQ',
		'openregister' => 'OpenRegister',
		'pipelinq' => 'Pipelinq',
		'shillinq' => 'Shillinq',
		'stackiq' => 'StackIQ',
		'keepiq' => 'KeepIQ',
		'learniq' => 'LearnIQ',
		'humaniq' => 'HumanIQ',
		'thematiq' => 'ThematIQ',
		'filinq' => 'Filinq',
		'decidiq' => 'DecidIQ',
		'launchpad' => 'Launchpad',
	];

	/**
	 * What a resident reads for each ticket status, in the schema's own order.
	 *
	 * @var array<string, string>
	 */
	public const STATUS_LABELS = [
		'new' => 'Ontvangen',
		'in_progress' => 'In behandeling',
		'awaiting_customer' => 'Wacht op je reactie',
		'resolved' => 'Opgelost',
		'completed' => 'Afgerond',
		'rejected' => 'Afgewezen',
		'converted' => 'Omgezet in een zaak',
		'closed' => 'Gesloten',
	];

	/**
	 * A question is converted into a Woo request, so it says so.
	 *
	 * @var array<string, string>
	 */
	public const QUESTION_STATUS_LABELS = [
		'new' => 'Ontvangen',
		'in_progress' => 'In behandeling',
		'awaiting_customer' => 'Wacht op je reactie',
		'resolved' => 'Opgelost',
		'completed' => 'Afgerond',
		'rejected' => 'Afgewezen',
		'converted' => 'Omgezet in een Woo-verzoek',
		'closed' => 'Gesloten',
	];

	/**
	 * Constructor.
	 *
	 * The one dependency is optional, so the provider still builds plain: the
	 * container hands in the question detail service when it can, and the
	 * manifest never needs it. Only the two question reads use it.
	 *
	 * @param QuestionDetailServiceInterface|null $questionDetail Reads one question's timeline and items.
	 * @param RequestConversation|null            $conversation   Reads the messages on one organisation ticket.
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	public function __construct(
		private readonly ?QuestionDetailServiceInterface $questionDetail = null,
		private readonly ?RequestConversation $conversation = null,
	) {
	}//end __construct()

	/**
	 * The audiences this provider contributes to (contract v2, preferred).
	 *
	 * The registry probes for this method first. Pipelinq serves B2B client
	 * organisation contacts (`client`), B2C customers (`customer`) and
	 * residents (`citizen`), who ask about their Woo dossier (hydra
	 * woo-citizen-journey C4; DigiD currently maps to `client`, so the
	 * question surface is offered to both).
	 *
	 * @return array<int, string> The audience identifiers.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	public function getAudiences(): array {
		return ['client', 'customer', 'citizen'];
	}//end getAudiences()

	/**
	 * The primary audience this provider contributes to (contract v1 fallback).
	 *
	 * Kept alongside getAudiences() so the provider also works against a v1
	 * registry that predates multi-audience support.
	 *
	 * @return string The primary audience identifier.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function getAudience(): string {
		return 'client';
	}//end getAudience()

	/**
	 * Build the declarative portal manifest for one resolved subject.
	 *
	 * The subject array is server-derived by portaliq (subjectRef UUID,
	 * audience, organisation, trust level low|substantial|high). Returns null
	 * for any audience pipelinq does not serve (fail-closed; the registry
	 * already filters by audience, but a provider must not rely on that).
	 * The question actions of the Woo journey are endpoint actions: portaliq
	 * forwards them with a signed assertion that PortalQuestionController
	 * verifies before it checks who owns the dossier.
	 *
	 * @param array<string, mixed> $subject The resolved portal subject.
	 *
	 * @return array<string, mixed>|null The manifest, or null when not contributing.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	public function getContribution(array $subject): ?array {
		$audience = $subject['audience'] ?? '';

		if ($audience === 'client') {
			return $this->clientContribution();
		}

		if ($audience === 'customer') {
			return $this->customerContribution();
		}

		if ($audience === 'citizen') {
			return $this->citizenContribution();
		}

		return null;
	}//end getContribution()

	/**
	 * Manifest for the `client` audience (B2B organisation contact).
	 *
	 * Read surfaces are org-scoped: the subject's `claims.pipelinq.clientId`
	 * (the pipelinq `client` object UUID) matches `ticket.client` and
	 * `contract.clientRef`.
	 *
	 * Requests, complaints and contactmomenten are all rows of the one `ticket`
	 * supertype, so each collection additionally declares a narrowing `filter` on
	 * the `ticketType` discriminator. The filter is merged into the OR query
	 * BEFORE the scope filter, so it can only ever subset the subject's own rows —
	 * it can never widen them. Without it, all three kinds would list together.
	 *
	 * The contactmoment collection ships field-projected — only `title`, `channel`,
	 * `outcome` and `occurredAt` — so the internal `notes`, raw `channelMetadata`,
	 * `duration`, assignee identity and CTI call internals (recording URL,
	 * disposition notes) never reach the client. Create actions whitelist intake
	 * fields only; status, assignment, pipeline/queue and SLA fields stay
	 * back-office-only, and `ticketType` is stamped server-side via `defaults`
	 * rather than accepted from the client.
	 *
	 * @return array<string, mixed> The client manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function clientContribution(): array {
		return [
			'label' => self::GROUP_CONTACT,
			'collections' => [
				$this->clientRequestsCollection(),
				$this->clientComplaintsCollection(),
				$this->clientContractsCollection(),
				$this->clientOrganisationCollection(),
				$this->clientContactmomentsCollection(),
				$this->questionsCollection(),
				...$this->ownTicketCollections(),
			],
			'actions' => [
				$this->createRequestAction(),
				PortalTicketReply::ACTION,
				PortalTicketResolve::ACTION,
				$this->createComplaintAction(),
				...$this->questionActions(),
				...$this->ownTicketActions(),
			],
			// Contribution-manifest-v3 page composition: one screen per surface,
			// each block resolved within this contribution. The resident's own
			// requests and complaints come first: a DigiD resident signs in as
			// `client` without a `clientId` claim, and the organisation's forms
			// refuse that write. The organisation's pages follow, unchanged.
			'pages' => [
				...$this->ownTicketPages(),
				...$this->organisationPages(),
				$this->questionsPage(),
			],
			// A declared rule key, not a change rule: pipelinq writes the
			// answer message itself (QuestionAnsweredNotice), so portaliq
			// sends its e-mail. A change rule would add a generic
			// "is bijgewerkt" notice for the same answer.
			'notifications' => [self::RULE_QUESTION_ANSWERED],
		];
	}//end clientContribution()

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
			'fields' => [
				// The ticket number the organisation quotes (client-request-reference, board conduction/PtTicket 'Nummer').
				'reference',
				'title',
				'category',
				'status',
				'description',
				'occurredAt',
				'customerMessage',
				'priority',
				// The handler's first name only (client-request-handler); the uid in `assignee` stays back.
				'handlerName',
				// How far the agreed term has run, as a summary only (client-request-agreement); slaStatus stays back.
				'agreement',
				// When the organisation first answered (client-request-first-response); a moment, no actor.
				'firstResponseAt',
				// The customer's own 1-5 rating from the survey about this ticket (client-request-satisfaction).
				'satisfaction',
				// The names of the client's contacts who follow the ticket (client-request-followers); contact UUIDs and `followers` stay back.
				'followerNames',
				// What the ticket belongs to, as words (client-request-relations); `environment` and `contract` stay back.
				'relations',
			],
			// Contribution-manifest-v3 UI (ADR-063), presentation-only:
			// a column set, a detail layout, and a newest-first sort,
			// over the projected fields above.
			'columns' => [
				['field' => 'title', 'label' => 'Onderwerp'],
				['field' => 'category', 'label' => 'Categorie', 'valueLabels' => self::CATEGORY_LABELS],
				['field' => 'priority', 'label' => 'Prioriteit', 'render' => 'badge', 'valueLabels' => self::PRIORITY_LABELS],
				['field' => 'status', 'label' => 'Status', 'render' => 'badge', 'valueLabels' => self::STATUS_LABELS],
				['field' => 'occurredAt', 'label' => 'Ingediend', 'render' => 'date'],
				// How far the agreed term has run, as a bar (portaliq render 'meter', board conduction/PtTickets).
				['field' => 'agreement', 'label' => 'Afspraak', 'render' => 'meter'],
			],
			'detail' => [
				'layout' => 'card',
				'fields' => [
					'reference',
					'title',
					'category',
					'priority',
					'status',
					'handlerName',
					'description',
					'occurredAt',
					'firstResponseAt',
					'customerMessage',
					'agreement',
					'followerNames',
					'relations',
				],
			],
			'defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc'],
			// The words the ticket card shows for a field without a column.
			'fieldConfigs' => [
				'reference'       => ['label' => 'Nummer'],
				'category'        => ['label' => 'Categorie', 'valueLabels' => self::CATEGORY_LABELS],
				'handlerName'     => ['label' => 'Behandelaar'],
				'firstResponseAt' => ['label' => 'Eerste antwoord', 'format' => 'date'],
				'followerNames'   => ['label' => 'Volgers'],
				// Rows of a title over one line (portaliq detail-link-rows); the portal routes each kind.
				'relations'       => ['label' => 'Hoort bij', 'format' => 'links'],
			],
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
	 */
	private function clientContractsCollection(): array {
		return [
			'id' => 'clientContracts',
			'register' => self::REGISTER,
			'schema' => 'salesContract',
			'scopeField' => 'clientRef',
			'scopeClaim' => 'clientId',
			'label' => 'Contracten',
			'listable' => true,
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
			// The address card only. Account owner, lifecycle, segment, notes,
			// churn risk and the other back-office fields stay server-side.
			'fields' => [
				'name',
				'address',
				'email',
			],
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

	/**
	 * Submitting a request for the organisation, with whitelisted intake fields only.
	 * @return array<string, mixed>
	 */
	private function createRequestAction(): array {
		return [
			'id' => 'createRequest',
			'type' => 'create',
			'label' => 'Een verzoek indienen namens je organisatie',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Stamped server-side over the whitelisted client payload, so a
			// client can never file a complaint or contactmoment through the
			// request form. `ticketType` is required on the schema and is
			// deliberately NOT a whitelisted field.
			'defaults' => ['ticketType' => 'request'],
			// The owner stamp: portaliq writes the subject's own
			// `clientId` claim into `client`, the field `clientRequests`
			// is scoped on. Without it the ticket was saved with no
			// client and never showed in the resident's own list; a
			// subject without the claim is now refused instead.
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			'fields' => [
				'title',
				'description',
				'category',
			],
			// Contribution-manifest-v3 form config. `fieldConfigs` may only
			// describe whitelisted fields; the category dropdown is a
			// static enum here (a scoped `collection` provider would be
			// used for a live-OR-backed picker).
			'fieldConfigs' => [
				'title' => [
					'label' => 'Onderwerp',
					'required' => true,
					'size' => 'large',
					'placeholder' => 'Waar gaat je verzoek over?',
				],
				'description' => [
					'label' => 'Omschrijving',
					'required' => true,
					'size' => 'full',
					'placeholder' => 'Beschrijf je verzoek zo volledig mogelijk',
				],
				'category' => ['label' => 'Categorie'],
			],
			'optionsProviders' => [
				'category' => [
					'type' => 'static',
					'options' => [
						['value' => 'Support', 'label' => 'Support'],
						['value' => 'Facturatie', 'label' => 'Facturatie'],
						['value' => 'Technisch', 'label' => 'Technisch'],
						['value' => 'Accountbeheer', 'label' => 'Accountbeheer'],
						['value' => 'Sales', 'label' => 'Sales'],
						['value' => 'Integratie', 'label' => 'Integratie'],
					],
				],
			],
			'submitLabel' => 'Verzoek indienen',
			'successMessage' => 'Je verzoek is ingediend',
		];
	}//end createRequestAction()

	/**
	 * Submitting a complaint for the organisation, with whitelisted intake fields only.
	 * @return array<string, mixed>
	 */
	private function createComplaintAction(): array {
		return [
			'id' => 'createComplaint',
			'type' => 'create',
			'label' => 'Een klacht indienen namens je organisatie',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Stamped server-side (see createRequest).
			'defaults' => ['ticketType' => 'complaint'],
			// The owner stamp `clientComplaints` reads (see createRequest).
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			// The complaint's classification is `complaintCategory` on the
			// unified ticket — the supertype's plain `category` is the
			// REQUEST's free-text category and is not part of this intake.
			'fields' => [
				'title',
				'description',
				'complaintCategory',
			],
		];
	}//end createComplaintAction()

	/**
	 * The organisation's own pages: requests, complaints, contracts and contactmomenten.
	 * @return array<int, array<string, mixed>>
	 */
	private function organisationPages(): array {
		return [
			[
				'id' => 'organisationRequests',
				'label' => 'Verzoeken van je organisatie',
				'group' => self::GROUP_ORGANISATION,
				'icon' => 'OfficeBuilding',
				'blocks' => [
					[
						'type' => 'richText',
						'markdown' => 'Dien een verzoek in namens je organisatie of bekijk de status van haar lopende verzoeken.',
					],
					['type' => 'action', 'action' => 'createRequest'],
					['type' => 'collection', 'collection' => 'clientRequests'],
					// One ticket opened from the table (board conduction/PtTicket):
					// the card waits quietly until a row is chosen.
					['type' => 'detail', 'collection' => 'clientRequests'],
					// The conversation on the opened ticket, with the reply
					// form above it (board conduction/PtTicket).
					[
						'type' => 'messages',
						'collection' => 'clientRequests',
						'askAction' => PortalTicketReply::ID,
						'askLabel' => 'Reageren',
					],
				],
			],
			[
				'id' => 'organisationComplaints',
				'label' => 'Klachten van je organisatie',
				'group' => self::GROUP_ORGANISATION,
				'icon' => 'AlertCircle',
				'blocks' => [
					['type' => 'action', 'action' => 'createComplaint'],
					['type' => 'collection', 'collection' => 'clientComplaints'],
				],
			],
			[
				'id' => 'contracts',
				'label' => 'Contracten',
				'group' => self::GROUP_ORGANISATION,
				'icon' => 'FileDocument',
				'blocks' => [
					['type' => 'collection', 'collection' => 'clientContracts'],
				],
			],
			[
				'id' => 'contactmoments',
				'label' => 'Contactmomenten',
				'group' => self::GROUP_ORGANISATION,
				'icon' => 'Phone',
				'blocks' => [
					['type' => 'collection', 'collection' => 'clientContactmoments'],
				],
			],
		];
	}//end organisationPages()

	/**
	 * Manifest for the `customer` audience (B2C).
	 *
	 * The `avgVerzoek` DSAR self-service collection + intake action were removed
	 * by consume-or-dsar (ADR-047 Phase 3) — DSAR moved to OpenRegister.
	 * `customerLoyaltyAccount` is scoped by `customerId`
	 * via `claims.pipelinq.customerUid` (Nextcloud contact UID — a DIFFERENT
	 * identifier space than contactId, see design.md). `booking` is scoped by
	 * `customerId` (also a Nextcloud addressbook contact ref → `customerUid`)
	 * and ships field-projected + `minTrust` `substantial`, because its
	 * customer-facing `notes` may carry special-category data (the schema's own
	 * example is allergies); staff-only `internalNotes`, the audit
	 * `statusHistory`, `resourceAssignments`, cancellation actor and provenance
	 * fields are dropped. The `berichtenboxMessage` inbox stays absent
	 * (BSN-scoped). The single create action is DSAR intake with a strict
	 * whitelist; lifecycle, handler, deadline and BSN verification fields are
	 * server-authoritative.
	 *
	 * @return array<string, mixed> The customer manifest.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalQuotes and PortalMessages are
	 *  stateless declaration builders over constants; there is nothing to inject.
	 */
	private function customerContribution(): array {
		// NOTE: the citizen "My privacy requests" collection + "Submit a privacy
		// (GDPR) request" action were removed by consume-or-dsar (ADR-047 Phase
		// 3): pipelinq no longer owns the avgVerzoek schema — DSAR cases live in
		// OpenRegister's data-subject-requests register and are surfaced through
		// OpenRegister's own AVG/portal surface. Re-adding a citizen DSAR intake
		// pointed at OR's register is a portal follow-up, not part of this change.
		return [
			'label' => self::GROUP_CUSTOMER,
			'pages' => [...$this->customerPages(), PortalQuotes::page(), PortalQuotes::recordPage()],
			// The client's portal messages land in the portal's own inbox (board zuidwaard/PtMessages).
			'collections' => [...$this->customerCollections(), PortalQuotes::collection(), PortalQuotes::linesCollection(), PortalMessages::collection()],
			// The client replies to a message, with files (REQ-CMP-003).
			'actions' => [PortalQuotes::acceptAction(), PortalMessages::replyAction()],
			// News from the organisation (PortalNewsNotice): a portaliq news
			// rule, so the inbox settings offer the opt-in (REQ-CMP-005).
			'notifications' => [PortalContributionInterface::RULE_NEWS],
		];
	}//end customerContribution()

	/**
	 * The customer's loyalty-card and appointments pages.
	 *
	 * @return array<int, array<string, mixed>> The page declarations.
	 */
	private function customerPages(): array {
		return [
			[
				'id' => 'customerLoyalty',
				'label' => 'Mijn klantenkaart',
				'group' => self::GROUP_CUSTOMER,
				'blocks' => [
					['type' => 'collection', 'collection' => 'customerLoyalty'],
					['type' => 'detail', 'collection' => 'customerLoyalty'],
				],
			],
			[
				'id' => 'customerBookings',
				'label' => 'Mijn afspraken',
				'group' => self::GROUP_CUSTOMER,
				'blocks' => [
					['type' => 'collection', 'collection' => 'customerBookings'],
					['type' => 'detail', 'collection' => 'customerBookings'],
				],
			],
		];
	}//end customerPages()

	/**
	 * The customer's loyalty-account and booking collections, scoped by the
	 * customer's Nextcloud contact UID.
	 *
	 * @return array<int, array<string, mixed>> The collection declarations.
	 */
	private function customerCollections(): array {
		return [
			[
				'id' => 'customerLoyalty',
				'register' => self::REGISTER,
				'schema' => 'customerLoyaltyAccount',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerUid',
				'label' => 'Mijn klantenkaart',
				'listable' => true,
			],
			[
				'id' => 'customerBookings',
				'register' => self::REGISTER,
				'schema' => 'appointmentBooking',
				'scopeField' => 'customerId',
				'scopeClaim' => 'customerUid',
				'label' => 'Mijn afspraken',
				'listable' => true,
				'minTrust' => 'substantial',
				'fields' => [
					'serviceId',
					'startAt',
					'endAt',
					'status',
					'notes',
					'depositAmount',
					'depositPaidAt',
				],
			],
		];
	}//end customerCollections()

	/**
	 * Manifest for the `citizen` audience (a resident on the municipal portal).
	 *
	 * Only the question surface of the Woo citizen journey (hydra
	 * woo-citizen-journey C4): the resident asks about their own dossier,
	 * reads their questions with the answers, and replies. Everything is scoped
	 * by the subject reference stored on the ticket (`portalSubject`), so a
	 * resident only ever reads their own questions.
	 *
	 * @return array<string, mixed> The citizen manifest.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-questions-and-the-answers-req-qcd-003
	 */
	private function citizenContribution(): array {
		return [
			'label' => self::GROUP_CONTACT,
			'collections' => [$this->questionsCollection(), ...$this->ownTicketCollections()],
			'actions' => [...$this->questionActions(), ...$this->ownTicketActions()],
			'pages' => [...$this->ownTicketPages(), $this->questionsPage()],
			// A declared rule key, not a change rule: pipelinq writes the
			// answer message itself (QuestionAnsweredNotice), so portaliq
			// sends its e-mail. A change rule would add a generic
			// "is bijgewerkt" notice for the same answer.
			'notifications' => [self::RULE_QUESTION_ANSWERED],
		];
	}//end citizenContribution()

	/**
	 * The resident's own questions about a dossier, with the answers.
	 *
	 * Default subject scoping on `portalSubject`: portaliq matches it against
	 * the resident's subject reference, and its change-rule listener uses the
	 * same field to find whom to tell about an answer. The internal `notes`,
	 * assignee and pipeline fields stay behind.
	 *
	 * @return array<string, mixed> The collection declaration.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-questions-and-the-answers-req-qcd-003
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	private function questionsCollection(): array {
		return [
			'id' => 'myQuestions',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// A question is a request ticket filed through the portal; the
			// scope field below narrows it to the resident's own.
			'filter' => ['ticketType' => 'request', 'channel' => 'portal'],
			'scopeField' => 'portalSubject',
			'label' => 'Mijn vragen',
			'listable' => true,
			'fields' => [
				'title',
				'description',
				'status',
				'occurredAt',
				'customerMessage',
				'portalReplies',
				'subjectReference',
			],
			'columns' => [
				['field' => 'title', 'label' => 'Onderwerp'],
				['field' => 'status', 'label' => 'Status', 'render' => 'badge', 'valueLabels' => self::QUESTION_STATUS_LABELS],
				['field' => 'occurredAt', 'label' => 'Gesteld', 'render' => 'date'],
			],
			// The detail shows the subject, the status and when it was asked.
			// The question, the answers with their dates and the replies are
			// the timeline; the dossier as it was, and the Woo request it
			// became, are the item list. Both are read per question from the
			// methods below, after portaliq proved the question is the
			// resident's (question-detail-on-the-portal).
			'detail' => ['layout' => 'card', 'fields' => ['title', 'status', 'occurredAt']],
			'timeline' => ['label' => 'Vraag en antwoord', 'provider' => 'questionTimeline'],
			'itemList' => ['label' => 'Waar je vraag over gaat', 'provider' => 'questionDossierItems'],
			'defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc'],
		];
	}//end questionsCollection()

	/**
	 * The question actions.
	 *
	 * `askQuestion` is a create action for a question about no dossier in
	 * particular (the site's contact form); it files the same kind of ticket
	 * `myQuestions` lists. `askAboutDossier` and `replyToQuestion` are endpoint
	 * actions portaliq forwards. `askAboutDossier` is offered only when
	 * opencatalogi, which holds the dossier, is installed. `replyToQuestion`
	 * stays, so a resident can still answer on a question asked earlier.
	 *
	 * @return array<int, array<string, mixed>> The action declarations.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-replies-to-an-answer-req-qcd-004
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-the-reply-is-offered-on-the-question-while-it-waits-for-the-resident-req-qdp-003
	 * @spec openspec/changes/archive/2026-11-28-a-resident-asks-a-question-without-a-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-that-is-not-about-a-dossier
	 * @spec openspec/changes/archive/2026-11-28-a-contact-question-is-required-and-dated/specs/dossier-questions/spec.md#requirement-a-question-asked-on-the-contact-page-needs-its-text-and-is-dated
	 */
	private function questionActions(): array {
		$questions = new PortalQuestionActions();
		$actions = [$questions->ask()];
		if ($this->isOpenCatalogiInstalled() === true) {
			$actions[] = $questions->askAboutDossier();
		}

		$actions[] = $questions->reply();
		return $actions;
	}//end questionActions()

	/**
	 * The portal page that lists the resident's questions.
	 *
	 * @return array<string, mixed> The page declaration.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-questions-and-the-answers-req-qcd-003
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	private function questionsPage(): array {
		return [
			'id' => 'questions',
			'label' => 'Mijn vragen',
			'group' => self::GROUP_CONTACT,
			'icon' => 'CommentQuestion',
			'blocks' => [
				[
					'type' => 'richText',
					'markdown' => 'Hier lees je de antwoorden op vragen die je over je dossiers stelde.',
				],
				['type' => 'collection', 'collection' => 'myQuestions'],
				// The question the resident selects in the list above: its
				// timeline, its dossier and the reply form.
				['type' => 'detail', 'collection' => 'myQuestions'],
			],
		];
	}//end questionsPage()

	/**
	 * The resident's own requests and complaints, scoped on `portalSubject`.
	 *
	 * Scoped like `myQuestions`: portaliq stamps the resident's subjectRef on
	 * create and reads it back, so no claim is needed and a resident without
	 * an organisation (a DigiD resident, `citizen` or `client` without a
	 * `clientId` claim) reads exactly what they filed. The own request carries
	 * `channel: web`, which keeps it apart from a question (`channel: portal`).
	 * Projected to the same client-safe fields as the organisation's lists.
	 *
	 * @return array<int, array<string, mixed>> The two collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function ownTicketCollections(): array {
		return [
			[
				'id' => 'ownRequests',
				'register' => self::REGISTER,
				'schema' => 'ticket',
				'filter' => ['ticketType' => 'request', 'channel' => 'web'],
				'scopeField' => 'portalSubject',
				'label' => 'Mijn verzoeken',
				'listable' => true,
				'fields' => ['title', 'category', 'status', 'description', 'occurredAt', 'customerMessage'],
				'columns' => [
					['field' => 'title', 'label' => 'Onderwerp'],
					['field' => 'status', 'label' => 'Status', 'render' => 'badge', 'valueLabels' => self::STATUS_LABELS],
					['field' => 'occurredAt', 'label' => 'Ingediend', 'render' => 'date'],
				],
				'detail' => ['layout' => 'card', 'fields' => ['title', 'category', 'status', 'description', 'occurredAt', 'customerMessage']],
				'defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc'],
			],
			[
				'id' => 'ownComplaints',
				'register' => self::REGISTER,
				'schema' => 'ticket',
				'filter' => ['ticketType' => 'complaint'],
				'scopeField' => 'portalSubject',
				'label' => 'Mijn klachten',
				'listable' => true,
				'fields' => ['title', 'complaintCategory', 'status', 'description', 'occurredAt', 'customerMessage'],
				'columns' => [
					['field' => 'title', 'label' => 'Onderwerp'],
					['field' => 'status', 'label' => 'Status', 'render' => 'badge', 'valueLabels' => self::STATUS_LABELS],
					['field' => 'occurredAt', 'label' => 'Ingediend', 'render' => 'date'],
				],
				'detail' => ['layout' => 'card', 'fields' => ['title', 'complaintCategory', 'status', 'description', 'occurredAt', 'customerMessage']],
				'defaultSort' => ['field' => 'occurredAt', 'direction' => 'desc'],
			],
		];
	}//end ownTicketCollections()

	/**
	 * The resident's own intake forms for a request and a complaint.
	 *
	 * The scope stamp is the resident's own subjectRef in `portalSubject`
	 * (no `scopeClaim`), so the write never depends on a claim the resident
	 * lacks. The kind and the channel are stamped server-side; the client
	 * only writes the intake fields.
	 *
	 * @return array<int, array<string, mixed>> The two create actions.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function ownTicketActions(): array {
		return [
			[
				'id' => 'createOwnRequest',
				'type' => 'create',
				'label' => 'Een verzoek indienen',
				'register' => self::REGISTER,
				'schema' => 'ticket',
				'defaults' => ['ticketType' => 'request', 'channel' => 'web'],
				'scopeField' => 'portalSubject',
				'fields' => ['title', 'description', 'category'],
				'fieldConfigs' => [
					'title' => ['label' => 'Onderwerp', 'required' => true, 'size' => 'large', 'placeholder' => 'Waar gaat je verzoek over?'],
					'description' => ['label' => 'Omschrijving', 'required' => true, 'size' => 'full', 'placeholder' => 'Beschrijf je verzoek zo volledig mogelijk'],
					'category' => ['label' => 'Categorie'],
				],
				'submitLabel' => 'Verzoek indienen',
				'successMessage' => 'Je verzoek is ingediend',
			],
			[
				'id' => 'createOwnComplaint',
				'type' => 'create',
				'label' => 'Een klacht indienen',
				'register' => self::REGISTER,
				'schema' => 'ticket',
				'defaults' => ['ticketType' => 'complaint', 'channel' => 'web'],
				'scopeField' => 'portalSubject',
				'fields' => ['title', 'description', 'complaintCategory'],
				'fieldConfigs' => [
					'title' => ['label' => 'Onderwerp', 'required' => true, 'size' => 'large', 'placeholder' => 'Waar gaat je klacht over?'],
					'description' => ['label' => 'Omschrijving', 'required' => true, 'size' => 'full', 'placeholder' => 'Wat ging er mis?'],
					'complaintCategory' => ['label' => 'Soort klacht'],
				],
				'submitLabel' => 'Klacht indienen',
				'successMessage' => 'Je klacht is ingediend',
			],
		];
	}//end ownTicketActions()

	/**
	 * The resident's own requests and complaints pages: the form, then the list.
	 *
	 * @return array<int, array<string, mixed>> The two pages.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function ownTicketPages(): array {
		return [
			[
				'id' => 'requests',
				'label' => 'Mijn verzoeken',
				'group' => self::GROUP_CONTACT,
				'icon' => 'MessageText',
				'blocks' => [
					[
						'type' => 'richText',
						'markdown' => 'Dien een nieuw verzoek in of bekijk de status van je lopende verzoeken.',
					],
					['type' => 'action', 'action' => 'createOwnRequest'],
					['type' => 'collection', 'collection' => 'ownRequests'],
				],
			],
			[
				'id' => 'complaints',
				'label' => 'Mijn klachten',
				'group' => self::GROUP_CONTACT,
				'icon' => 'AlertCircle',
				'blocks' => [
					[
						'type' => 'richText',
						'markdown' => 'Dien een klacht in of bekijk hoe het met je klachten staat.',
					],
					['type' => 'action', 'action' => 'createOwnComplaint'],
					['type' => 'collection', 'collection' => 'ownComplaints'],
				],
			],
		];
	}//end ownTicketPages()

	/**
	 * Whether opencatalogi, which holds the resident's dossiers, is installed.
	 *
	 * Duck-typed: an enabled app's classes autoload, a missing or disabled one's
	 * do not. Protected so a test can answer it both ways.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	protected function isOpenCatalogiInstalled(): bool {
		return class_exists('OCA\\OpenCatalogi\\AppInfo\\Application');
	}//end isOpenCatalogiInstalled()

	/**
	 * The conversation on one question, for the `myQuestions` timeline.
	 *
	 * Called by the portal with a question id it already read under the
	 * resident's own scope. A question that cannot be read answers an empty
	 * history rather than an error page.
	 *
	 * @param string $id The question id.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	public function questionTimeline(string $id): array {
		$detail = $this->questionDetail();
		if ($detail === null) {
			return [];
		}

		return $detail->timeline(ticketId: $id);
	}//end questionTimeline()

	/**
	 * The conversation on one organisation ticket, for the `clientRequests`
	 * messages block: both ways, from the ticket's own client only.
	 *
	 * @param string $id The request ticket id, already proven to be the organisation's.
	 *
	 * @return array<int, array<string, mixed>> The message entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	public function requestMessages(string $id): array {
		if ($this->conversation === null) {
			return [];
		}

		return $this->conversation->messages(requestId: $id);
	}//end requestMessages()

	/**
	 * The status timeline of one organisation ticket, for the
	 * `clientRequests` timeline: status and moment only, never who.
	 *
	 * @param string $id The request ticket id, already proven to be the organisation's.
	 *
	 * @return array<int, array<string, mixed>> The timeline entries.
	 *
	 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function requestTimeline(string $id): array {
		if ($this->conversation === null) {
			return [];
		}

		return $this->conversation->timeline(requestId: $id, labels: self::STATUS_LABELS);
	}//end requestTimeline()

	/**
	 * What one question is about, for the `myQuestions` item list: the Woo
	 * request it became and the dossier's documents with their links.
	 *
	 * @param string $id The question id, already proven to be the resident's.
	 *
	 * @return array<int, array<string, mixed>> The items.
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-converted-question-links-to-the-woo-request-req-qdp-002
	 */
	public function questionDossierItems(string $id): array {
		$detail = $this->questionDetail();
		if ($detail === null) {
			return [];
		}

		return $detail->dossierItems(ticketId: $id);
	}//end questionDossierItems()

	/**
	 * The service behind the question detail, when the container provided it.
	 *
	 * Protected so a test can hand in a double.
	 *
	 * @return QuestionDetailServiceInterface|null The service, or null when it cannot be built.
	 *
	 * @spec openspec/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	protected function questionDetail(): ?QuestionDetailServiceInterface {
		return $this->questionDetail;
	}//end questionDetail()
}//end class
