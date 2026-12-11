<?php

/**
 * The zuidwaard example set: the sales of a fictitious installer of heat pumps
 * and solar panels add up.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\Iban;
use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/zuidwaard.json.
 */
class ZuidwaardExampleSetTest extends TestCase {

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard.json'), true);

		$objects = [];
		foreach ($set['objects'] as $object) {
			$objects[$object['key']] = $object;
		}

		return $objects;
	}//end objects()

	/**
	 * The ids of the objects of one schema whose field names the given object.
	 *
	 * @param array<string, array<string, mixed>> $objects The set's objects
	 * @param string                              $schema  The child schema
	 * @param string                              $field   The field that points at the parent
	 * @param string                              $parent  The parent's key
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function children(array $objects, string $schema, string $field, string $parent): array {
		return array_values(
			array_filter(
				$objects,
				static fn (array $o): bool => $o['schema'] === $schema && ($o['data'][$field] ?? '') === '{{object:' . $parent . '.id}}'
			)
		);
	}//end children()

	/**
	 * Every lead sits in the set's own pipeline, at a stage that pipeline declares, with the order and status of that stage.
	 *
	 * @return void
	 */
	public function testEveryLeadSitsAtAStageOfThePipeline(): void {
		$objects = $this->objects();
		$stages  = [];
		foreach ($objects['zw-pipeline']['data']['stages'] as $stage) {
			$stages[$stage['name']] = $stage;
		}

		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'lead') {
				continue;
			}

			$lead = $object['data'];
			self::assertSame(expected: '{{object:zw-pipeline.id}}', actual: $lead['pipeline'], message: $key);
			self::assertArrayHasKey(key: $lead['stage'], array: $stages, message: $key);
			self::assertSame(expected: $stages[$lead['stage']]['order'], actual: $lead['stageOrder'], message: $key);
			$status = 'open';
			if (($stages[$lead['stage']]['isWon'] ?? false) === true) {
				$status = 'won';
			} else if (($stages[$lead['stage']]['isClosed'] ?? false) === true) {
				$status = 'lost';
			}

			self::assertSame(expected: $status, actual: $lead['status'], message: $key);
		}
	}//end testEveryLeadSitsAtAStageOfThePipeline()

	/**
	 * A lead with product lines is worth what its lines add up to.
	 *
	 * @return void
	 */
	public function testALeadIsWorthItsLines(): void {
		$objects = $this->objects();
		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'lead') {
				continue;
			}

			$lines = self::children(objects: $objects, schema: 'leadProduct', field: 'lead', parent: $key);
			if ($lines === []) {
				continue;
			}

			$sum = array_sum(array_map(static fn (array $l): float => $l['data']['quantity'] * $l['data']['unitPrice'], $lines));
			self::assertEqualsWithDelta(expected: $sum, actual: $object['data']['value'], delta: 0.001, message: $key);
		}
	}//end testALeadIsWorthItsLines()

	/**
	 * A quote's subtotal is the sum of its lines after discount, and its total adds the quote's VAT rate.
	 *
	 * Solar panels at a home carry 0% VAT in the Netherlands, so Ahmed Benali's quote OFF-2026-0141
	 * (boards zuidwaard/PqLead and PtQuoteAccept) totals its subtotal; the heat-pump quotes carry 21%.
	 *
	 * @return void
	 */
	public function testAQuoteAddsUp(): void {
		$objects = $this->objects();
		$quotes  = 0;
		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'salesQuote') {
				continue;
			}

			$quotes++;
			$lines = self::children(objects: $objects, schema: 'salesQuoteLine', field: 'quote', parent: $key);
			self::assertNotSame(expected: [], actual: $lines, message: $key);
			$subtotal = 0.0;
			foreach ($lines as $line) {
				$data  = $line['data'];
				$total = round($data['quantity'] * $data['unitPrice'] * (1 - ($data['discount'] / 100)), 2);
				self::assertEqualsWithDelta(expected: $total, actual: $data['total'], delta: 0.001, message: $key);
				$subtotal += $total;
			}

			$quote = $object['data'];
			self::assertEqualsWithDelta(expected: $subtotal, actual: $quote['subtotal'], delta: 0.001, message: $key);
			self::assertEqualsWithDelta(expected: round($subtotal * $quote['vatRate'] / 100, 2), actual: $quote['vatAmount'], delta: 0.001, message: $key);
			self::assertEqualsWithDelta(expected: $quote['subtotal'] + $quote['vatAmount'], actual: $quote['total'], delta: 0.001, message: $key);
		}

		self::assertSame(expected: 10, actual: $quotes);
		self::assertSame(expected: 0, actual: $objects['zw-quote-ahmed']['data']['vatRate']);
		self::assertEqualsWithDelta(expected: 4750.0, actual: $objects['zw-quote-ahmed']['data']['total'], delta: 0.001);
	}//end testAQuoteAddsUp()

	/**
	 * Board zuidwaard/LpSales lists six quotes waiting for an answer: who, the total with VAT, sent and valid until
	 * (in days from the board's today). The sales start page reads them live, so the set carries exactly these as sent.
	 *
	 * @return void
	 */
	public function testTheSalesStartPageListsSixQuotesWaitingForAnAnswer(): void {
		$objects = $this->objects();
		$sent    = [];
		foreach ($objects as $key => $object) {
			if ($object['schema'] === 'salesQuote' && $object['data']['status'] === 'sent') {
				$sent[$key] = [$object['data']['total'], $object['data']['sentAt'], $object['data']['expiresAt']];
			}
		}

		ksort($sent);
		self::assertSame(
			expected: [
				'zw-quote-ahmed'     => [4750.0, '{{date:-6}}', '{{date:24}}'],
				'zw-quote-deboer'    => [14850.0, '{{date:-20}}', '{{date:1}}'],
				'zw-quote-korenveld' => [24600.0, '{{date:-4}}', '{{date:26}}'],
				'zw-quote-parkzicht-warmtepomp' => [212000.0, '{{date:-12}}', '{{date:16}}'],
				'zw-quote-smit'      => [21296.0, '{{date:-6}}', '{{date:24}}'],
				'zw-quote-vandam'    => [7950.0, '{{date:-14}}', '{{date:2}}'],
			],
			actual: $sent
		);

		foreach (array_keys($sent) as $key) {
			$lead = substr((string)$objects[$key]['data']['lead'], strlen('{{object:'), -strlen('.id}}'));
			self::assertSame(expected: 'Offerte verstuurd', actual: $objects[$lead]['data']['stage'], message: $key);
			self::assertSame(expected: $objects[$lead]['data']['client'], actual: $objects[$key]['data']['client'], message: $key);
		}
	}//end testTheSalesStartPageListsSixQuotesWaitingForAnAnswer()

	/**
	 * The boards LpSales, LpOwner, LpPlanner and LpFinance tell one VvE Parkzicht story: the solar roof (60 panels,
	 * EUR 29.800, won in November; the planner's job this week and the 30% instalment of EUR 8.940 follow from it)
	 * and a sent quote for one collective heat pump for 24 apartments (EUR 212.000, sent 20 Nov, valid until
	 * 18 Dec, board's today 2 Dec) with an open task: the board decides on Thursday.
	 *
	 * @return void
	 */
	public function testParkzichtHasAWonSolarRoofAndASentHeatPumpQuote(): void {
		$objects = $this->objects();

		$roof = $objects['zw-lead-parkzicht-dak']['data'];
		self::assertSame(expected: 'won', actual: $roof['status']);
		self::assertEqualsWithDelta(expected: 29800.0, actual: $roof['value'], delta: 0.001);
		self::assertSame(expected: '{{datetime:-16 20:45}}', actual: $roof['stageEnteredAt']);
		$panels = array_values(array_filter(
			self::children(objects: $objects, schema: 'leadProduct', field: 'lead', parent: 'zw-lead-parkzicht-dak'),
			static fn (array $l): bool => $l['data']['product'] === '{{object:zw-product-paneel.id}}'
		));
		self::assertSame(expected: 60, actual: $panels[0]['data']['quantity']);

		$roofQuote = $objects['zw-quote-parkzicht']['data'];
		self::assertSame(expected: 'accepted', actual: $roofQuote['status']);
		self::assertSame(expected: 0, actual: $roofQuote['vatRate']);
		self::assertEqualsWithDelta(expected: 8940.0, actual: round($roofQuote['total'] * 0.3, 2), delta: 0.001);

		$quote = $objects['zw-quote-parkzicht-warmtepomp']['data'];
		self::assertSame(expected: '{{object:zw-lead-parkzicht-warmtepomp.id}}', actual: $quote['lead']);
		self::assertSame(expected: 'sent', actual: $quote['status']);
		self::assertEqualsWithDelta(expected: 212000.0, actual: $quote['total'], delta: 0.001);
		self::assertSame(expected: ['{{date:-12}}', '{{date:16}}'], actual: [$quote['sentAt'], $quote['expiresAt']]);

		$tasks = self::children(objects: $objects, schema: 'crmTask', field: 'leadId', parent: 'zw-lead-parkzicht-warmtepomp');
		self::assertCount(expectedCount: 1, haystack: $tasks);
		self::assertSame(expected: 'open', actual: $tasks[0]['data']['status']);
		self::assertSame(expected: 'Bestuur beslist donderdag', actual: $tasks[0]['data']['subject']);
	}//end testParkzichtHasAWonSolarRoofAndASentHeatPumpQuote()

	/**
	 * Board zuidwaard/PqLead: Ahmed Benali opened his quote in Mijn Zuidwaard the day after it was sent and has not accepted it yet.
	 *
	 * @return void
	 */
	public function testTheSolarQuoteIsOpenedButNotAccepted(): void {
		$quote = $this->objects()['zw-quote-ahmed']['data'];
		self::assertSame(expected: 'sent', actual: $quote['status']);
		self::assertSame(expected: '{{date:-6}}', actual: $quote['sentAt']);
		self::assertSame(expected: '{{datetime:-5 19:42}}', actual: $quote['openedAt']);
		self::assertArrayNotHasKey(key: 'acceptedAt', array: $quote);
	}//end testTheSolarQuoteIsOpenedButNotAccepted()

	/**
	 * Ahmed Benali's lead lines carry 0% VAT, so a quote drawn from the lead does not fall back to the
	 * products' 21% (QuoteService::lineRate reads the line's rate first).
	 *
	 * @return void
	 */
	public function testTheSolarLeadLinesCarryZeroVat(): void {
		$objects = $this->objects();
		$lines   = self::children(objects: $objects, schema: 'leadProduct', field: 'lead', parent: 'zw-lead-ahmed-zonnepanelen');
		self::assertCount(expectedCount: 3, haystack: $lines);
		foreach ($lines as $line) {
			self::assertSame(expected: 0, actual: $line['data']['vatRate']);
		}
	}//end testTheSolarLeadLinesCarryZeroVat()

	/**
	 * Ahmed Benali's lead carries what board zuidwaard/PqLead draws: what he wants, three tasks
	 * (one done) and five contact moments on the lead, the newest an open question from Mijn Zuidwaard.
	 *
	 * @return void
	 */
	public function testTheSolarLeadCarriesItsContactMomentsAndTasks(): void {
		$objects = $this->objects();
		$lead    = 'zw-lead-ahmed-zonnepanelen';
		self::assertNotSame(expected: '', actual: $objects[$lead]['data']['description'] ?? '');

		$tasks = self::children(objects: $objects, schema: 'crmTask', field: 'leadId', parent: $lead);
		self::assertCount(expectedCount: 3, haystack: $tasks);
		$open = array_filter($tasks, static fn (array $t): bool => $t['data']['status'] === 'open');
		self::assertCount(expectedCount: 2, haystack: $open);

		$moments = self::children(objects: $objects, schema: 'ticket', field: 'lead', parent: $lead);
		self::assertCount(expectedCount: 5, haystack: $moments);
		foreach ($moments as $moment) {
			self::assertSame(expected: 'interaction', actual: $moment['data']['ticketType']);
			self::assertSame(expected: '{{object:zw-client-ahmed.id}}', actual: $moment['data']['client']);
			self::assertMatchesRegularExpression(pattern: '/^\{\{datetime:-?\d+ \d\d:\d\d\}\}$/', string: $moment['data']['occurredAt']);
		}

		$fromPortal = array_values(array_filter($moments, static fn (array $m): bool => $m['data']['channel'] === 'portal'));
		self::assertCount(expectedCount: 1, haystack: $fromPortal);
		self::assertSame(expected: 'new', actual: $fromPortal[0]['data']['status']);
		self::assertSame(expected: 'inbound', actual: $fromPortal[0]['data']['direction']);
	}//end testTheSolarLeadCarriesItsContactMomentsAndTasks()

	/**
	 * Ahmed Benali's lead carries the three files board zuidwaard/PqLead lists, each a real file in the set's folder.
	 *
	 * OpenRegister names an attached file after its path's basename, so the basenames are the names the board shows.
	 *
	 * @return void
	 */
	public function testTheSolarLeadCarriesTheBoardsThreeFiles(): void {
		$files = $this->objects()['zw-lead-ahmed-zonnepanelen']['files'] ?? [];
		$names = array_map(static fn (array $f): string => basename($f['path']), $files);
		self::assertSame(
			expected: ['Offerte OFF-2026-0141.pdf', 'Opbrengstberekening Molenstraat 3.pdf', 'Dak Molenstraat 3.jpg'],
			actual: $names
		);

		$dir = realpath(__DIR__ . '/../../../lib/Settings/example-sets');
		foreach ($files as $file) {
			$path = realpath($dir . '/' . $file['path']);
			self::assertNotFalse(condition: $path, message: $file['path']);
			self::assertStringStartsWith(prefix: $dir . '/zuidwaard/', string: $path);
			self::assertGreaterThan(expected: 1000, actual: filesize($path), message: $file['path']);
		}
	}//end testTheSolarLeadCarriesTheBoardsThreeFiles()

	/**
	 * Board zuidwaard/DocOfferte is the quote as Ahmed receives it: the set's quote file is that document,
	 * two A4 pages with the quote number in its title.
	 *
	 * @return void
	 */
	public function testTheQuoteFileIsTheBoardsTwoPageDocument(): void {
		$pdf = (string) file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard/Offerte OFF-2026-0141.pdf');

		self::assertStringStartsWith(prefix: '%PDF-', string: $pdf);
		self::assertSame(expected: 2, actual: preg_match_all('#/Type\s*/Page[^s]#', $pdf));
		self::assertSame(expected: 2, actual: preg_match_all('#/MediaBox\s*\[\s*0\s+0\s+594\.9\d*\s+841\.9\d*\s*\]#', $pdf));
		self::assertStringContainsString(needle: 'Offerte OFF-2026-0141', haystack: $this->pdfTitle(pdf: $pdf));
	}//end testTheQuoteFileIsTheBoardsTwoPageDocument()

	/**
	 * The document title from a pdf's info dictionary, a literal or a UTF-16 hex string.
	 *
	 * @param string $pdf The pdf's bytes.
	 *
	 * @return string
	 */
	private function pdfTitle(string $pdf): string {
		if (preg_match('#/Title\s*<([0-9A-Fa-f]+)>#', $pdf, $hex) === 1) {
			return (string) mb_convert_encoding((string) hex2bin($hex[1]), 'UTF-8', 'UTF-16');
		}

		if (preg_match('#/Title\s*\(([^)]*)\)#', $pdf, $literal) === 1) {
			return $literal[1];
		}

		return '';
	}//end pdfTitle()

	/**
	 * Board zuidwaard/PtMessages: Wilma reads six conversations in Mijn Zuidwaard,
	 * two of them new, under the chips Over mijn project and Facturen.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
	 */
	public function testWilmaReadsSixPortalMessagesTwoOfThemNew(): void {
		$messages = array_values(array_filter(
			$this->objects(),
			static fn (array $object): bool => $object['schema'] === 'ticket'
				&& ($object['data']['client'] ?? '') === '{{object:zw-client-wilma.id}}'
				&& ($object['data']['channel'] ?? '') === 'portal'
		));

		// Eight messages in six conversations: Wilma's question of 30 November
		// and Kees's answer of 1 December sit under Kees's message of today.
		self::assertCount(expectedCount: 8, haystack: $messages);
		$opened = array_filter($messages, static fn (array $m): bool => isset($m['data']['parentTicket']) === false);
		self::assertCount(expectedCount: 6, haystack: $opened);
		$thread = '{{object:zw-message-wilma-vraag-inbedrijfstelling.id}}';
		$inKees = array_filter($messages, static fn (array $m): bool => ($m['data']['parentTicket'] ?? null) === $thread);
		self::assertSame(
			expected: ['zw-message-wilma-kees-antwoord', 'zw-message-wilma-kees-vandaag'],
			actual: array_values(array_map(static fn (array $m): string => $m['key'], $inKees))
		);
		$unread = array_filter($messages, static fn (array $m): bool => isset($m['data']['portalReadAt']) === false);
		self::assertCount(expectedCount: 2, haystack: $unread);

		$tabs = array_unique(array_filter(array_map(static fn (array $m): string => ($m['data']['portalTab'] ?? ''), $messages)));
		sort($tabs);
		self::assertSame(expected: ['Facturen', 'Over mijn project'], actual: $tabs);

		foreach ($messages as $message) {
			self::assertSame(expected: 'interaction', actual: $message['data']['ticketType']);
			self::assertNotSame(expected: '', actual: $message['data']['portalSender']);
			if (isset($message['data']['portalAboutLink']) === true) {
				self::assertStringStartsWith(prefix: '/mijn/', string: $message['data']['portalAboutLink']);
			}
		}
	}//end testWilmaReadsSixPortalMessagesTwoOfThemNew()

	/**
	 * Board zuidwaard/PqLead: the set's manifest_delta gives the lead page the board's tab strip,
	 * Overzicht, Offerte, Contactmomenten, Taken, Bestanden, Historie, drawn as the header card's last
	 * row (tabsInHeader); the other tabs go under Meer, and Contacten shows only for a lead whose
	 * client is an organisation.
	 *
	 * @return void
	 */
	public function testTheLeadPageCarriesTheBoardsTabs(): void {
		$set   = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$found = array_values(array_filter($set['appConfig'], static fn (array $e): bool => $e['key'] === 'manifest_delta'));
		self::assertCount(expectedCount: 1, haystack: $found);

		$delta = json_decode($found[0]['value'], true);
		self::assertSame(expected: 'LeadDetail', actual: $delta['pages'][0]['id']);
		// The strip is the header card's last row, across the full main width, no Acties beside it.
		self::assertTrue(condition: $delta['pages'][0]['config']['tabsInHeader']);
		$widget = $delta['pages'][0]['config']['widgets'][0];
		self::assertSame(expected: 'lead-panels', actual: $widget['id']);

		$tabs  = $widget['content']['tabs'];
		$strip = array_values(array_filter($tabs, static fn (array $t): bool => ($t['overflow'] ?? false) !== true));
		self::assertSame(
			expected: ['Overview', 'Offerte', 'Contact moments', 'Tasks', 'Files', 'Historie'],
			actual: array_map(static fn (array $t): string => $t['label'], $strip)
		);

		$contacts = array_values(array_filter($tabs, static fn (array $t): bool => ($t['widgetId'] ?? '') === 'lead-contacts-tab'));
		self::assertTrue(condition: $contacts[0]['overflow']);
		self::assertSame(expected: 'organization', actual: $contacts[0]['visibleWhen']['value']);
		self::assertStringContainsString(needle: '@object.client', haystack: $contacts[0]['visibleWhen']['endpoint']);

		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$widgets  = [];
		foreach ($manifest['pages'] as $page) {
			if ($page['id'] === 'LeadDetail') {
				$widgets = array_column($page['config']['widgets'], 'id');
			}
		}

		foreach ($tabs as $tab) {
			foreach ((array) ($tab['widgetIds'] ?? [$tab['widgetId']]) as $id) {
				self::assertContains(needle: $id, haystack: $widgets, message: 'the delta names a widget the lead page has');
			}
		}
	}//end testTheLeadPageCarriesTheBoardsTabs()

	/**
	 * Board zuidwaard/PqLead's Signalen card: Ahmed's lead carries the two free-text lines and the
	 * delta names Mijn Zuidwaard in the card's quote line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-page-shows-signals-before-the-next-contact-req-lead-signals-001
	 */
	public function testTheSolarLeadCarriesTheBoardsSignals(): void {
		$signals = $this->objects()['zw-lead-ahmed-zonnepanelen']['data']['signals'];
		self::assertSame(expected: ['success', 'info'], actual: array_column($signals, 'tone'));
		self::assertStringStartsWith(prefix: 'Panelen en omvormer op voorraad', string: $signals[0]['text']);
		self::assertStringStartsWith(prefix: 'Thuisbatterij 10 kWh', string: $signals[1]['text']);

		$set   = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$found = array_values(array_filter($set['appConfig'], static fn (array $e): bool => $e['key'] === 'manifest_delta'));
		$delta = json_decode($found[0]['value'], true);
		$cards = array_column($delta['pages'][0]['config']['widgets'], 'content', 'id');
		self::assertSame(expected: 'Mijn Zuidwaard', actual: $cards['side-signals']['portalName']);
	}//end testTheSolarLeadCarriesTheBoardsSignals()

	/**
	 * Board zuidwaard/LpSales: Joost has 11 open leads on his name, three of them with an advice visit planned
	 * (Gijs Verhoef today 10:30, Woonstichting De Waard today 15:00, Fam. Yilmaz, Beukenlaan 12) and three new
	 * ones (Willems from the website, Bos by phone, Sportschool FitPlus through VvE Parkzicht). The two visits of
	 * today are open tasks of his, and Lotte's task to plan Gijs's visit is done.
	 *
	 * @return void
	 */
	public function testJoostHasElevenOpenLeadsThreeWithAnAdviceVisit(): void {
		$objects = $this->objects();
		$byStage = [];
		foreach ($objects as $key => $object) {
			if ($object['schema'] === 'lead' && $object['data']['status'] === 'open' && $object['data']['assignee'] === '{{cast:joost.uid}}') {
				$byStage[$object['data']['stage']][] = $key;
			}
		}

		self::assertSame(expected: 11, actual: array_sum(array_map('count', $byStage)));
		sort($byStage['Adviesgesprek']);
		self::assertSame(
			expected: ['zw-lead-dewaard-havenkade', 'zw-lead-gijs-hybride', 'zw-lead-yilmaz-warmtepomp'],
			actual: $byStage['Adviesgesprek']
		);
		sort($byStage['Nieuw']);
		self::assertSame(
			expected: ['zw-lead-bos-zonnepanelen', 'zw-lead-fitplus-zonnedak', 'zw-lead-willems-warmtepomp'],
			actual: $byStage['Nieuw']
		);
		self::assertSame(expected: 'Beukenlaan 12, 2999DG Zuiddrecht', actual: $objects['zw-client-yilmaz']['data']['address']);

		foreach (['zw-taak-gijs-adviesgesprek' => ['{{datetime:0 10:30}}', 'zw-lead-gijs-hybride'], 'zw-taak-dewaard-vervolggesprek' => ['{{datetime:0 15:00}}', 'zw-lead-dewaard-havenkade']] as $key => [$when, $lead]) {
			$task = $objects[$key]['data'];
			self::assertSame(expected: ['open', $when, '{{object:' . $lead . '.id}}', '{{cast:joost.uid}}'], actual: [$task['status'], $task['deadline'], $task['leadId'], $task['assigneeUserId']], message: $key);
		}

		self::assertSame(expected: 'completed', actual: $objects['zw-taak-gijs-afspraak']['data']['status']);
	}//end testJoostHasElevenOpenLeadsThreeWithAnAdviceVisit()

	/**
	 * The set ships board DocOfferte's quote template in filinq, names it as Send quote's default,
	 * and gives the administration the board's sender with an IBAN the organisation step accepts.
	 *
	 * @return void
	 */
	public function testTheQuoteTemplateFollowsDocOfferteAndIsTheDefault(): void {
		$set      = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$template = $this->objects()['sjabloon-pipelinq-quote-zuidwaard'];

		self::assertSame(expected: ['filinq', 'template', true, ['content']], actual: [$template['register'], $template['schema'], $template['optional'], $template['verbatimFields']]);
		self::assertSame(expected: ['quote-zuidwaard', 'pipelinq', 'A4'], actual: [$template['data']['slug'], $template['data']['namespace'], $template['data']['format']]);

		$content = $template['data']['content'];
		foreach (['data:image/svg+xml;base64,', 'Wat je krijgt', 'Betalen in', 'Zo gaat het na je akkoord', 'Garantie en voorwaarden', 'sender.iban', 'pagina {PAGENO} van {nbpg}', 'html_zw-p2'] as $needle) {
			self::assertStringContainsString(needle: $needle, haystack: $content, message: $needle);
		}

		preg_match_all('/\{%-?\s*(\w+)/', $content, $tags);
		$allowed = ['if', 'elseif', 'else', 'endif', 'for', 'endfor', 'set', 'macro', 'endmacro'];
		self::assertSame(expected: [], actual: array_values(array_diff(array_unique($tags[1]), $allowed)));

		$config = array_column($set['appConfig'], 'value', 'key');
		self::assertSame(expected: 'quote-zuidwaard', actual: $config['quote_default_template']);
		self::assertSame(expected: 'Zuidwaard Installatietechniek B.V.', actual: $config['receipt_company_name']);
		self::assertTrue(condition: Iban::isValid(value: $config['receipt_company_iban']));
	}//end testTheQuoteTemplateFollowsDocOfferteAndIsTheDefault()
}//end class
