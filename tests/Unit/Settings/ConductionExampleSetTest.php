<?php

/**
 * The conduction example set holds the clients, tickets, contact moments and
 * contracts the Conduction dashboard and client portal boards draw.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/example-data/spec.md#requirement-pipelinq-ships-its-part-of-the-conduction-example-set
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Listener\TicketAgreementListener;
use PHPUnit\Framework\TestCase;

/**
 * Counts and rows of boards conduction/LpToday, PqCustomer and Pt* and
 * commonground/PtStart and PtTickets, read from the set's files.
 *
 * @spec openspec/specs/example-data/spec.md#requirement-pipelinq-ships-its-part-of-the-conduction-example-set
 */
class ConductionExampleSetTest extends TestCase {

	private const STATUS_OPEN = ['new', 'in_progress', 'awaiting_customer'];

	/**
	 * The set's objects: the main file and its parts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objects(): array {
		$dir     = __DIR__.'/../../../lib/Settings/example-sets';
		$parts   = glob($dir.'/conduction.d/*.json');
		if ($parts === false) {
			$parts = [];
		}

		$files   = array_merge([$dir.'/conduction.json'], $parts);
		$objects = [];
		foreach ($files as $file) {
			$part = json_decode((string) file_get_contents($file), true);
			$this->assertIsArray(actual: $part, message: $file);
			$this->assertSame(expected: 'conduction', actual: $part['set'], message: $file);
			$objects = array_merge($objects, $part['objects']);
		}

		return $objects;
	}//end objects()

	/**
	 * The data of every object of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema): array {
		$rows = [];
		foreach ($this->objects() as $object) {
			if ($object['schema'] === $schema) {
				$rows[] = $object['data'];
			}
		}

		return $rows;
	}//end rows()

	/**
	 * The tickets of one client and one ticket type.
	 *
	 * @param string $client The client's key in the set, such as zuiddrecht.
	 * @param string $type   The ticket type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function ticketsOf(string $client, string $type): array {
		return array_values(array_filter(
			$this->rows(schema: 'ticket'),
			static fn (array $ticket): bool => $ticket['client'] === '{{object:cd-client-'.$client.'.id}}' && $ticket['ticketType'] === $type
		));
	}//end ticketsOf()

	/**
	 * The open tickets among some tickets.
	 *
	 * @param array<int, array<string, mixed>> $tickets The tickets.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function open(array $tickets): array {
		return array_values(array_filter($tickets, static fn (array $ticket): bool => in_array($ticket['status'], self::STATUS_OPEN, true)));
	}//end open()

	/**
	 * Every key is unique and every object reference points at an object declared before it.
	 *
	 * @return void
	 */
	public function testEveryReferencePointsBack(): void {
		$seen = [];
		foreach ($this->objects() as $object) {
			preg_match_all('/\{\{object:([^.}]+)\./', (string) json_encode($object['data']), $found);
			foreach ($found[1] as $key) {
				$this->assertArrayHasKey(key: $key, array: $seen, message: $object['key'].' refers to '.$key);
			}

			$this->assertArrayNotHasKey(key: $object['key'], array: $seen, message: 'key used twice');
			$seen[$object['key']] = true;
		}
	}//end testEveryReferencePointsBack()

	/**
	 * LpToday's Mijn klanten and segments, and the clients of both portals in one list.
	 *
	 * @return void
	 */
	public function testTheClientsCarryTheBoardsSegments(): void {
		$segments = array_column($this->rows(schema: 'client'), 'segment', 'name');

		$this->assertCount(expectedCount: 9, haystack: $segments);
		$this->assertSame(expected: 'Common Ground+ · SLA Plus', actual: $segments['{{cast:zuiddrecht.name}}']);
		$this->assertSame(expected: 'Common Ground+ · SLA Basis', actual: $segments['{{cast:delft.name}}']);
		$this->assertSame(expected: 'ConNext · support', actual: $segments['{{cast:hoekschewaard.name}}']);
		$this->assertSame(expected: 'ConNext · Support light', actual: $segments['{{cast:veldhuis.name}}']);
		$this->assertSame(expected: 'commonground.nu · pakket Gemeente', actual: $segments['{{cast:noorderwaard.name}}']);

		$owners = array_column($this->rows(schema: 'client'), 'accountOwner', 'name');
		$noor   = array_keys(array_filter($owners, static fn (string $uid): bool => $uid === '{{cast:noor.uid}}'));
		$this->assertSame(
			expected: ['{{cast:zuiddrecht.name}}', '{{cast:delft.name}}', '{{cast:hoekschewaard.name}}'],
			actual: $noor
		);
	}//end testTheClientsCarryTheBoardsSegments()

	/**
	 * Every portal client names its portal team; Noorderwaard reads Joris Bakker (board commonground/PtStart, Je aanspreekpunt).
	 *
	 * @return void
	 */
	public function testEveryPortalClientNamesItsPortalTeam(): void {
		foreach ($this->rows(schema: 'client') as $client) {
			if (($client['portal'] ?? '') === '') {
				continue;
			}

			$this->assertNotEmpty(actual: ($client['portalTeam'] ?? []), message: $client['name'].' has no portal team');
		}

		$teams = array_column($this->rows(schema: 'client'), 'portalTeam', 'name');
		$this->assertSame(
			expected: [['name' => 'Joris Bakker', 'role' => 'Je aanspreekpunt']],
			actual: $teams['{{cast:noorderwaard.name}}']
		);
	}//end testEveryPortalClientNamesItsPortalTeam()

	/**
	 * Noorderwaard's contract records the signed processing agreement (board commonground/PtStart, Verwerkersovereenkomst).
	 *
	 * @return void
	 */
	public function testNoorderwaardsContractRecordsTheProcessingAgreement(): void {
		$contracts = array_column($this->rows(schema: 'salesContract'), 'processingAgreementSignedOn', 'contractNumber');
		$this->assertSame(expected: '{{date:-293}}', actual: ($contracts['CON-2026-063'] ?? null));
	}//end testNoorderwaardsContractRecordsTheProcessingAgreement()

	/**
	 * Noorderwaard's contract carries its purchase-order number (board commonground/PtInvoices, Inkoopnummer).
	 *
	 * @return void
	 */
	public function testNoorderwaardsContractCarriesItsPurchaseOrderNumber(): void {
		$contracts = array_column($this->rows(schema: 'salesContract'), 'purchaseOrderNumber', 'contractNumber');
		$this->assertSame(expected: 'NW-2026-0133', actual: ($contracts['CON-2026-063'] ?? null));
	}//end testNoorderwaardsContractCarriesItsPurchaseOrderNumber()

	/**
	 * Noorderwaard's contract carries the five papers of board commonground/PtInvoices 'Documenten', each a real pdf in
	 * the set's folder, released (shared) so the portal lists it, and titled by its file name as ContractDocuments reads it.
	 * No other contract gains papers.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
	 *
	 * @return void
	 */
	public function testNoorderwaardsContractCarriesTheBoardsPapers(): void {
		$dir       = __DIR__.'/../../../lib/Settings/example-sets';
		$contracts = array_values(array_filter($this->objects(), static fn (array $o): bool => ($o['schema'] ?? '') === 'salesContract'));
		$byKey     = array_column($contracts, null, 'key');
		$files     = ($byKey['cd-contract-noorderwaard']['files'] ?? []);

		$titles = array_map(static fn (array $f): string => pathinfo($f['path'], PATHINFO_FILENAME), $files);
		$this->assertSame(
			expected: [
				'Overeenkomst commonground.nu',
				'Verwerkersovereenkomst (VNG-model)',
				'Dienstenniveau en reactietijden',
				'BIO-verantwoording en certificaten',
				'Exportafspraak',
			],
			actual: $titles
		);

		foreach ($files as $file) {
			$this->assertTrue(condition: (($file['share'] ?? false) === true), message: $file['path'].' is released');
			$this->assertStringEndsWith(suffix: '.pdf', string: $file['path']);
			$path = $dir.'/'.$file['path'];
			$this->assertFileIsReadable(file: $path);
			$this->assertStringStartsWith(prefix: '%PDF-', string: (string) file_get_contents($path, false, null, 0, 5), message: $file['path']);
		}

		foreach ($contracts as $contract) {
			if ($contract['key'] !== 'cd-contract-noorderwaard') {
				$this->assertArrayNotHasKey(key: 'files', array: $contract, message: $contract['key']);
			}
		}
	}//end testNoorderwaardsContractCarriesTheBoardsPapers()

	/**
	 * PtTickets and PqCustomer: 44 tickets, three open, one waiting on the client, 41 resolved, 42 contact moments, six contacts.
	 *
	 * @return void
	 */
	public function testZuiddrechtHasTheBoardsCounts(): void {
		$tickets = $this->ticketsOf(client: 'zuiddrecht', type: 'request');
		$open    = self::open(tickets: $tickets);
		$waiting = array_filter($tickets, static fn (array $t): bool => $t['status'] === 'awaiting_customer');
		$solved  = array_filter($tickets, static fn (array $t): bool => $t['status'] === 'resolved');

		$this->assertCount(expectedCount: 44, haystack: $tickets);
		$this->assertSame(expected: ['T-2026-0871', 'T-2026-0866', 'T-2026-0859'], actual: array_column($open, 'reference'));
		$this->assertCount(expectedCount: 1, haystack: $waiting);
		$this->assertCount(expectedCount: 41, haystack: $solved);
		$this->assertCount(expectedCount: 42, haystack: $this->ticketsOf(client: 'zuiddrecht', type: 'interaction'));

		$contacts = array_filter($this->rows(schema: 'contact'), static fn (array $c): bool => $c['client'] === '{{object:cd-client-zuiddrecht.id}}');
		$this->assertCount(expectedCount: 6, haystack: $contacts);
		$main = array_values(array_filter($contacts, static fn (array $c): bool => $c['mainContact'] === true));
		$this->assertSame(expected: '{{cast:fatima.displayName}}', actual: $main[0]['name']);
	}//end testZuiddrechtHasTheBoardsCounts()

	/**
	 * PtTicket: T-2026-0871 waits on Fatima, Jules handles it, with his two answers.
	 *
	 * @return void
	 */
	public function testTheWooTicketWaitsOnTheClient(): void {
		$byRef  = array_column($this->ticketsOf(client: 'zuiddrecht', type: 'request'), null, 'reference');
		$ticket = $byRef['T-2026-0871'];

		$this->assertSame(expected: 'Woo-publicatie blijft hangen op indexeren', actual: $ticket['title']);
		$this->assertSame(expected: 'awaiting_customer', actual: $ticket['status']);
		$this->assertSame(expected: 'high', actual: $ticket['priority']);
		$this->assertSame(expected: 'opencatalogi', actual: $ticket['category']);
		$this->assertSame(expected: '{{cast:jules.uid}}', actual: $ticket['assignee']);
		$this->assertSame(expected: '{{object:cd-contact-fatima.id}}', actual: $ticket['contact']);
		$this->assertCount(expectedCount: 2, haystack: $ticket['portalAnswers']);
		$this->assertSame(expected: end($ticket['portalAnswers'])['message'], actual: $ticket['customerMessage']);
	}//end testTheWooTicketWaitsOnTheClient()

	/**
	 * PtHomeMkb and commonground/PtTickets: two open at Veldhuis, four open at Noorderwaard of which one waits on Sanne.
	 *
	 * @return void
	 */
	public function testTheOtherPortalsHaveTheirOpenTickets(): void {
		$veldhuis = self::open(tickets: $this->ticketsOf(client: 'veldhuis', type: 'request'));
		$this->assertSame(expected: ['T-2026-0880', 'T-2026-0884'], actual: array_column($veldhuis, 'reference'));
		$this->assertSame(expected: [], actual: array_values(array_filter($veldhuis, static fn (array $t): bool => $t['status'] === 'awaiting_customer')));

		$noorderwaard = self::open(tickets: $this->ticketsOf(client: 'noorderwaard', type: 'request'));
		$this->assertCount(expectedCount: 4, haystack: $noorderwaard);
		$waiting = array_values(array_filter($noorderwaard, static fn (array $t): bool => $t['status'] === 'awaiting_customer'));
		$this->assertSame(expected: 'T-2026-0418', actual: $waiting[0]['reference']);
		$this->assertSame(expected: '{{cast:joris.uid}}', actual: $waiting[0]['assignee']);
	}//end testTheOtherPortalsHaveTheirOpenTickets()

	/**
	 * Every ticket category a ticket uses is declared and open to clients.
	 *
	 * @return void
	 */
	public function testEveryTicketCategoryIsDeclared(): void {
		$declared = array_column($this->rows(schema: 'ticketCategory'), 'exposeToCustomer', 'key');
		foreach ($this->rows(schema: 'ticket') as $ticket) {
			if ($ticket['ticketType'] !== 'request') {
				continue;
			}

			$this->assertTrue(condition: $declared[$ticket['category']] ?? false, message: $ticket['reference']);
		}
	}//end testEveryTicketCategoryIsDeclared()

	/**
	 * The contracts and service levels: CON-2024-031 under SLA Plus, eight hours of Support light, pakket Gemeente for 1.340 euro.
	 * The package is titled "Gemeente", as boards commonground/PtStart and PtInvoices draw it under "Pakket".
	 *
	 * @return void
	 */
	public function testTheContractsAndServiceLevels(): void {
		$contracts = array_column($this->rows(schema: 'salesContract'), null, 'contractNumber');
		$this->assertSame(expected: 4840, actual: $contracts['CON-2024-031']['valuePerInterval']);
		$this->assertSame(expected: 8, actual: $contracts['CON-2026-112']['lineItems'][0]['quantity']);
		$this->assertSame(expected: 390, actual: $contracts['CON-2026-112']['valuePerInterval']);

		$lines = $contracts['CON-2026-063']['lineItems'];
		$total = array_sum(array_map(static fn (array $line): float => $line['quantity'] * $line['unitValue'], $lines));
		$this->assertSame(expected: 1340.0, actual: (float) $total);
		$this->assertSame(expected: 1340, actual: $contracts['CON-2026-063']['valuePerInterval']);
		$this->assertSame(expected: 'Gemeente', actual: $contracts['CON-2026-063']['title']);

		$policies = array_column($this->rows(schema: 'slaPolicy'), null, 'name');
		$this->assertSame(expected: ['{{object:cd-contract-zuiddrecht.id}}'], actual: $policies['SLA Plus']['customerScope']['contractIds']);
		$this->assertSame(expected: ['{{object:cd-contract-veldhuis.id}}'], actual: $policies['Support light']['customerScope']['contractIds']);
		foreach ($policies as $policy) {
			$this->assertSame(expected: ['awaiting_customer'], actual: $policy['pauseConditions']);
		}
	}//end testTheContractsAndServiceLevels()

	/**
	 * PqCustomer's Traject card: the Decidiq extension in stage Offerte, with Noor's task.
	 *
	 * @return void
	 */
	public function testTheDecidiqExtensionSitsAtOfferte(): void {
		$lead     = $this->rows(schema: 'lead')[0];
		$pipeline = $this->rows(schema: 'pipeline')[0];
		$stages   = array_column($pipeline['stages'], 'order', 'name');

		$this->assertSame(expected: 'Uitbreiding met Decidiq', actual: $lead['title']);
		$this->assertSame(expected: $stages[$lead['stage']], actual: $lead['stageOrder']);
		$this->assertSame(expected: 'Offerte Decidiq versturen', actual: $this->rows(schema: 'crmTask')[0]['subject']);
	}//end testTheDecidiqExtensionSitsAtOfferte()

	/**
	 * LpToday's Mijn leads: Noor's four open leads with their values, totals and next steps.
	 *
	 * @return void
	 */
	public function testNoorsOpenLeadsMatchLpToday(): void {
		$pipeline = $this->rows(schema: 'pipeline')[0];
		$stages   = array_column($pipeline['stages'], null, 'name');
		$leads    = array_values(array_filter(
			$this->rows(schema: 'lead'),
			static fn (array $lead): bool => $lead['assignee'] === '{{cast:noor.uid}}' && $lead['status'] === 'open'
		));

		$this->assertSame(
			expected: [
				['Uitbreiding met Decidiq', '{{object:cd-client-zuiddrecht.id}}', 'Offerte', 24000],
				['Learniq voor 640 medewerkers', '{{object:cd-client-delft.id}}', 'Intake', 18500],
				['Filinq naast OpenCatalogi', '{{object:cd-client-hoekschewaard.id}}', 'Aanvraag ontvangen', 9800],
				['Dossiq naar 120 gebruikers', '{{object:cd-client-veldhuis.id}}', 'Akkoord en inrichting', 6400],
			],
			actual: array_map(static fn (array $lead): array => [$lead['title'], $lead['client'], $lead['stage'], $lead['value']], $leads)
		);

		$open     = 0;
		$weighted = 0;
		foreach ($leads as $lead) {
			$this->assertSame(expected: '{{object:cd-pipeline-uitbreidingen.id}}', actual: $lead['pipeline']);
			$this->assertSame(expected: $stages[$lead['stage']]['order'], actual: $lead['stageOrder']);
			$this->assertSame(expected: $stages[$lead['stage']]['probability'], actual: $lead['probability']);
			$open     += $lead['value'];
			$weighted += $lead['value'] * $lead['probability'] / 100;
		}

		$this->assertSame(expected: 58700, actual: $open);
		$this->assertEquals(expected: 24290, actual: $weighted);

		$nextSteps = array_column(
			array_filter(
				$this->rows(schema: 'crmTask'),
				static fn (array $task): bool => $task['status'] === 'open' && $task['assigneeUserId'] === '{{cast:noor.uid}}'
			),
			'subject',
			'leadId'
		);
		foreach (['decidiq', 'learniq', 'filinq', 'dossiq'] as $key) {
			$this->assertArrayHasKey(key: '{{object:cd-lead-'.$key.'.id}}', array: $nextSteps);
		}
	}//end testNoorsOpenLeadsMatchLpToday()

	/**
	 * Board conduction/LpCommercial: three won leads worth 41.200 euro and one
	 * lost, each closed lead carrying closedAt, a won one also wonAt.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
	 *
	 * @return void
	 */
	public function testClosedLeadsMatchLpCommercial(): void {
		$won  = [];
		$lost = [];
		foreach ($this->rows(schema: 'lead') as $lead) {
			if ($lead['status'] === 'won') {
				$won[] = $lead;
			} elseif ($lead['status'] === 'lost') {
				$lost[] = $lead;
			}
		}

		$this->assertCount(expectedCount: 3, haystack: $won);
		$this->assertCount(expectedCount: 1, haystack: $lost);
		$this->assertSame(expected: 41200, actual: array_sum(array_column($won, 'value')));
		foreach ($won as $lead) {
			$this->assertSame(expected: 'Live', actual: $lead['stage']);
			$this->assertSame(expected: $lead['closedAt'], actual: $lead['wonAt']);
			$this->assertSame(expected: $lead['stageEnteredAt'], actual: $lead['closedAt']);
		}

		$this->assertSame(expected: 'Afgezien', actual: $lost[0]['stage']);
		$this->assertArrayNotHasKey(key: 'wonAt', array: $lost[0]);
		$this->assertSame(expected: $lost[0]['stageEnteredAt'], actual: $lost[0]['closedAt']);
	}//end testClosedLeadsMatchLpCommercial()

	/**
	 * Every open ticket of a client with an SLA carries a running term, and
	 * its `agreement` is what TicketAgreementListener derives from that term,
	 * so the portal's Afspraak meter (board conduction/PtTickets) draws on the
	 * demo whether or not the import runs the listeners.
	 *
	 * @spec openspec/specs/example-data/spec.md#requirement-pipelinq-ships-its-part-of-the-conduction-example-set
	 *
	 * @return void
	 */
	public function testOpenTicketsCarryTheAgreementTheirTermGives(): void {
		$seeded = 0;
		foreach ($this->rows(schema: 'ticket') as $ticket) {
			if (in_array(needle: ($ticket['status'] ?? ''), haystack: self::STATUS_OPEN, strict: true) === false
				|| isset($ticket['slaStatus']) === false
			) {
				continue;
			}

			$seeded++;
			$this->assertSame(
				expected: TicketAgreementListener::summaryOf(slaStatus: $ticket['slaStatus'], deadline: ($ticket['slaDeadline'] ?? null)),
				actual: $ticket['agreement'],
				message: (string) $ticket['reference']
			);
			$this->assertSame(
				expected: ($ticket['status'] === 'awaiting_customer'),
				actual: $ticket['agreement']['paused'],
				message: (string) $ticket['reference']
			);
		}

		$this->assertSame(expected: 10, actual: $seeded);
	}//end testOpenTicketsCarryTheAgreementTheirTermGives()

	/**
	 * Zuiddrecht's open tickets carry their status history, so the ticket's
	 * Tijdlijn (board conduction/PtTicket) reads every step on the demo whether
	 * or not the import runs TicketStatusChangesListener. A history starts with
	 * 'new' when the ticket came in and ends in the ticket's own status, so the
	 * listener adds nothing on the next save.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 *
	 * @return void
	 */
	public function testOpenTicketsCarryTheirStatusHistory(): void {
		$byRef = array_column($this->ticketsOf(client: 'zuiddrecht', type: 'request'), null, 'reference');
		foreach (['T-2026-0871', 'T-2026-0866', 'T-2026-0859'] as $reference) {
			$changes = $byRef[$reference]['statusChanges'];
			$this->assertSame(expected: 'new', actual: $changes[0]['status'], message: $reference);
			$this->assertSame(expected: $byRef[$reference]['occurredAt'], actual: $changes[0]['at'], message: $reference);
			$this->assertSame(expected: $byRef[$reference]['status'], actual: end($changes)['status'], message: $reference);
		}

		$this->assertSame(
			expected: ['new', 'in_progress', 'awaiting_customer'],
			actual: array_column($byRef['T-2026-0871']['statusChanges'], 'status')
		);
		$this->assertSame(expected: '{{datetime:-1 16:12}}', actual: end($byRef['T-2026-0871']['portalAnswers'])['createdAt']);
		$this->assertSame(expected: '{{datetime:-1 16:12}}', actual: end($byRef['T-2026-0871']['statusChanges'])['at']);
		$this->assertSame(
			expected: [['name' => '{{cast:jules.displayName}}', 'at' => '{{datetime:-3 11:34}}']],
			actual: $byRef['T-2026-0871']['assignments']
		);
	}//end testOpenTicketsCarryTheirStatusHistory()
}//end class
