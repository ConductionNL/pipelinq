<?php

/**
 * Behavioural tests for the PortalClientCollections trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\PortalClientCollections;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What a client organisation may read through the portal: scoping, narrowing and the field projection.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\PortalClientCollections::class)]
#[UsesClass(\OCA\Pipelinq\Portal\PortalContractSigning::class)]
class PortalClientCollectionsTest extends TestCase {

	/**
	 * Back-office ticket fields that must never leave the server for a client.
	 */
	private const BACK_OFFICE_TICKET_FIELDS = [
		'assignee',
		'pipeline',
		'stage',
		'contact',
		'notes',
		'slaStatus',
		'followers',
		'statusChanges',
		'channelMetadata',
		'recordingUrl',
		'dispositionNotes',
		'environment',
		'contract',
		'parentTicket',
		'duration',
	];

	/**
	 * Every collection, by its method.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function collections(): array {
		return [
			'requests'       => ['clientRequestsCollection', 'clientRequests'],
			'complaints'     => ['clientComplaintsCollection', 'clientComplaints'],
			'contracts'      => ['clientContractsCollection', 'clientContracts'],
			'organisation'   => ['clientOrganisationCollection', 'clientOrganisation'],
			'contactmoments' => ['clientContactmomentsCollection', 'clientContactmoments'],
		];
	}//end collections()

	/**
	 * Every ticket collection with the ticket type it narrows to.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function ticketCollections(): array {
		return [
			'requests'       => ['clientRequestsCollection', 'request'],
			'complaints'     => ['clientComplaintsCollection', 'complaint'],
			'contactmoments' => ['clientContactmomentsCollection', 'interaction'],
		];
	}//end ticketCollections()

	/**
	 * The ticket collection methods alone, for tests that do not read the type.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function ticketCollectionMethods(): array {
		return array_map(static fn (array $row): array => [$row[0]], self::ticketCollections());
	}//end ticketCollectionMethods()

	/**
	 * One collection, read from a host that supplies the register and the label sets.
	 *
	 * @param string $method The collection method.
	 *
	 * @return array<string, mixed>
	 */
	private function collection(string $method): array {
		$host = new class {
			use PortalClientCollections;

			private const REGISTER        = 'pipelinq';
			private const CATEGORY_LABELS = ['tech' => 'Technisch'];
			private const PRIORITY_LABELS = ['high' => 'Hoog'];
			private const STATUS_LABELS   = ['open' => 'Open'];

			/**
			 * @param string $method The collection method.
			 *
			 * @return array<string, mixed>
			 */
			public function read(string $method): array {
				return $this->$method();
			}
		};

		return $host->read(method: $method);
	}//end collection()

	/**
	 * Every collection is in the app's register, listable, and scoped to the signed-in client's id.
	 *
	 * @param string $method The collection method.
	 * @param string $id     Its id.
	 *
	 * @return void
	 */
	#[DataProvider('collections')]
	public function testEveryCollectionIsScopedToTheClient(string $method, string $id): void {
		$collection = $this->collection(method: $method);

		$this->assertSame(expected: $id, actual: $collection['id']);
		$this->assertSame(expected: 'pipelinq', actual: $collection['register']);
		$this->assertSame(expected: 'clientId', actual: $collection['scopeClaim']);
		$this->assertNotSame(expected: '', actual: $collection['scopeField']);
		$this->assertTrue(condition: $collection['listable']);
		$this->assertNotEmpty(actual: $collection['fields']);
	}//end testEveryCollectionIsScopedToTheClient()

	/**
	 * A ticket collection narrows the ticket supertype to its own type and scopes on the client.
	 *
	 * @param string $method The collection method.
	 * @param string $type   The ticket type it narrows to.
	 *
	 * @return void
	 */
	#[DataProvider('ticketCollections')]
	public function testATicketCollectionNarrowsToItsType(string $method, string $type): void {
		$collection = $this->collection(method: $method);

		$this->assertSame(expected: 'ticket', actual: $collection['schema']);
		$this->assertSame(expected: ['ticketType' => $type], actual: $collection['filter']);
		$this->assertSame(expected: 'client', actual: $collection['scopeField']);
	}//end testATicketCollectionNarrowsToItsType()

	/**
	 * No ticket collection projects a back-office field to the client.
	 *
	 * @param string $method The collection method.
	 *
	 * @return void
	 */
	#[DataProvider('ticketCollectionMethods')]
	public function testNoTicketCollectionShowsBackOfficeFields(string $method): void {
		$fields = $this->collection(method: $method)['fields'];

		$this->assertSame(expected: [], actual: array_values(array_intersect(self::BACK_OFFICE_TICKET_FIELDS, $fields)));
	}//end testNoTicketCollectionShowsBackOfficeFields()

	/**
	 * Complaints and contact moments keep their narrow, pre-unification surface.
	 *
	 * @return void
	 */
	public function testComplaintsAndContactmomentsKeepTheirNarrowSurface(): void {
		$this->assertSame(
			expected: ['title', 'complaintCategory', 'status', 'description', 'occurredAt', 'customerMessage'],
			actual: $this->collection(method: 'clientComplaintsCollection')['fields']
		);
		$this->assertSame(
			expected: ['title', 'channel', 'outcome', 'occurredAt'],
			actual: $this->collection(method: 'clientContactmomentsCollection')['fields']
		);
	}//end testComplaintsAndContactmomentsKeepTheirNarrowSurface()

	/**
	 * Every column, detail field, card field and lead count of the requests reads a projected field.
	 *
	 * @return void
	 */
	public function testTheRequestsUiReadsOnlyProjectedFields(): void {
		$requests  = $this->collection(method: 'clientRequestsCollection');
		$projected = $requests['fields'];

		$used = array_column($requests['columns'], 'field');
		$used = array_merge($used, $requests['detail']['fields'], array_keys($requests['fieldConfigs']), [$requests['defaultSort']['field']]);
		foreach ($requests['lead'] as $sentence) {
			$where = isset($sentence['where']['field']) ? [$sentence['where']] : $sentence['where'];
			foreach ($where as $condition) {
				$field  = $condition['field'];
				$used[] = str_starts_with($field, '@self.') ? $field : explode('.', $field)[0];
			}
		}

		$unprojected = array_values(array_diff(array_unique($used), $projected));
		$this->assertSame(expected: [], actual: $unprojected, message: 'The requests UI reads fields the projection drops.');
	}//end testTheRequestsUiReadsOnlyProjectedFields()

	/**
	 * The lead counts the open tickets, the ones waiting on the client, and the open ones past their term.
	 *
	 * @return void
	 */
	public function testTheLeadCountsOpenWaitingAndBreached(): void {
		$lead = $this->collection(method: 'clientRequestsCollection')['lead'];

		$this->assertSame(expected: ['new', 'open', 'in_progress', 'awaiting_customer'], actual: $lead[0]['where']['values']);
		$this->assertSame(expected: ['awaiting_customer'], actual: $lead[1]['where']['values']);
		$this->assertSame(expected: ['breached'], actual: $lead[2]['where'][1]['values']);
		$this->assertSame(expected: $lead[0]['where']['values'], actual: $lead[2]['where'][0]['values']);
		$this->assertSame(expected: '{count} open.', actual: $lead[0]['many']);
		$this->assertArrayHasKey(key: 'none', array: $lead[2]);
	}//end testTheLeadCountsOpenWaitingAndBreached()

	/**
	 * The requests list sorts newest first, and labels its category, priority and status from the host's label sets.
	 *
	 * @return void
	 */
	public function testTheRequestsListSortsNewestFirstWithTheHostLabels(): void {
		$requests = $this->collection(method: 'clientRequestsCollection');
		$columns  = array_column($requests['columns'], null, 'field');

		$this->assertSame(expected: ['field' => 'occurredAt', 'direction' => 'desc'], actual: $requests['defaultSort']);
		$this->assertSame(expected: ['tech' => 'Technisch'], actual: $columns['category']['valueLabels']);
		$this->assertSame(expected: ['high' => 'Hoog'], actual: $columns['priority']['valueLabels']);
		$this->assertSame(expected: ['open' => 'Open'], actual: $columns['status']['valueLabels']);
		$this->assertSame(expected: ['tech' => 'Technisch'], actual: $requests['fieldConfigs']['category']['valueLabels']);
	}//end testTheRequestsListSortsNewestFirstWithTheHostLabels()

	/**
	 * The organisation is scoped on its own id and shows no back-office client fields.
	 *
	 * @return void
	 */
	public function testTheOrganisationShowsOnlyItsCardAndTeam(): void {
		$organisation = $this->collection(method: 'clientOrganisationCollection');

		$this->assertSame(expected: 'id', actual: $organisation['scopeField']);
		$this->assertSame(expected: 'client', actual: $organisation['schema']);
		$this->assertSame(expected: ['name', 'address', 'email', 'website', 'customerNumber', 'portalTeam'], actual: $organisation['fields']);
	}//end testTheOrganisationShowsOnlyItsCardAndTeam()

	/**
	 * Contracts are scoped on their client reference and carry their documents provider.
	 *
	 * @return void
	 */
	public function testContractsAreScopedOnTheClientReference(): void {
		$contracts = $this->collection(method: 'clientContractsCollection');

		$this->assertSame(expected: 'salesContract', actual: $contracts['schema']);
		$this->assertSame(expected: 'clientRef', actual: $contracts['scopeField']);
		$this->assertSame(expected: 'contractDocuments', actual: $contracts['documents']['provider']);
		$this->assertContains(needle: 'contractNumber', haystack: $contracts['fields']);
		$this->assertNotContains(needle: 'clientRef', haystack: $contracts['fields']);
	}//end testContractsAreScopedOnTheClientReference()
}//end class
