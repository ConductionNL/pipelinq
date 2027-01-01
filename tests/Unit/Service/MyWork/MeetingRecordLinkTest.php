<?php

/**
 * The pipelinq record an event's text links to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-upcoming-meetings-from-the-calendar-req-mw-130
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\MyWork;

use OCA\Pipelinq\Service\MyWork\MeetingRecordLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which record an event's description or location points at.
 */
#[CoversClass(\OCA\Pipelinq\Service\MyWork\MeetingRecordLink::class)]
class MeetingRecordLinkTest extends TestCase {

	private const ID = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b';

	/**
	 * Each kind of page resolves to its kind, schema key and route, with the id.
	 *
	 * @return void
	 */
	public function testEachKindOfPageResolvesToItsRecord(): void {
		$link = new MeetingRecordLink();

		$this->assertSame(
			expected: ['kind' => 'client', 'schemaKey' => 'client_schema', 'route' => 'ClientDetail', 'id' => self::ID],
			actual: $link->recordIn(texts: ['Agenda: https://cloud.example/apps/pipelinq/clients/' . self::ID])
		);
		$this->assertSame(
			expected: ['kind' => 'contact', 'schemaKey' => 'contact_schema', 'route' => 'ContactDetail', 'id' => self::ID],
			actual: $link->recordIn(texts: ['/apps/pipelinq/contacts/' . self::ID])
		);
		$this->assertSame(
			expected: ['kind' => 'lead', 'schemaKey' => 'lead_schema', 'route' => 'LeadDetail', 'id' => self::ID],
			actual: $link->recordIn(texts: ['/apps/pipelinq/leads/' . self::ID])
		);
	}//end testEachKindOfPageResolvesToItsRecord()

	/**
	 * A link behind index.php is found too, and an upper-case id comes back lower-case.
	 *
	 * @return void
	 */
	public function testALinkBehindIndexPhpIsFoundAndTheIdIsLowerCased(): void {
		$record = (new MeetingRecordLink())->recordIn(
			texts: ['https://cloud.example/index.php/apps/pipelinq/leads/' . strtoupper(self::ID) . '?tab=notes']
		);

		$this->assertSame(expected: 'lead', actual: $record['kind']);
		$this->assertSame(expected: self::ID, actual: $record['id']);
	}//end testALinkBehindIndexPhpIsFoundAndTheIdIsLowerCased()

	/**
	 * The first text with a link wins, in the order given: the description before the location.
	 *
	 * @return void
	 */
	public function testTheFirstTextWithALinkWins(): void {
		$other  = '11111111-2222-3333-4444-555555555555';
		$record = (new MeetingRecordLink())->recordIn(
			texts: [
				'No link in this description',
				'/apps/pipelinq/clients/' . self::ID,
				'/apps/pipelinq/leads/' . $other,
			]
		);

		$this->assertSame(expected: 'client', actual: $record['kind']);
		$this->assertSame(expected: self::ID, actual: $record['id']);
	}//end testTheFirstTextWithALinkWins()

	/**
	 * Text without a pipelinq record link, a page that is no record kind, or an id that is no UUID gives null.
	 *
	 * @return void
	 */
	public function testNoRecordLinkGivesNull(): void {
		$link = new MeetingRecordLink();

		$this->assertNull(actual: $link->recordIn(texts: []));
		$this->assertNull(actual: $link->recordIn(texts: ['Weekly sync', 'Room 4']));
		$this->assertNull(actual: $link->recordIn(texts: ['/apps/pipelinq/pipelines/' . self::ID]));
		$this->assertNull(actual: $link->recordIn(texts: ['/apps/pipelinq/clients/not-a-uuid']));
		$this->assertNull(actual: $link->recordIn(texts: ['/apps/other/clients/' . self::ID]));
	}//end testNoRecordLinkGivesNull()
}//end class
