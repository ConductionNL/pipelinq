<?php

/**
 * The kvk example set's KCC questions use the lists pipelinq offers.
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
 * @spec openspec/specs/example-data/spec.md#requirement-pipelinq-contributes-its-part-of-a-cross-app-story-example-set
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Repair\InitializeSettings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Categories, request channels, contact-moment channels and parent tickets of
 * the kvk set all point at something the set or the app provides.
 *
 * @spec openspec/specs/example-data/spec.md#requirement-pipelinq-contributes-its-part-of-a-cross-app-story-example-set
 */
class KvkExampleSetTest extends TestCase {
	/**
	 * The channels the contact-moment forms offer.
	 */
	private const INTERACTION_CHANNELS = ['telefoon', 'email', 'balie', 'chat'];

	/**
	 * The set's tickets, by object key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function tickets(): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$tickets = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] === 'ticket') {
				$tickets[$object['key']] = $object['data'];
			}
		}

		return $tickets;
	}//end tickets()

	/**
	 * Every category a question names is a category the set declares.
	 *
	 * @return void
	 */
	public function testEveryCategoryIsDeclared(): void {
		$set      = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);
		$declared = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] === 'ticketCategory') {
				$declared[] = $object['data']['key'];
			}
		}

		$used = array_filter(array_column(self::tickets(), 'category'));
		self::assertNotSame(expected: [], actual: $used);
		self::assertSame(expected: [], actual: array_values(array_diff($used, $declared)));
	}//end testEveryCategoryIsDeclared()

	/**
	 * Requests and complaints use a default request channel; contact moments a contact-moment channel.
	 *
	 * @return void
	 */
	public function testEveryChannelIsOffered(): void {
		$defaults = (new ReflectionClass(InitializeSettings::class))->getConstant('DEFAULT_REQUEST_CHANNELS');
		$seen     = [];
		foreach (self::tickets() as $key => $ticket) {
			$offered = $defaults;
			if ($ticket['ticketType'] === 'interaction') {
				$offered = self::INTERACTION_CHANNELS;
			}

			self::assertContains(needle: $ticket['channel'], haystack: $offered, message: $key);
			$seen[$ticket['channel']] = true;
		}

		foreach (self::INTERACTION_CHANNELS as $channel) {
			self::assertArrayHasKey(key: $channel, array: $seen);
		}
	}//end testEveryChannelIsOffered()

	/**
	 * Every ticket has its own KC reference, so the reference listener draws none.
	 *
	 * @return void
	 */
	public function testEveryTicketHasItsOwnReference(): void {
		$references = array_column(self::tickets(), 'reference');

		self::assertCount(expectedCount: count(self::tickets()), haystack: $references);
		self::assertSame(expected: $references, actual: array_values(array_unique($references)));
		foreach ($references as $reference) {
			self::assertMatchesRegularExpression(pattern: '/^KC-\d{4}-\d{4}$/', string: $reference);
		}
	}//end testEveryTicketHasItsOwnReference()

	/**
	 * Every contact moment hangs under a question of the set.
	 *
	 * @return void
	 */
	public function testEveryContactMomentHasAParentQuestion(): void {
		$tickets = self::tickets();
		foreach ($tickets as $key => $ticket) {
			if ($ticket['ticketType'] !== 'interaction') {
				continue;
			}

			$reference = (string)($ticket['parentTicket'] ?? '');
			self::assertMatchesRegularExpression(pattern: '/^\{\{object:[a-z0-9-]+\.id\}\}$/', string: $reference, message: $key);
			$parent = substr($reference, 9, -5);
			self::assertArrayHasKey(key: $parent, array: $tickets, message: $key);
			self::assertNotSame(expected: 'interaction', actual: $tickets[$parent]['ticketType'], message: $key);
		}
	}//end testEveryContactMomentHasAParentQuestion()

	/**
	 * A ticket's case links each name a lookup of that ticket that finds one dossiq case by its identifier,
	 * and a contact moment keeps its primary case in its set and mirrors it onto caseReference.
	 *
	 * @return void
	 */
	public function testEveryCaseLinkFindsItsCaseByIdentifier(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);
		self::assertContains(needle: 'dossiq', haystack: ($set['after'] ?? []));

		$linked = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] !== 'ticket' || isset($object['data']['caseReference']) === false) {
				continue;
			}

			$data  = $object['data'];
			$refs  = ($data['caseReferences'] ?? [$data['caseReference']]);
			$cases = [];
			foreach ($refs as $ref) {
				self::assertMatchesRegularExpression(pattern: '/^\{\{lookup:[a-z0-9]+\}\}$/', string: $ref, message: $object['key']);
				$lookup = $object['lookups'][substr($ref, 9, -2)];
				self::assertSame(expected: ['dossiq', 'case'], actual: [$lookup['register'], $lookup['schema']], message: $object['key']);
				self::assertMatchesRegularExpression(pattern: '/^HR-\d{4}-\d{4}$/', string: $lookup['where']['identifier'], message: $object['key']);
				$cases[] = $lookup['where']['identifier'];
			}

			if ($data['ticketType'] === 'interaction') {
				self::assertSame(expected: $data['primaryCaseReference'], actual: $data['caseReference'], message: $object['key']);
				self::assertContains(needle: $data['primaryCaseReference'], haystack: $refs, message: $object['key']);
			}

			$linked[$data['reference']] = $cases;
		}//end foreach

		self::assertSame(expected: ['HR-2026-0388', 'HR-2026-0393'], actual: ($linked['KC-2026-2231'] ?? []));
	}//end testEveryCaseLinkFindsItsCaseByIdentifier()

	/**
	 * The KCC group works the CRM; every KvK colleague reads its parties and contact moments.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
	 */
	public function testTheStaffReadTheCrmAndTheKccWorksIt(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$config = [];
		foreach ($set['appConfig'] as $entry) {
			$config[$entry['key']] = $entry['value'];
		}

		self::assertSame(expected: '{{cast:kcc.gid}}', actual: ($config['crm_group'] ?? null));
		self::assertSame(expected: '{{cast:medewerkers.gid}}', actual: ($config['crm_read_group'] ?? null));
	}//end testTheStaffReadTheCrmAndTheKccWorksIt()

	/**
	 * The cast opens the page they were sent to: no tour and no setup wizard covers it.
	 *
	 * @return void
	 */
	public function testTheWalkthroughAndTheWizardStayClosed(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$config = [];
		foreach ($set['appConfig'] as $entry) {
			$config[$entry['key']] = $entry['value'];
		}

		self::assertSame(expected: 'false', actual: ($config['walkthrough_autostart'] ?? null));
		self::assertSame(expected: '1', actual: ($config['setup_dismissed_version'] ?? null));
		self::assertSame(expected: 'EUR', actual: ($config['currency'] ?? null));
	}//end testTheWalkthroughAndTheWizardStayClosed()

	/**
	 * Every client carries the master entity Dossiq's kvk set gives the same party, so its cases list.
	 *
	 * @return void
	 */
	public function testEveryClientCarriesTheSharedMasterEntity(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$refs = [];
		foreach ($set['objects'] as $object) {
			if (($object['schema'] ?? '') !== 'client') {
				continue;
			}

			$ref = (string)($object['data']['masterEntityRef'] ?? '');
			self::assertMatchesRegularExpression(
				pattern: '/^6b766b00-0000-4000-800[01]-0000(\{\{cast:[a-z]+\.kvk\}\}|[0-9]{8})$/',
				string: $ref,
				message: $object['key'] . ' has no shared master entity'
			);
			$refs[] = $ref;
		}

		self::assertCount(expectedCount: 11, haystack: $refs);
		self::assertCount(expectedCount: 11, haystack: array_unique($refs));
		self::assertContains(needle: '6b766b00-0000-4000-8000-0000{{cast:groenwerkbv.kvk}}', haystack: $refs);
	}//end testEveryClientCarriesTheSharedMasterEntity()

	/**
	 * The story names its navigation as the KCC of a register does, and drops the municipal items.
	 *
	 * @return void
	 */
	public function testTheStoryCarriesItsOwnNavigationWords(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$config = [];
		foreach ($set['appConfig'] as $entry) {
			$config[$entry['key']] = $entry['value'];
		}

		$delta = json_decode((string)($config['manifest_delta'] ?? ''), true);
		self::assertIsArray(actual: $delta);

		$labels = [];
		$removed = [];
		foreach ($delta['menu'] as $item) {
			if (($item['$op'] ?? '') === 'remove') {
				$removed[] = $item['id'];
				continue;
			}

			$labels[$item['id']] = $item['label'];
		}

		self::assertSame(expected: 'Personen', actual: ($labels['Clients'] ?? null));
		self::assertSame(expected: 'Ondernemingen', actual: ($labels['OrganisationsMenu'] ?? null));
		self::assertContains(needle: 'Municipalities', haystack: $removed);
		self::assertStringNotContainsString(needle: 'Inwoners', haystack: (string)$config['manifest_delta']);

		$presetTitles = [];
		foreach ($delta['pages'] as $page) {
			foreach (($page['config']['queryPresets'] ?? []) as $preset) {
				$presetTitles[$page['id'].'/'.$preset['id']] = $preset['title'];
			}
		}

		self::assertSame(expected: 'Ondernemingen', actual: ($presetTitles['Clients/organisations'] ?? null));

		$ticket = [];
		foreach ($delta['pages'] as $page) {
			if ($page['id'] === 'TicketDetail') {
				$ticket = $page['config'];
			}
		}

		self::assertSame(
			expected: ['call-transfer', 'callback-request'],
			actual: array_column(array: ($ticket['quickActions'] ?? []), column_key: 'id')
		);
		self::assertSame(expected: 'close', actual: ($ticket['primaryActionByStage']['in_progress']['transition'] ?? null));
		self::assertArrayNotHasKey(key: 'headerActions', array: $ticket);

		$widgets = array_column(array: ($ticket['widgets'] ?? []), column_key: null, index_key: 'id');
		self::assertSame(
			expected: ['category', 'disposition_subject'],
			actual: array_column(array: ($widgets['contact-question']['content']['pickers'] ?? []), column_key: 'field')
		);
		self::assertSame(expected: 'description', actual: ($widgets['contact-question']['content']['field'] ?? null));
		self::assertSame(expected: 'Antwoord en afspraak', actual: ($widgets['contact-notes']['content']['label'] ?? null));

		$cards = array_column(array: ($ticket['sideColumn'] ?? []), column_key: 'title', index_key: 'id');
		self::assertSame(expected: ['call-person' => 'Ondernemer', 'side-cm-client' => 'Onderneming'], actual: $cards);
	}//end testTheStoryCarriesItsOwnNavigationWords()

	/**
	 * Sanne has the three open KCC questions of boards kvk/Dashboard and kvk/LpStart; the one in progress
	 * is due today, so pipelinq's attention item (in progress, deadline before tomorrow) puts it in her Vandaag eerst.
	 *
	 * @return void
	 */
	public function testSanneHasTheThreeKccQuestionsOfHerBoards(): void {
		$open = [];
		foreach (self::tickets() as $ticket) {
			if ($ticket['assignee'] === '{{cast:sanneverhoeven.uid}}' && in_array(needle: $ticket['status'], haystack: ['new', 'in_progress', 'awaiting_customer'], strict: true) === true) {
				$open[$ticket['reference']] = [$ticket['status'], $ticket['slaDeadline'] ?? null];
			}
		}

		self::assertSame(
			expected: [
				'KC-2026-2232' => ['in_progress', '{{datetime:0 17:00}}'],
				'KC-2026-2233' => ['new', '{{datetime:9 17:00}}'],
				'KC-2026-2234' => ['new', '{{datetime:10 17:00}}'],
			],
			actual: $open
		);
	}//end testSanneHasTheThreeKccQuestionsOfHerBoards()

	/**
	 * Nine counter bookings start today at the three Utrecht counters, three of them for an inschrijving, and
	 * Sanne has exactly one: Fenna Roelofs at 11:00 at balie 2 (boards kvk/LpTeamLead and kvk/LpStart).
	 *
	 * @spec openspec/specs/kvk-example-set/spec.md#requirement-the-kvk-set-books-todays-counter-appointments-in-utrecht
	 *
	 * @return void
	 */
	public function testNineCounterBookingsStartToday(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);

		$today = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] === 'appointmentBooking' && str_starts_with(haystack: $object['data']['startAt'], needle: '{{datetime:0 ') === true) {
				$today[$object['key']] = $object['data'];
			}
		}

		self::assertCount(expectedCount: 9, haystack: $today);

		$inschrijving = array_filter(array: $today, callback: static fn (array $b): bool => $b['serviceId'] === '{{object:kvk-dienst-inschrijving.id}}');
		self::assertCount(expectedCount: 3, haystack: $inschrijving);

		foreach ($today as $booking) {
			self::assertStringEndsWith(suffix: 'KVK-kantoor Utrecht', string: $booking['location']);
		}

		$sanne = array_filter(array: $today, callback: static fn (array $b): bool => $b['assignee'] === '{{cast:sanneverhoeven.uid}}');
		self::assertSame(expected: ['kvk-afspraak-fenna-inschrijving'], actual: array_keys($sanne));
		$fenna = $sanne['kvk-afspraak-fenna-inschrijving'];
		self::assertSame(expected: '{{object:kvk-client-fenna.id}}', actual: $fenna['customerId']);
		self::assertSame(expected: '{{datetime:0 11:00}}', actual: $fenna['startAt']);
		self::assertSame(expected: '{{object:kvk-resource-balie-2.id}}', actual: $fenna['resourceAssignments'][0]['resourceId']);
	}//end testNineCounterBookingsStartToday()
}//end class
