<?php

/**
 * Unit tests for the Portaliq portal contribution provider.
 *
 * Pins pipelinq's ADR-046 contract-v2 contribution: dependency-free
 * duck-typed shape (inert without portaliq), the v2 getAudiences() + v1
 * getAudience() pair, the per-audience manifest (collections, scoping map,
 * claim names, minTrust), the conservative create-action whitelists and the
 * client-safe read-field projections on the contactmoment and booking
 * collections. Also pins the scoping map + projection whitelists against the
 * register JSONs at HEAD so a schema drift (renamed scope property, dropped
 * whitelist field) fails here instead of silently scoping portal reads to
 * nothing or dropping a projected column.
 *
 * Since unify-ticket-supertype, requests/complaints/contactmomenten are all rows
 * of the ONE `ticket` schema discriminated by `ticketType`. The tests below pin
 * that every ticket-backed collection carries a narrowing `filter` and every
 * ticket-backed create action carries a server-side `defaults` stamp on that
 * discriminator — dropping either would collapse all three kinds into one
 * surface, so it must fail here rather than leak.
 *
 * Subjects use nil-pattern UUIDs per the change design.md Seed Data section —
 * self-evidently fake, never colliding with live data.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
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
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalContributionProvider;
use OCA\Pipelinq\Portal\PortalTicketReply;
use OCA\Pipelinq\Service\Portal\QuestionDetailService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pin the declarative portal contribution manifest.
 *
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 */
final class PortalContributionProviderTest extends TestCase {
	/**
	 * Server-derived subject fixture for the client audience (nil UUIDs).
	 *
	 * @var array<string, mixed>
	 */
	private const CLIENT_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000001',
		'audience' => 'client',
		'organisation' => '00000000-0000-0000-0000-000000000002',
		'trust' => 'substantial',
	];

	/**
	 * Server-derived subject fixture for the customer audience (nil UUIDs).
	 *
	 * @var array<string, mixed>
	 */
	private const CUSTOMER_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000003',
		'audience' => 'customer',
		'organisation' => '00000000-0000-0000-0000-000000000002',
		'trust' => 'substantial',
	];

	/**
	 * Server-derived subject fixture for the citizen audience (nil UUIDs).
	 *
	 * @var array<string, mixed>
	 */
	private const CITIZEN_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000004',
		'audience' => 'citizen',
		'organisation' => '00000000-0000-0000-0000-000000000002',
		'trust' => 'substantial',
	];

	/**
	 * The provider under test (direct construction — no container).
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * Construct the provider directly, as portaliq's registry would.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->provider = new PortalContributionProvider();
	}//end setUp()

	/**
	 * Scenario: Provider is discoverable and inert without portaliq.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testProviderIsPlainAndDependencyFree(): void {
		$reflection = new ReflectionClass(PortalContributionProvider::class);

		$this->assertSame(
			'OCA\\Pipelinq\\Portal\\PortalContributionProvider',
			$reflection->getName(),
			'Provider must live at the convention FQCN portaliq probes for'
		);
		$this->assertSame([], $reflection->getInterfaceNames(), 'Duck-typed: no implements clause allowed');
		$this->assertFalse($reflection->getParentClass(), 'Provider must not extend anything');
		$constructor = $reflection->getConstructor();
		$this->assertSame(0, $constructor?->getNumberOfRequiredParameters() ?? 0, 'Provider must build without any argument');

		$source = (string)file_get_contents((string)$reflection->getFileName());
		$this->assertStringNotContainsStringIgnoringCase(
			'portaliq',
			preg_replace('/\/\*.*?\*\/|\/\/[^\n]*/s', '', $source) ?? '',
			'Provider code must reference no portaliq symbol (comments excluded)'
		);
	}//end testProviderIsPlainAndDependencyFree()

	/**
	 * Scenario: Audiences advertised on both contract versions.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testAudiencesOnBothContractVersions(): void {
		$this->assertSame(['client', 'customer', 'citizen'], $this->provider->getAudiences());
		$this->assertSame('client', $this->provider->getAudience(), 'v1 fallback must return the primary audience');
	}//end testAudiencesOnBothContractVersions()

	/**
	 * A client organisation accepts its own quotes in the portal (lane
	 * contract-flow: the signed quote is the contract): the quotes and their
	 * lines on the client's clientId claim, the sign/decline/viewDocument
	 * signing contract (board conduction/PtContractSign), and both pages off
	 * the menu so a portal names them where it wants them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public function testTheClientAcceptsItsOwnQuotes(): void {
		$manifest    = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$collections = $this->indexById($manifest['collections']);
		foreach (['myQuotes' => 'salesQuote', 'myQuoteLines' => 'salesQuoteLine'] as $id => $schema) {
			$this->assertSame($schema, $collections[$id]['schema']);
		}

		$this->assertSame('client', $collections['myQuotes']['scopeField']);
		$this->assertSame('clientId', $collections['myQuotes']['scopeClaim']);
		$actions = $this->indexById($manifest['actions']);
		foreach (['sign', 'decline', 'viewDocument'] as $id) {
			$this->assertArrayHasKey($id, $actions);
		}

		$this->assertArrayNotHasKey('acceptQuote', $actions, 'a client signs in the sign dialog (PtContractSign)');
		$pages = $this->indexById($manifest['pages']);
		$this->assertFalse($pages['quotes']['menu']);
		$this->assertFalse($pages['quote']['menu']);
	}//end testTheClientAcceptsItsOwnQuotes()

	/**
	 * Scenario: Client sees org-scoped read collections.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-client-sees-org-scoped-read-collections
	 */
	public function testClientCollectionsAreOrgScoped(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$collections = $this->indexById($manifest['collections']);
		$this->assertSame(
			['clientComplaints', 'clientContactmoments', 'clientContracts', 'clientOrganisation', 'clientRequests', 'myMessages', 'myQuestions', 'myQuoteLines', 'myQuotes', 'ownComplaints', 'ownRequests'],
			$this->sortedKeys($collections),
			'Client audience exposes request, complaint, contract, (field-projected) contactmoment, the resident\'s own questions about a dossier, and their own requests and complaints'
		);

		// Requests, complaints and contactmomenten are now all `ticket` rows; the
		// per-collection ticketType filter is the ONLY thing keeping them apart.
		$expected = [
			'clientRequests' => ['ticket', 'client', 'request'],
			'clientComplaints' => ['ticket', 'client', 'complaint'],
			'clientContracts' => ['salesContract', 'clientRef', null],
			'clientOrganisation' => ['client', 'id', null],
			'clientContactmoments' => ['ticket', 'client', 'interaction'],
		];
		foreach ($expected as $id => [$schema, $scopeField, $ticketType]) {
			$this->assertSame('pipelinq', $collections[$id]['register']);
			$this->assertSame($schema, $collections[$id]['schema']);
			$this->assertSame($scopeField, $collections[$id]['scopeField']);
			$this->assertSame('clientId', $collections[$id]['scopeClaim'], 'Client surfaces scope by the clientId claim');
			$this->assertTrue($collections[$id]['listable']);

			if ($ticketType === null) {
				$this->assertArrayNotHasKey('filter', $collections[$id], 'Non-ticket collections declare no discriminator narrowing');
				continue;
			}

			$this->assertSame(
				['ticketType' => $ticketType],
				$collections[$id]['filter'],
				"'{$id}' must narrow the ticket supertype to ticketType '{$ticketType}'"
			);
		}

		// The three ticket surfaces must narrow to three DISTINCT kinds — if two
		// ever collapsed onto the same discriminator (or one dropped its filter),
		// a client would see other kinds' tickets in the wrong list.
		// Only the org-scoped ticket collections: `myQuestions` is scoped by the
		// resident's own subject reference, not by the client organisation, and
		// has its own test below. The `myMessages` inbox narrows interactions
		// further to the portal channel and has its own test too.
		$ticketTypes = array_column(
			array_column(
				array_filter($manifest['collections'], static fn (array $c): bool => $c['schema'] === 'ticket'
					&& ($c['scopeField'] ?? '') === 'client' && ($c['kind'] ?? '') !== 'inbox'),
				'filter'
			),
			'ticketType'
		);
		sort($ticketTypes);
		$this->assertSame(['complaint', 'interaction', 'request'], $ticketTypes, 'Each ticket collection narrows to its own kind');

		$schemas = array_column($manifest['collections'], 'schema');
		$this->assertNotContains('appointmentBooking', $schemas, 'booking is a customer surface, never in the client manifest');
		$this->assertSame(
			[],
			array_intersect(['request', 'complaint', 'interaction'], $schemas),
			'The request/complaint/contactmoment schemas are retired — every one of them is a ticket row now'
		);
	}//end testClientCollectionsAreOrgScoped()

	/**
	 * Scenario: Client create actions are conservative whitelists.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testClientActionsAreConservativeWhitelists(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		// The create actions only; the Woo question endpoint actions have their
		// own tests below.
		$actions = $this->indexById(array_filter($manifest['actions'], static fn (array $a): bool => ($a['type'] ?? '') === 'create'));
		$this->assertSame(['askQuestion', 'createComplaint', 'createOwnComplaint', 'createOwnRequest', 'createRequest', 'replyToRequest'], $this->sortedKeys($actions));

		// Both intakes write the unified `ticket` schema. The kind is stamped
		// server-side from `defaults` — never taken from the client — and the
		// complaint's classification is `complaintCategory` (an enum), NOT the
		// supertype's free-text `category`, which belongs to the request.
		$expected = [
			'createRequest' => ['request', ['title', 'description', 'category', 'requestType', 'environment', 'affectedApp', 'topic', 'appToInstall', 'noticedAt', 'impactScope', 'desiredStart', 'organisationName', 'package', 'userCount', 'requestedAddress', 'dataLocation', 'attachmentIds']],
			'createComplaint' => ['complaint', ['title', 'description', 'complaintCategory']],
		];
		foreach (['createRequest', 'createComplaint'] as $id) {
			$this->assertSame('client', $actions[$id]['scopeField'], "'{$id}' keeps the organisation's scope");
			$this->assertSame('clientId', $actions[$id]['scopeClaim'], "'{$id}' keeps the organisation's scope");
		}

		foreach ($expected as $id => [$ticketType, $fields]) {
			$this->assertSame('create', $actions[$id]['type']);
			$this->assertSame('pipelinq', $actions[$id]['register']);
			$this->assertSame('ticket', $actions[$id]['schema']);
			$this->assertSame(
				['ticketType' => $ticketType],
				$actions[$id]['defaults'],
				"'{$id}' must stamp ticketType '{$ticketType}' server-side"
			);
			$this->assertSame($fields, $actions[$id]['fields']);
			$this->assertNotContains(
				'ticketType',
				$actions[$id]['fields'],
				'ticketType is a server-side default, never a client-writable field — a client must not be able to file a complaint through the request form'
			);
		}

		$forbidden = [
			'status',
			'assignee',
			'assignedTo',
			'priority',
			'pipeline',
			'queue',
			'stage',
			'slaDeadline',
			'slaStatus',
			'client',
			'contact',
			'resolution',
			'resolvedAt',
		];
		foreach ($actions as $action) {
			foreach ($forbidden as $field) {
				$this->assertNotContains($field, $action['fields'], "Whitelist must never expose '{$field}'");
			}
		}
	}//end testClientActionsAreConservativeWhitelists()

	/**
	 * Every collection and action that scopes on the client reads the one
	 * client claim portaliq's client link writes (`clientId`). A second name
	 * (`clientRef`) left Berichten empty on Mijn Conduction although messages
	 * were seeded: the inbox scoped on a claim no account carried.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-portal-client-claim/specs/portal-contribution/spec.md#requirement-every-pipelinq-portal-declaration-reads-the-client-from-the-one-client-claim
	 */
	public function testEveryClientScopeReadsTheOneClientClaim(): void {
		$claims = [];
		foreach ([self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			$this->assertIsArray($manifest);
			foreach ([...$manifest['collections'], ...($manifest['actions'] ?? [])] as $declaration) {
				if (isset($declaration['scopeClaim']) === true) {
					$claims[] = $declaration['scopeClaim'];
				}
			}
		}

		$this->assertNotContains('clientRef', $claims);
		$this->assertContains('clientId', $claims);
		$this->assertSame([], array_values(array_diff(array_unique($claims), ['clientId', 'contactId', 'customerUid'])));
	}//end testEveryClientScopeReadsTheOneClientClaim()

	/**
	 * Scenario: the organisation's contact reads and answers its portal
	 * messages (board conduction/PtMessages). A Mijn Conduction contact signs
	 * in with the `client` audience, so the inbox has to be in that manifest
	 * too, not only in the B2C `customer` one: without it Berichten stayed
	 * empty while the client's messages were there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
	 */
	public function testClientReadsAndAnswersItsPortalMessages(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$inboxes = array_values(array_filter($manifest['collections'], static fn (array $c): bool => ($c['kind'] ?? '') === 'inbox'));
		$this->assertSame(['myMessages'], array_column($inboxes, 'id'));
		$this->assertSame('client', $inboxes[0]['scopeField']);
		$this->assertSame('clientId', $inboxes[0]['scopeClaim']);
		$this->assertSame(['ticketType' => 'interaction', 'channel' => 'portal'], $inboxes[0]['filter']);
		$this->assertContains('replyToMessage', array_column($manifest['actions'], 'id'));
		$this->assertContains('sendMessage', array_column($manifest['actions'], 'id'));
	}//end testClientReadsAndAnswersItsPortalMessages()

	/**
	 * Scenario: Customer sees own DSAR and loyalty surfaces.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testCustomerCollectionsAreSubjectScoped(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$this->assertIsArray($manifest);

		$collections = $this->indexById($manifest['collections']);
		// consume-or-dsar removed the customerAvgVerzoeken collection: DSAR
		// cases moved to OpenRegister's data-subject-requests register.
		// salesQuote: the client's own quotes (board zuidwaard/PtQuoteAccept).
		// ticket: the client's portal messages (board zuidwaard/PtMessages).
		$this->assertSame(['customerBookings', 'customerLoyalty', 'myMessages', 'myQuoteLines', 'myQuotes'], $this->sortedKeys($collections));
		$this->assertSame('inbox', $collections['myMessages']['kind']);
		$this->assertSame('clientId', $collections['myMessages']['scopeClaim']);
		$this->assertSame('client', $collections['myQuotes']['scopeField']);
		$this->assertSame('clientId', $collections['myQuotes']['scopeClaim']);

		$loyalty = $collections['customerLoyalty'];
		$this->assertSame('pipelinq', $loyalty['register']);
		$this->assertSame('customerLoyaltyAccount', $loyalty['schema']);
		$this->assertSame('customerId', $loyalty['scopeField']);
		$this->assertSame('customerUid', $loyalty['scopeClaim'], 'Loyalty scopes by the NC contact UID claim — a different identifier space than contactId');
		$this->assertTrue($loyalty['listable']);

		$booking = $collections['customerBookings'];
		$this->assertSame('pipelinq', $booking['register']);
		$this->assertSame('appointmentBooking', $booking['schema']);
		$this->assertSame('customerId', $booking['scopeField']);
		$this->assertSame('customerUid', $booking['scopeClaim'], 'Booking scopes by the NC addressbook contact ref — same customerUid claim space as loyalty');
		$this->assertSame('substantial', $booking['minTrust'], 'Booking notes may carry special-category (allergy) data — eIDAS-substantial floor');
		$this->assertTrue($booking['listable']);

		$schemas = array_column($manifest['collections'], 'schema');
		$this->assertContains('appointmentBooking', $schemas, 'booking is now field-projected in, not excluded');
		$this->assertNotContains('berichtenboxMessage', $schemas, 'Berichtenbox stays BSN-scoped, not contact/customer-scoped — no inbox');
		// The one inbox is the client's portal messages, scoped by their client record, never by a BSN.
		foreach ($manifest['collections'] as $collection) {
			if (array_key_exists('kind', $collection) === true) {
				$this->assertSame('myMessages', $collection['id'], 'Only the client-scoped messages inbox ships');
				$this->assertSame('client', $collection['scopeField']);
			}
		}
	}//end testCustomerCollectionsAreSubjectScoped()

	/**
	 * Scenario: no customer actions remain after DSAR moved to OpenRegister.
	 *
	 * consume-or-dsar removed the createAvgVerzoek intake action (pipelinq no
	 * longer owns the avgVerzoek schema; citizen DSAR intake is OpenRegister's
	 * responsibility). The customer contribution ships no actions.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consume-or-dsar/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-014--openregister-compliance-subsystem-consumption-boundary
	 */
	public function testCustomerHasNoActionsAfterDsarMovedToOr(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$this->assertIsArray($manifest);
		// The customer actions: accepting their own quote (PtQuoteAccept) and
		// replying to their own portal message, with files (REQ-CMP-003).
		$this->assertSame(expected: ['acceptQuote', 'replyToMessage'], actual: array_column($manifest['actions'], 'id'));
	}//end testCustomerHasNoActionsAfterDsarMovedToOr()

	/**
	 * The organisation record declares the service-levels block, whose provider hands the organisation id to the service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-this-months-service-levels-against-its-targets
	 */
	public function testClientServiceLevelsDelegatesToTheService(): void {
		$service = $this->createMock(type: \OCA\Pipelinq\Service\Portal\ClientServiceLevels::class);
		$service->expects($this->once())->method('forClient')->with('client-7')->willReturn([['kind' => 'firstResponse']]);
		$provider = new PortalContributionProvider(serviceLevels: $service);

		$this->assertSame([['kind' => 'firstResponse']], $provider->clientServiceLevels(clientId: 'client-7'));
		$this->assertSame([], (new PortalContributionProvider())->clientServiceLevels(clientId: 'client-7'));

		// Declared on the organisation's own record, whose id is the caller's clientId.
		$organisation = $this->indexById($provider->getContribution(self::CLIENT_SUBJECT)['collections'])['clientOrganisation'];
		$this->assertSame('id', $organisation['scopeField']);
		$this->assertSame('clientId', $organisation['scopeClaim']);
		$this->assertSame('clientServiceLevels', $organisation['serviceLevels']['provider']);
		$this->assertTrue(method_exists($provider, $organisation['serviceLevels']['provider']));
	}//end testClientServiceLevelsDelegatesToTheService()

	/**
	 * Scenario: Unknown audience yields null (fail-closed).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testUnknownAudienceYieldsNull(): void {
		$this->assertNull($this->provider->getContribution(['audience' => 'supplier']));
		$this->assertNull($this->provider->getContribution([]));
		$this->assertNull($this->provider->getContribution(['subjectRef' => '00000000-0000-0000-0000-000000000009']));
		$this->assertNull($this->provider->getContribution(['audience' => '']));
	}//end testUnknownAudienceYieldsNull()

	/**
	 * Scenario: every action is a create action or a pipelinq endpoint action.
	 *
	 * Wave 1 shipped create actions only. The Woo question actions are endpoint
	 * actions, because the dossier owner check needs server code; each points
	 * at pipelinq's own verified receiver and never names a register or schema
	 * portaliq would write to directly.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	public function testActionsAreCreateOrOwnEndpointActions(): void {
		foreach ([self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT, self::CITIZEN_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);
			foreach ($manifest['actions'] as $action) {
				if (array_key_exists('endpoint', $action) === false) {
					$this->assertSame('create', $action['type']);
					continue;
				}

				$this->assertMatchesRegularExpression(
					pattern: '#^/index\.php/apps/pipelinq/api/portal/(questions|quotes/(accept|sign|decline|document)|contracts/sign|contracts/refuse|messages/reply|messages$|requests/resolve|requests/approve|requests/reply)#',
					string: $action['endpoint']
				);
				$this->assertSame('POST', $action['method']);
				$this->assertArrayNotHasKey('register', $action, 'an endpoint action never lets portaliq write directly');
				$this->assertArrayNotHasKey('schema', $action);
				$this->assertArrayNotHasKey('type', $action);
			}
		}
	}//end testActionsAreCreateOrOwnEndpointActions()

	/**
	 * Scenario: Client contactmoment ships a client-safe field projection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-projected-collections/specs/portal-contribution/spec.md
	 */
	public function testClientContactmomentIsFieldProjected(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$contactmoment = $this->indexById($manifest['collections'])['clientContactmoments'];
		$this->assertSame('ticket', $contactmoment['schema']);
		$this->assertSame(['ticketType' => 'interaction'], $contactmoment['filter'], 'Narrowed to logged interactions only');
		$this->assertSame('client', $contactmoment['scopeField']);
		$this->assertSame('clientId', $contactmoment['scopeClaim']);
		$this->assertArrayNotHasKey('minTrust', $contactmoment, 'B2B contactmoment carries no special-category data — no trust floor');
		$this->assertSame(
			['title', 'channel', 'outcome', 'occurredAt'],
			$contactmoment['fields'],
			'Only the client-safe interaction facts are projected'
		);

		// Staff-only / internal properties must never appear in the whitelist —
		// the CTI union fields merged in by register.d/70-cti.json, and (since the
		// ticket supertype merged all three kinds into one schema) the request /
		// complaint properties this collection must not carry.
		$forbidden = [
			'notes',
			'description',
			'channelMetadata',
			'duration',
			'assignee',
			'contactsUid',
			'parentTicket',
			'category',
			'complaintCategory',
			'status',
			'priority',
			'pipeline',
			'stage',
			'contact',
			'resolution',
			'recording_url',
			'disposition_notes',
			'agent_skill',
			'from_number',
			'to_number',
			'external_call_id',
		];
		foreach ($forbidden as $field) {
			$this->assertNotContains($field, $contactmoment['fields'], "Projection must never expose '{$field}'");
		}
	}//end testClientContactmomentIsFieldProjected()

	/**
	 * Scenario: Client complaints ship a client-safe field projection.
	 *
	 * This collection was unprojected while it read the narrow `complaint` schema.
	 * `ticket` is a supertype whose properties are a strict superset, so without a
	 * whitelist the unification alone would newly leak the contactmoment CTI
	 * internals, the internal `notes` and the back-office fields to the client.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-projected-collections/specs/portal-contribution/spec.md
	 */
	public function testClientComplaintsAreFieldProjected(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$complaints = $this->indexById($manifest['collections'])['clientComplaints'];
		$this->assertSame('ticket', $complaints['schema']);
		$this->assertSame(['ticketType' => 'complaint'], $complaints['filter']);
		$this->assertSame(
			['title', 'complaintCategory', 'status', 'description', 'occurredAt', 'customerMessage'],
			$complaints['fields'],
			'Only the client-safe complaint facts are projected'
		);

		// Supertype bleed-through: CTI call internals and contactmoment/back-office
		// properties ride along on `ticket` and must never reach a B2B client.
		$forbidden = [
			'notes',
			'channelMetadata',
			'duration',
			'assignee',
			'contactsUid',
			'parentTicket',
			'pipeline',
			'stage',
			'contact',
			'priority',
			'queue',
			'slaDeadline',
			'slaStatus',
			'recording_url',
			'disposition_notes',
			'agent_skill',
			'from_number',
			'to_number',
			'external_call_id',
		];
		foreach ($forbidden as $field) {
			$this->assertNotContains($field, $complaints['fields'], "Projection must never expose '{$field}'");
		}
	}//end testClientComplaintsAreFieldProjected()

	/**
	 * Scenario: a contact reads the organisation's team at the supplier.
	 *
	 * The clientOrganisation collection carries the portal team (board
	 * conduction/PtHome 'Je team bij Conduction'), written for the client on
	 * purpose, and still keeps the back-office account owner behind.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-its-team-at-the-supplier
	 */
	public function testClientOrganisationCarriesThePortalTeam(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$organisation = $this->indexById($manifest['collections'])['clientOrganisation'];
		$this->assertSame(['name', 'address', 'email', 'website', 'customerNumber', 'portalTeam'], $organisation['fields']);
		foreach (['accountOwner', 'lifecycleStage', 'segment', 'notes', 'churnRisk'] as $field) {
			$this->assertNotContains($field, $organisation['fields'], "Projection must never expose '{$field}'");
		}
	}//end testClientOrganisationCarriesThePortalTeam()

	/**
	 * The clientContracts collection carries what the client's contract pages
	 * read and keeps the back-office contract fields behind.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testClientContractsKeepBackOfficeFieldsBehind(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$contracts = $this->indexById($manifest['collections'])['clientContracts'];
		foreach (['contractNumber', 'title', 'status', 'startDate', 'lineItems'] as $field) {
			$this->assertContains($field, $contracts['fields']);
		}
		foreach (['ownerId', 'renewalLeadRef', 'predecessorContractRef', 'invoiceReference', 'cancelReason'] as $field) {
			$this->assertNotContains($field, $contracts['fields'], "Projection must never expose '{$field}'");
		}
	}//end testClientContractsKeepBackOfficeFieldsBehind()

	/**
	 * Scenario: the resident reads the handler's message on a request or complaint.
	 *
	 * A handler writes `customerMessage` on a ticket for the resident to read,
	 * but the portal projections did not carry it, so it never left the
	 * server (pipelinq#2074). The internal `notes` must still stay behind.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/messaging-saved-replies/spec.md#requirement-an-agent-answers-the-customer-on-the-ticket-req-msr-004
	 */
	public function testRequestsAndComplaintsCarryTheCustomerMessage(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);
		$collections = $this->indexById($manifest['collections']);

		foreach (['clientRequests', 'clientComplaints'] as $id) {
			$this->assertContains('customerMessage', $collections[$id]['fields'], "{$id} must project the message to the customer");
			$this->assertNotContains('notes', $collections[$id]['fields'], "{$id} must keep the internal notes back");
		}

		$this->assertContains(
			'customerMessage',
			$collections['clientRequests']['detail']['fields'],
			'The request detail must show the message to the customer'
		);
	}//end testRequestsAndComplaintsCarryTheCustomerMessage()

	/**
	 * Scenario: Customer booking ships a customer-safe field projection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-projected-collections/specs/portal-contribution/spec.md
	 */
	public function testCustomerBookingIsFieldProjected(): void {
		$manifest = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$this->assertIsArray($manifest);

		$booking = $this->indexById($manifest['collections'])['customerBookings'];
		$this->assertSame('appointmentBooking', $booking['schema']);
		$this->assertSame('customerId', $booking['scopeField']);
		$this->assertSame('customerUid', $booking['scopeClaim']);
		$this->assertSame('substantial', $booking['minTrust']);
		$this->assertSame(
			['serviceId', 'startAt', 'endAt', 'status', 'notes', 'depositAmount', 'depositPaidAt'],
			$booking['fields'],
			'Only the customer-facing booking facts are projected'
		);

		// Staff-only, audit and provenance properties must never be whitelisted.
		$forbidden = [
			'internalNotes',
			'statusHistory',
			'resourceAssignments',
			'source',
			'cancelledBy',
			'cancellationReason',
			'previousBookingId',
			'confirmationSentAt',
			'reminderSentAt',
			'noShowFeeChargedAt',
		];
		foreach ($forbidden as $field) {
			$this->assertNotContains($field, $booking['fields'], "Projection must never expose '{$field}'");
		}
	}//end testCustomerBookingIsFieldProjected()

	/**
	 * Pin the scoping map + whitelists against the register JSONs at HEAD.
	 *
	 * Every declared scopeField, every projected collection field and every
	 * whitelisted action field must exist as a property on the declared schema
	 * in the shipped register config, so register drift breaks this test
	 * instead of silently emptying portal scopes or dropping a projected column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-projected-collections/specs/portal-contribution/spec.md
	 */
	public function testManifestMatchesShippedRegisterSchemas(): void {
		$schemaProperties = $this->loadRegisterSchemaProperties();

		foreach ([self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT, self::CITIZEN_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);

			foreach ($manifest['collections'] as $collection) {
				$schema = $collection['schema'];
				$this->assertArrayHasKey($schema, $schemaProperties, "Schema '{$schema}' must exist in the shipped register config");
				// `id`/`uuid` scope on the row's own identity (portaliq's PortalObjectReader
				// reads that one object), so they are no schema property.
				$this->assertContains($collection['scopeField'],
					[...$schemaProperties[$schema], 'id', 'uuid'],
					"scopeField '{$collection['scopeField']}' must exist on schema '{$schema}'"
				);

				// Field-projected collections: every whitelisted read field must
				// exist on the schema, else projection silently drops a column.
				// The two envelope moments portaliq keeps on request are no schema property.
				foreach (($collection['fields'] ?? []) as $field) {
					$this->assertContains($field,
						[...$schemaProperties[$schema], '@self.updated', '@self.created'],
						"Projected field '{$field}' must exist on schema '{$schema}'"
					);
				}

				// A narrowing filter over a property the schema does not have would
				// silently match nothing (or, worse, be ignored) — pin it too.
				foreach (array_keys(($collection['filter'] ?? [])) as $property) {
					$this->assertContains($property,
						$schemaProperties[$schema],
						"Filter property '{$property}' must exist on schema '{$schema}'"
					);
				}
			}

			foreach ($manifest['actions'] as $action) {
				if (array_key_exists('schema', $action) === false) {
					// An endpoint action: its fields are the receiver's request
					// parameters, not schema properties.
					continue;
				}

				$schema = $action['schema'];
				$this->assertArrayHasKey($schema, $schemaProperties);
				foreach ($action['fields'] as $field) {
					$this->assertContains($field, $schemaProperties[$schema], "Whitelisted field '{$field}' must exist on schema '{$schema}'");
				}

				// Server-side defaults are written to OR verbatim — an unknown
				// property here would fail schema validation at create time.
				foreach (array_keys(($action['defaults'] ?? [])) as $property) {
					$this->assertContains($property,
						$schemaProperties[$schema],
						"Default property '{$property}' must exist on schema '{$schema}'"
					);
				}
			}
		}
	}//end testManifestMatchesShippedRegisterSchemas()

	/**
	 * Scenario: every ticket-backed surface carries its kind discriminator.
	 *
	 * `ticket` is a supertype: without a narrowing `filter` a collection lists ALL
	 * kinds (a client's complaints and logged contactmomenten would surface in the
	 * requests list), and without a `defaults` stamp a create action either fails
	 * the schema's `required` ticketType or lets the client choose the kind. This
	 * is a generic guard: any ticket surface added later must declare both, and the
	 * value must be one of the schema's three enum members.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-projected-collections/specs/portal-contribution/spec.md
	 */
	public function testTicketSurfacesCarryKindDiscriminator(): void {
		$kinds = ['request', 'complaint', 'interaction'];

		foreach ([self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT, self::CITIZEN_SUBJECT] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			$this->assertIsArray($manifest);

			foreach ($manifest['collections'] as $collection) {
				if ($collection['schema'] !== 'ticket') {
					continue;
				}

				$id = $collection['id'];
				$this->assertArrayHasKey('filter', $collection, "Ticket collection '{$id}' must narrow by ticketType or it lists all three kinds");
				$this->assertArrayHasKey('ticketType', $collection['filter'], "Ticket collection '{$id}' must narrow by ticketType");
				$this->assertContains($collection['filter']['ticketType'], $kinds, "Ticket collection '{$id}' must narrow to a real ticketType");
			}

			foreach ($manifest['actions'] as $action) {
				if (($action['schema'] ?? '') !== 'ticket') {
					continue;
				}

				$id = $action['id'];
				$this->assertArrayHasKey('defaults', $action, "Ticket action '{$id}' must stamp ticketType server-side");
				$this->assertArrayHasKey('ticketType', $action['defaults'], "Ticket action '{$id}' must stamp ticketType server-side");
				$this->assertContains($action['defaults']['ticketType'], $kinds, "Ticket action '{$id}' must stamp a real ticketType");
				$this->assertNotContains('ticketType', $action['fields'], "Ticket action '{$id}' must not let the client choose the kind");
			}
		}
	}//end testTicketSurfacesCarryKindDiscriminator()

	/**
	 * Scenario: a resident's own request or complaint shows in their list.
	 *
	 * portaliq stamps a create action's `scopeField` with its `scopeClaim`
	 * resolved for the subject, and without a declaration it stamps the
	 * subjectRef into `subjectRef`. The ticket schema has no `subjectRef`, so an
	 * undeclared create wrote a ticket with no `client`, and the resident's own
	 * list (scoped on `client` via `clientId`) never showed it. Every create
	 * action must therefore stamp the same scope its list reads: the scope of
	 * each collection over the same schema whose narrowing filter the action's
	 * server-side defaults satisfy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testCreateActionsStampTheScopeTheirListReads(): void {
		$schemaProperties = $this->loadRegisterSchemaProperties();

		foreach ([self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT, self::CITIZEN_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);

			foreach ($manifest['actions'] as $action) {
				if (($action['type'] ?? '') !== 'create') {
					continue;
				}

				$id = $action['id'];
				$this->assertArrayHasKey('scopeField', $action, "Create action '{$id}' must declare the field its owner is stamped into");
				$this->assertContains($action['scopeField'],
					$schemaProperties[$action['schema']],
					"scopeField '{$action['scopeField']}' of '{$id}' must exist on schema '{$action['schema']}'"
				);

				$lists = array_filter(
					$manifest['collections'],
					static fn (array $collection): bool => $collection['schema'] === $action['schema']
						&& array_intersect_assoc(($collection['filter'] ?? []), ($action['defaults'] ?? [])) === ($collection['filter'] ?? [])
				);
				// At least one of them reads the same scope the action stamps. A
				// list over the same kind with ANOTHER scope may exist beside it
				// (the organisation's list beside the resident's own); it simply
				// never matches a ticket the other action wrote.
				$readers = array_filter(
					$lists,
					static fn (array $list): bool => $list['scopeField'] === $action['scopeField']
						&& ($list['scopeClaim'] ?? null) === ($action['scopeClaim'] ?? null)
				);
				$this->assertNotEmpty($readers, "Create action '{$id}' must have a list scoped on what it stamps ({$action['scopeField']})");
			}
		}
	}//end testCreateActionsStampTheScopeTheirListReads()

	/**
	 * Scenario: a resident without an organisation files a request and a
	 * complaint and reads them back.
	 *
	 * A DigiD resident signs in as `client` without a `clientId` claim, or as
	 * `citizen`. The organisation's forms stamp `client` from that claim and
	 * refuse the write without it, so both audiences also get the resident's
	 * own forms and lists, scoped on `portalSubject` like `myQuestions` (the
	 * subjectRef portaliq stamps, no claim needed). The own request carries
	 * `channel: web`, so it never shows among the questions (`channel:
	 * portal`) and a question never shows among the requests.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
	 */
	public function testAResidentWithoutAnOrganisationFilesAndReadsTheirOwn(): void {
		foreach ([self::CLIENT_SUBJECT, self::CITIZEN_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);
			$audience = $subject['audience'];
			$actions = $this->indexById($manifest['actions']);
			$collections = $this->indexById($manifest['collections']);

			$expected = [
				'createOwnRequest' => [['ticketType' => 'request', 'channel' => 'web'], ['title', 'description', 'category'], 'ownRequests'],
				'createOwnComplaint' => [['ticketType' => 'complaint', 'channel' => 'web'], ['title', 'description', 'complaintCategory'], 'ownComplaints'],
			];
			foreach ($expected as $id => [$defaults, $fields, $listId]) {
				$this->assertArrayHasKey($id, $actions, "{$audience}: '{$id}' must be offered");
				$action = $actions[$id];
				$this->assertSame('create', $action['type']);
				$this->assertSame('ticket', $action['schema']);
				$this->assertSame('portalSubject', $action['scopeField'], "{$audience}: '{$id}' stamps the resident's own reference");
				$this->assertArrayNotHasKey('scopeClaim', $action, "{$audience}: '{$id}' must not need a claim the resident lacks");
				$this->assertSame($defaults, $action['defaults']);
				$this->assertSame($fields, $action['fields']);

				$this->assertArrayHasKey($listId, $collections, "{$audience}: '{$listId}' must list what '{$id}' files");
				$list = $collections[$listId];
				$this->assertSame('portalSubject', $list['scopeField']);
				$this->assertArrayNotHasKey('scopeClaim', $list);
				$this->assertNotContains('portalSubject', $list['fields'], 'the scope value itself is not shown');
			}

			$this->assertSame(['ticketType' => 'request', 'channel' => 'web'], $collections['ownRequests']['filter']);
			$this->assertNotSame($collections['ownRequests']['filter'], $collections['myQuestions']['filter'], 'own requests and questions must not list together');

			$pages = $this->indexById($manifest['pages']);
			$this->assertContains(['type' => 'action', 'action' => 'createOwnRequest'], $pages['requests']['blocks']);
			$this->assertContains(['type' => 'collection', 'collection' => 'ownRequests'], $pages['requests']['blocks']);
			$this->assertContains(['type' => 'action', 'action' => 'createOwnComplaint'], $pages['complaints']['blocks']);
			$this->assertContains(['type' => 'collection', 'collection' => 'ownComplaints'], $pages['complaints']['blocks']);
		}

		// The organisation's path from the client audience stays whole, on its own pages.
		$client = $this->withOpenCatalogi()->getContribution(self::CLIENT_SUBJECT);
		$pages = $this->indexById($client['pages']);
		$this->assertContains(['type' => 'action', 'action' => 'createRequest'], $pages['organisationRequests']['blocks']);
		$this->assertContains(['type' => 'collection', 'collection' => 'clientRequests'], $pages['organisationRequests']['blocks']);
		$this->assertContains(['type' => 'detail', 'collection' => 'clientRequests', 'timeline' => false], $pages['organisationRequests']['blocks'], 'a ticket opens from the table');
		$this->assertContains(['type' => 'timeline', 'collection' => 'clientRequests'], $pages['organisationRequests']['blocks'], 'the opened ticket shows its lifecycle as its own block (board conduction/PtTicket)');
		$this->assertContains(
			needle: ['type' => 'serviceLevels', 'collection' => 'clientOrganisation', 'eachRecord' => true],
			haystack: $pages['organisationRequests']['blocks'],
			message: 'the tickets page shows the month against the service levels (board conduction/PtTickets)'
		);
		$collections = $this->indexById(entries: $client['collections']);
		$this->assertSame(
			expected: ['label' => 'De maand tegen de afspraken', 'provider' => 'clientServiceLevels'],
			actual: ($collections['clientOrganisation']['serviceLevels'] ?? null),
			message: 'the block reads a collection that declares its service-levels provider'
		);
		$this->assertSame(
			expected: ['collection' => 'clientRequests', 'titleFields' => ['title'], 'heading' => 'record'],
			actual: $pages['organisationRequests']['record'],
			message: 'a ticket opens as its own page (board conduction/PtTicket)'
		);
		$this->assertSame(
			expected: ['collection' => 'clientContracts', 'titleFields' => ['title'], 'heading' => 'record'],
			actual: $pages['contracts']['record'],
			message: 'a contract opens as its own page under the portal head (board commonground/PtContractSign)'
		);
		$this->assertContains(['type' => 'detail', 'collection' => 'clientContracts', 'timeline' => false], $pages['contracts']['blocks'], 'the opened contract shows its terms as the detail block');
		$this->assertContains(['type' => 'action', 'action' => 'createComplaint'], $pages['organisationComplaints']['blocks']);
		$this->assertContains(['type' => 'collection', 'collection' => 'clientComplaints'], $pages['organisationComplaints']['blocks']);
	}//end testAResidentWithoutAnOrganisationFilesAndReadsTheirOwn()

	/**
	 * Scenario: A resident reads their questions and the answers (citizen and client).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-questions-and-the-answers-req-qcd-003
	 */
	public function testResidentsReadTheirOwnQuestions(): void {
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);
			$questions = $this->indexById($manifest['collections'])['myQuestions'];

			$this->assertSame('ticket', $questions['schema']);
			$this->assertSame('portalSubject', $questions['scopeField']);
			$this->assertArrayNotHasKey('scopeClaim', $questions, 'default subject scoping, so the change rule can find the resident on the record');
			$this->assertArrayNotHasKey('via', $questions);
			$this->assertSame(['ticketType' => 'request', 'channel' => 'portal'], $questions['filter']);
			$this->assertSame(
				['title', 'description', 'status', 'occurredAt', 'customerMessage', 'portalReplies', 'subjectReference'],
				$questions['fields']
			);
			foreach (['notes', 'assignee', 'pipeline', 'stage', 'priority', 'portalSubject', 'client', 'contact'] as $internal) {
				$this->assertNotContains($internal, $questions['fields'], "'{$internal}' stays behind");
			}

			$pages = $this->indexById($manifest['pages']);
			$this->assertArrayHasKey('questions', $pages);
			$this->assertContains(['type' => 'collection', 'collection' => 'myQuestions'], $pages['questions']['blocks']);
		}
	}//end testResidentsReadTheirOwnQuestions()

	/**
	 * Scenario: the resident opens a question and reads it in full.
	 *
	 * The Vragen page carries a detail block for the selected question, and
	 * the collection names the two provider methods that fill it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/question-detail-on-the-portal/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	public function testTheQuestionsPageShowsTheSelectedQuestion(): void {
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			$this->assertIsArray($manifest);

			$blocks = $this->indexById($manifest['pages'])['questions']['blocks'];
			$this->assertSame(['type' => 'detail', 'collection' => 'myQuestions'], end($blocks), 'the detail follows the list it selects from');

			$questions = $this->indexById($manifest['collections'])['myQuestions'];
			$this->assertSame(['layout' => 'card', 'fields' => ['title', 'status', 'occurredAt']], $questions['detail']);
			$this->assertSame(['label' => 'Vraag en antwoord', 'provider' => 'questionTimeline'], $questions['timeline']);
			$this->assertSame(['label' => 'Waar je vraag over gaat', 'provider' => 'questionDossierItems'], $questions['itemList']);
			foreach (['questionTimeline', 'questionDossierItems'] as $method) {
				$this->assertTrue((new ReflectionClass(PortalContributionProvider::class))->getMethod($method)->isPublic(), "{$method} is callable by the portal");
			}
		}
	}//end testTheQuestionsPageShowsTheSelectedQuestion()

	/**
	 * The two provider methods hand the proven id to the detail service, and
	 * answer empty when the service cannot be built.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/question-detail-on-the-portal/specs/dossier-questions/spec.md#requirement-a-resident-reads-their-question-the-dossier-it-was-about-and-the-answers-req-qdp-001
	 */
	public function testTheDetailMethodsDelegateToTheService(): void {
		$service = $this->createMock(QuestionDetailService::class);
		$service->expects($this->once())->method('timeline')->with('t-9')->willReturn([['id' => 'question', 'occurredAt' => '', 'message' => 'x']]);
		$service->expects($this->once())->method('dossierItems')->with('t-9')->willReturn([['id' => '', 'title' => 'Besluit', 'url' => '', 'note' => '']]);

		// Through the real constructor, as the container builds it.
		$provider = new PortalContributionProvider($service);
		$this->assertSame('question', $provider->questionTimeline('t-9')[0]['id']);
		$this->assertSame('Besluit', $provider->questionDossierItems('t-9')[0]['title']);
		$this->assertSame([], $this->withDetail(service: null)->questionTimeline('t-9'));
		$this->assertSame([], $this->withDetail(service: null)->questionDossierItems('t-9'));
	}//end testTheDetailMethodsDelegateToTheService()

	/**
	 * The provider with the detail service forced.
	 *
	 * @param QuestionDetailService|null $service What the container answers.
	 *
	 * @return PortalContributionProvider
	 */
	private function withDetail(?QuestionDetailService $service): PortalContributionProvider {
		return new class($service) extends PortalContributionProvider {
			/**
			 * Remember the forced service.
			 *
			 * @param QuestionDetailService|null $service The service.
			 */
			public function __construct(private readonly ?QuestionDetailService $service) {
			}//end __construct()

			/**
			 * The forced service.
			 *
			 * @return QuestionDetailService|null
			 */
			protected function questionDetail(): ?QuestionDetailService {
				return $this->service;
			}//end questionDetail()
		};
	}//end withDetail()

	/**
	 * Scenario: A resident asks about their own dossier, offered to citizen and client.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-replies-to-an-answer-req-qcd-004
	 * @spec openspec/changes/question-detail-on-the-portal/specs/dossier-questions/spec.md#requirement-the-reply-is-offered-on-the-question-while-it-waits-for-the-resident-req-qdp-003
	 */
	public function testCitizenAndClientMayAskAndReply(): void {
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertIsArray($manifest);
			$actions = $this->indexById($manifest['actions']);

			$this->assertSame('/index.php/apps/pipelinq/api/portal/questions', $actions['askAboutDossier']['endpoint']);
			$this->assertSame(['question', 'title'], $actions['askAboutDossier']['fields']);
			$this->assertSame(['app' => 'opencatalogi', 'schema' => 'collection'], $actions['askAboutDossier']['attachTo'], 'shown on the dossier page (C7)');
			$this->assertSame('collectionId', $actions['askAboutDossier']['rowField']);
			// The question text is required on the form: the receiver refuses
			// an empty one (question-text-is-required-on-the-portal).
			$this->assertSame(['question'], $actions['askAboutDossier']['requiredFields']);
			$this->assertSame(['message'], $actions['replyToQuestion']['requiredFields']);
			$this->assertSame('/index.php/apps/pipelinq/api/portal/questions/reply', $actions['replyToQuestion']['endpoint']);
			$this->assertSame(['ticket', 'message'], $actions['replyToQuestion']['fields']);
			// On the question's own detail, only while it waits for the resident.
			$this->assertSame(['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => 'myQuestions'], $actions['replyToQuestion']['attachTo']);
			$this->assertSame('ticket', $actions['replyToQuestion']['rowField']);
			$this->assertSame(['field' => 'status', 'in' => ['awaiting_customer']], $actions['replyToQuestion']['rowWhen']);
			$this->assertSame('Reageren op het antwoord', $actions['replyToQuestion']['label']);
			foreach ($actions as $action) {
				$this->assertNotContains('subjectRef', ($action['fields'] ?? []), 'the subject comes from the assertion, never the form');
				$this->assertNotContains('portalSubject', ($action['fields'] ?? []));
			}
		}

		$customerActions = array_column($this->withOpenCatalogi()->getContribution(self::CUSTOMER_SUBJECT)['actions'], 'id');
		$this->assertNotContains('askAboutDossier', $customerActions, 'customer is not a Woo audience');
		$this->assertNotContains('replyToQuestion', $customerActions);
	}//end testCitizenAndClientMayAskAndReply()

	/**
	 * Scenario: a resident asks a question that is not about a dossier.
	 *
	 * The site's contact form binds to `askQuestion`. It files the kind of
	 * ticket `myQuestions` lists, stamped with the resident's own reference,
	 * whether or not opencatalogi is installed, and asks the portal for its
	 * receipt mail naming the subject.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-a-resident-asks-a-question-without-a-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-that-is-not-about-a-dossier
	 */
	public function testAResidentAsksAQuestionWithoutADossier(): void {
		foreach ([true, false] as $installed) {
			foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
				$manifest = $this->withOpenCatalogi(installed: $installed)->getContribution($subject);
				$this->assertIsArray($manifest);
				$ask = $this->indexById($manifest['actions'])['askQuestion'] ?? null;
				$this->assertIsArray($ask, 'the contact form needs the action with or without opencatalogi');

				$this->assertSame('create', $ask['type']);
				$this->assertSame('pipelinq', $ask['register']);
				$this->assertSame('ticket', $ask['schema']);
				$this->assertSame('portalSubject', $ask['scopeField']);
				$this->assertArrayNotHasKey('scopeClaim', $ask);
				$questions = $this->indexById($manifest['collections'])['myQuestions'];
				$this->assertSame($questions['filter'], $ask['defaults'], 'a question asked here is listed under Mijn vragen');
				$this->assertSame(['title', 'description'], $ask['fields']);
				$this->assertSame('contact-confirmation', $ask['confirmationMail']);
				$this->assertSame('title', $ask['topicField'], 'the mail names the subject, never the question');
				$this->assertTrue($ask['fieldConfigs']['description']['required']);
				$this->assertSame('Je vraag', $ask['fieldConfigs']['description']['label']);
			}
		}
	}//end testAResidentAsksAQuestionWithoutADossier()

	/**
	 * Scenario: the contact form asks for the question and the question is dated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-a-contact-question-is-required-and-dated/specs/dossier-questions/spec.md#requirement-a-question-asked-on-the-contact-page-needs-its-text-and-is-dated
	 */
	public function testAContactQuestionNeedsItsTextAndIsDated(): void {
		$manifest = $this->withOpenCatalogi(installed: false)->getContribution(self::CITIZEN_SUBJECT);
		$this->assertIsArray($manifest);
		$ask = $this->indexById($manifest['actions'])['askQuestion'];

		$this->assertSame(['title', 'description'], $ask['requiredFields']);
		$this->assertSame('occurredAt', $ask['createdAtField']);
		$this->assertNotContains('occurredAt', $ask['fields'], 'the moment is stamped by the server, never typed');
		$columns = array_column($this->indexById($manifest['collections'])['myQuestions']['columns'], 'field');
		$this->assertContains('occurredAt', $columns, 'Gesteld reads the stamped field');
	}//end testAContactQuestionNeedsItsTextAndIsDated()

	/**
	 * Scenario: opencatalogi is not installed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	public function testNoAskActionWithoutOpenCatalogi(): void {
		// Forced false: in the Nextcloud container opencatalogi IS installed,
		// so the real class_exists probe answers true there and false on a host.
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi(installed: false)->getContribution($subject);
			$this->assertIsArray($manifest);
			$actions = $this->indexById($manifest['actions']);

			$this->assertArrayNotHasKey('askAboutDossier', $actions);
			$this->assertArrayHasKey('replyToQuestion', $actions, 'questions asked earlier can still be answered');
		}
	}//end testNoAskActionWithoutOpenCatalogi()

	/**
	 * The answer notice is pipelinq's own message, so pipelinq declares its key and no change rule.
	 *
	 * A change rule on `customerMessage` made portaliq write its generic
	 * "<question> is bijgewerkt". pipelinq now writes "Je vraag is
	 * beantwoord" itself (QuestionAnsweredNotice) and only declares the key,
	 * so portaliq sends the e-mail for it and writes nothing of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-questions-in-dutch/specs/dossier-questions/spec.md#requirement-the-answer-notice-says-the-question-was-answered
	 */
	public function testTheAnswerNoticeIsADeclaredKeyNotAChangeRule(): void {
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			$manifest = $this->provider->getContribution($subject);
			$this->assertSame(['pipelinq.question.answered'], $manifest['notifications']);
		}

		// The customer hears news only (REQ-CMP-005): portaliq's opt-in kind.
		$this->assertSame(['pipelinq.news'], $this->provider->getContribution(self::CUSTOMER_SUBJECT)['notifications']);
	}//end testTheAnswerNoticeIsADeclaredKeyNotAChangeRule()

	/**
	 * Every page of every audience names its menu group, and every label a resident reads is Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-questions-in-dutch/specs/dossier-questions/spec.md#requirement-every-portal-page-names-its-menu-group-in-dutch
	 */
	public function testEveryPageHasAGroupAndNoLabelIsEnglish(): void {
		$english = '/\\b(My|Ask|Submit|File|questions?|requests?|complaints?|contracts?|history|account|appointments?)\\b/';
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT, self::CUSTOMER_SUBJECT] as $subject) {
			$manifest = $this->withOpenCatalogi()->getContribution($subject);
			$this->assertNotSame('Pipelinq', $manifest['label']);
			$this->assertNotEmpty($manifest['pages'], $subject['audience']);

			foreach ($manifest['pages'] as $page) {
				$this->assertNotSame('', (string)($page['group'] ?? ''), $page['id']);
				$this->assertDoesNotMatchRegularExpression($english, $page['label'], $page['id']);
			}

			foreach ([...$manifest['collections'], ...$manifest['actions']] as $entry) {
				$this->assertDoesNotMatchRegularExpression($english, (string)($entry['label'] ?? ''), $entry['id']);
			}
		}
	}//end testEveryPageHasAGroupAndNoLabelIsEnglish()

	/**
	 * The resident's question pages: one group, no duplicate heading, the ask action in Dutch.
	 *
	 * A collection named like its page is titled by the page heading alone
	 * (portaliq ContributionPage showsHeading), so the intro text carries no
	 * heading of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-questions-in-dutch/specs/dossier-questions/spec.md#requirement-every-portal-page-names-its-menu-group-in-dutch
	 */
	public function testTheResidentReadsTheQuestionPagesInDutchUnderOneGroup(): void {
		$manifest = $this->provider->getContribution(self::CITIZEN_SUBJECT);
		$pages = $this->indexById($manifest['pages']);
		$collections = $this->indexById($manifest['collections']);

		$this->assertSame(['requests', 'complaints', 'questions'], array_keys($pages));
		foreach ($pages as $page) {
			$this->assertSame('Vragen en contact', $page['group']);
		}

		$this->assertSame('Mijn vragen', $pages['questions']['label']);
		$this->assertSame('Mijn vragen', $collections['myQuestions']['label']);
		$this->assertSame('Mijn verzoeken', $collections['ownRequests']['label']);
		$this->assertSame('Mijn klachten', $collections['ownComplaints']['label']);
		foreach ($pages as $page) {
			foreach ($page['blocks'] as $block) {
				if ($block['type'] === 'richText') {
					$this->assertStringNotContainsString('#', $block['markdown'], $page['id']);
				}
			}
		}

		$ask = $this->indexById($this->withOpenCatalogi()->getContribution(self::CITIZEN_SUBJECT)['actions'])['askAboutDossier'];
		$this->assertSame('Stel een vraag over dit dossier', $ask['label']);
	}//end testTheResidentReadsTheQuestionPagesInDutchUnderOneGroup()

	/**
	 * A resident reads a ticket's status in words, never its code.
	 *
	 * Every status a ticket can have, on every list that shows one (portaliq
	 * `columns[].valueLabels`, which the detail card reads as well).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-questions-in-dutch/specs/dossier-questions/spec.md#requirement-a-status-reads-in-words
	 */
	public function testEveryStatusColumnNamesEveryStatusInDutch(): void {
		$enum = ['new', 'in_progress', 'awaiting_customer', 'resolved', 'completed', 'rejected', 'converted', 'closed'];
		foreach ([self::CITIZEN_SUBJECT, self::CLIENT_SUBJECT] as $subject) {
			foreach ($this->provider->getContribution($subject)['collections'] as $collection) {
				// A quote has its own statuses (PortalQuotes).
				if (($collection['schema'] ?? '') !== 'ticket') {
					continue;
				}

				foreach ((array)($collection['columns'] ?? []) as $column) {
					if (($column['field'] ?? '') !== 'status') {
						continue;
					}

					$this->assertSame($enum, array_keys($column['valueLabels']), $collection['id']);
				}
			}
		}

		$questions = $this->indexById($this->provider->getContribution(self::CITIZEN_SUBJECT)['collections'])['myQuestions'];
		$labels = $questions['columns'][1]['valueLabels'];
		$this->assertSame('Ontvangen', $labels['new']);
		$this->assertSame('In behandeling', $labels['in_progress']);
		$this->assertSame('Wacht op je reactie', $labels['awaiting_customer']);
		$this->assertSame('Omgezet in een Woo-verzoek', $labels['converted']);
	}//end testEveryStatusColumnNamesEveryStatusInDutch()

	/**
	 * The provider with the opencatalogi probe forced, whatever the environment.
	 *
	 * The real probe is `class_exists` on opencatalogi's Application class, which
	 * answers true inside the Nextcloud container and false on a bare host; a test
	 * that relied on it passed in one place and failed in the other.
	 *
	 * @param bool $installed What the probe answers.
	 *
	 * @return PortalContributionProvider
	 */
	private function withOpenCatalogi(bool $installed = true): PortalContributionProvider {
		return new class($installed) extends PortalContributionProvider {
			/**
			 * Remember the forced answer.
			 *
			 * @param bool $installed What the probe answers.
			 */
			public function __construct(private readonly bool $installed) {
			}//end __construct()

			/**
			 * The forced answer.
			 *
			 * @return bool
			 */
			protected function isOpenCatalogiInstalled(): bool {
				return $this->installed;
			}//end isOpenCatalogiInstalled()
		};
	}//end withOpenCatalogi()

	/**
	 * The default probe is the class_exists check, answering per environment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-a-resident-asks-a-question-about-a-dossier-they-own-req-qcd-001
	 */
	public function testTheDefaultProbeFollowsOpenCatalogisClass(): void {
		$probe = (new ReflectionClass(PortalContributionProvider::class))->getMethod('isOpenCatalogiInstalled');

		$this->assertSame(class_exists('OCA\\OpenCatalogi\\AppInfo\\Application'), $probe->invoke($this->provider));
	}//end testTheDefaultProbeFollowsOpenCatalogisClass()

	/**
	 * Collect schema property names from the main register + fragments.
	 *
	 * Fragments union-merge into the main register at import time, so the
	 * property universe here is the union across all shipped files.
	 *
	 * @return array<string, array<int, string>> Map of schema name to property names.
	 */
	private function loadRegisterSchemaProperties(): array {
		$root = dirname(__DIR__, 3);
		$files = array_merge(
			[$root . '/lib/Settings/pipelinq_register.json'],
			glob($root . '/lib/Settings/register.d/*.json') ?: []
		);

		$properties = [];
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			if (is_array($decoded) === false) {
				continue;
			}

			$schemas = $decoded['components']['schemas'] ?? [];
			foreach ($schemas as $name => $schema) {
				$names = array_keys($schema['properties'] ?? []);
				$properties[$name] = array_values(array_unique(array_merge($properties[$name] ?? [], $names)));
			}
		}

		return $properties;
	}//end loadRegisterSchemaProperties()

	/**
	 * Index manifest entries by their id.
	 *
	 * @param array<int, array<string, mixed>> $entries Collections or actions.
	 *
	 * @return array<string, array<string, mixed>> Entries keyed by id.
	 */
	private function indexById(array $entries): array {
		$indexed = [];
		foreach ($entries as $entry) {
			$indexed[$entry['id']] = $entry;
		}

		return $indexed;
	}//end indexById()

	/**
	 * Sorted key list helper for exact-set assertions.
	 *
	 * @param array<string, mixed> $entries Indexed entries.
	 *
	 * @return array<int, string> Sorted keys.
	 */
	private function sortedKeys(array $entries): array {
		$keys = array_keys($entries);
		sort($keys);

		return $keys;
	}//end sortedKeys()
	/**
	 * The organisation may resolve its own open requests; the action writes no ticket field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-marks-its-own-request-as-resolved
	 */
	public function testAnOrganisationMayResolveItsOpenRequests(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$action = array_values(array_filter($manifest['actions'], static fn (array $a): bool => $a['id'] === 'resolveRequest'))[0];
		$this->assertSame('/index.php/apps/pipelinq/api/portal/requests/resolve', $action['endpoint']);
		$this->assertSame('clientRequests', $action['attachTo']['collection']);
		$this->assertSame(['field' => 'status', 'in' => ['in_progress', 'awaiting_customer']], $action['rowWhen']);
		$this->assertSame('clientId', $action['scopeClaim']);
		$this->assertSame(['request'], $action['fields']);
	}//end testAnOrganisationMayResolveItsOpenRequests()

	/**
	 * The organisation may approve its own requests that wait for it; the action writes no ticket field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testAnOrganisationMayApproveARequestThatWaitsForIt(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$action = array_values(array_filter($manifest['actions'], static fn (array $a): bool => $a['id'] === 'approveRequest'))[0];
		$this->assertSame('/index.php/apps/pipelinq/api/portal/requests/approve', $action['endpoint']);
		$this->assertSame('POST', $action['method']);
		$this->assertSame('clientRequests', $action['attachTo']['collection']);
		$this->assertSame('request', $action['rowField']);
		$this->assertSame(['field' => 'status', 'in' => ['awaiting_customer']], $action['rowWhen']);
		$this->assertSame('clientId', $action['scopeClaim']);
		$this->assertSame(['request'], $action['fields']);
		$this->assertSame('Akkoord geven', $action['label']);
	}//end testAnOrganisationMayApproveARequestThatWaitsForIt()

	/**
	 * An organisation reads the priority of its own requests, in its own words;
	 * every other collection and every client action keeps priority back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testOnlyTheOrganisationsRequestsShowTheirPriority(): void {
		$client = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($client);
		$collections = $this->indexById($client['collections']);
		$requests    = $collections['clientRequests'];

		$this->assertContains('priority', $requests['fields']);
		$this->assertContains('priority', $requests['detail']['fields']);
		$column = array_values(array_filter($requests['columns'], static fn (array $c): bool => $c['field'] === 'priority'))[0];
		$this->assertSame(
			['field' => 'priority', 'label' => 'Prioriteit', 'render' => 'badge', 'valueLabels' => ['low' => 'Laag', 'normal' => 'Normaal', 'high' => 'Hoog', 'urgent' => 'Urgent']],
			$column
		);
		foreach (['assignee', 'pipeline', 'stage', 'contact', 'notes'] as $field) {
			$this->assertNotContains($field, $requests['fields'], "'{$field}' stays behind");
		}

		// The handler by first name only (client-request-handler), never the uid.
		$this->assertContains('handlerName', $requests['fields']);
		$this->assertContains('handlerName', $requests['detail']['fields']);
		$this->assertSame(['label' => 'Behandelaar'], $requests['fieldConfigs']['handlerName']);
		$this->assertContains(['field' => 'handlerName', 'label' => 'Behandelaar', 'render' => 'user'], $requests['columns']);

		// The counted sentences above the tickets table (board conduction/PtTickets).
		$this->assertSame(expected: '{count} open.', actual: $requests['lead'][0]['many']);
		$this->assertSame(expected: ['awaiting_customer'], actual: $requests['lead'][1]['where']['values']);
		$this->assertSame(expected: 'Alles binnen de afgesproken tijd.', actual: $requests['lead'][2]['none']);
		$this->assertSame(expected: 'agreement.state', actual: $requests['lead'][2]['where'][1]['field']);

		// The ticket number the organisation quotes (client-request-reference), first in the card.
		$this->assertContains(needle: 'reference', haystack: $requests['fields']);
		$this->assertSame(expected: 'reference', actual: $requests['detail']['fields'][0]);
		$this->assertSame(expected: ['label' => 'Nummer'], actual: $requests['fieldConfigs']['reference']);

		// The agreed term as a summary only (client-request-agreement); the SLA envelope stays back.
		$this->assertContains('agreement', $requests['fields']);
		$this->assertNotContains('slaStatus', $requests['fields']);
		$this->assertContains(['field' => 'agreement', 'label' => 'Afspraak', 'render' => 'meter'], $requests['columns']);
		$this->assertContains('agreement', $requests['detail']['fields']);

		// Board conduction/PtTickets: 'Laatste update' and 'Behandelaar' after 'Afspraak'; of the
		// envelope only the update moment is asked for, never `@self` whole.
		$this->assertContains('@self.updated', $requests['fields']);
		$this->assertNotContains('@self', $requests['fields']);
		$this->assertSame(
			['agreement', '@self.updated', 'handlerName'],
			array_slice(array_column($requests['columns'], 'field'), -3)
		);
		$this->assertContains(['field' => '@self.updated', 'label' => 'Laatste update', 'render' => 'recent'], $requests['columns']);

		$customer = $this->provider->getContribution(self::CUSTOMER_SUBJECT);
		$this->assertIsArray($customer);
		foreach ([$client, $customer] as $manifest) {
			foreach ($manifest['collections'] as $collection) {
				if ($collection['id'] === 'clientRequests') {
					continue;
				}

				$this->assertNotContains('priority', ($collection['fields'] ?? []), "{$collection['id']} keeps priority back");
			}

			foreach (($manifest['actions'] ?? []) as $action) {
				$this->assertNotContains('priority', ($action['fields'] ?? []), "{$action['id']} cannot write priority");
			}
		}
	}//end testOnlyTheOrganisationsRequestsShowTheirPriority()

	/**
	 * Scenario: a client opens one organisation ticket and reads and answers
	 * its conversation (board conduction/PtTicket).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testAnOrganisationTicketCarriesItsConversation(): void {
		$manifest = $this->provider->getContribution(self::CLIENT_SUBJECT);
		$this->assertIsArray($manifest);

		$requests = array_values(array_filter($manifest['collections'], static fn (array $c): bool => $c['id'] === 'clientRequests'))[0];
		$this->assertSame(['label' => 'Gesprek', 'provider' => 'requestMessages'], $requests['messages']);
		$this->assertSame([], $this->provider->requestMessages('req-1'), 'Without the reader there is no conversation');
		$this->assertSame(['label' => 'Tijdlijn', 'provider' => 'requestTimeline'], $requests['timeline']);
		$this->assertSame([], $this->provider->requestTimeline('req-1'), 'Without the reader there is no timeline');
		// The history is read server-side by the provider; the projection still keeps it and the back-office fields out.
		foreach (['statusChanges', 'assignee', 'notes'] as $field) {
			$this->assertNotContains($field, $requests['fields']);
		}

		$reply = array_values(array_filter($manifest['actions'], static fn (array $a): bool => $a['id'] === PortalTicketReply::ID))[0];
		$this->assertSame('create', $reply['type']);
		$this->assertSame('parentTicket', $reply['recordField']);
		$this->assertSame(['parentTicket', 'description', 'attachmentIds'], $reply['fields']);
		$this->assertSame(['parentTicket', 'description'], $reply['requiredFields'], 'The file is optional');
		$this->assertSame('file', $reply['fieldConfigs']['attachmentIds']['type']);
		$this->assertArrayNotHasKey('required', $reply['fieldConfigs']['attachmentIds']);
		$this->assertSame(['client', 'clientId'], [$reply['scopeField'], $reply['scopeClaim']]);
		$this->assertSame('interaction', $reply['defaults']['ticketType']);
		$this->assertSame('portal', $reply['defaults']['channel']);
		$this->assertSame('inbound', $reply['defaults']['direction']);

		$page = array_values(array_filter($manifest['pages'], static fn (array $p): bool => $p['id'] === 'organisationRequests'))[0];
		$last = end($page['blocks']);
		$this->assertSame(
			['type' => 'messages', 'collection' => 'clientRequests', 'askAction' => PortalTicketReply::ID, 'askLabel' => 'Reageren'],
			$last
		);
	}//end testAnOrganisationTicketCarriesItsConversation()

	/**
	 * Every ticket status the client can read in Dutch has its English words.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ticket-timeline-english/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function testEveryTicketStatusHasEnglishWords(): void {
		$english = PortalContributionProvider::STATUS_LABELS_IN['en'];
		$this->assertSame(expected: array_keys(PortalContributionProvider::STATUS_LABELS), actual: array_keys($english));
		$this->assertSame(expected: 'In progress', actual: $english['in_progress']);
		$this->assertSame(expected: 'Waiting for you', actual: $english['awaiting_customer']);
		foreach ($english as $status => $words) {
			$this->assertNotSame(expected: PortalContributionProvider::STATUS_LABELS[$status], actual: $words, message: $status.' reads Dutch in English');
		}
	}//end testEveryTicketStatusHasEnglishWords()
}//end class
