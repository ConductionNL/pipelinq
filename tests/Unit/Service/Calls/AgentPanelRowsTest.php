<?php

/**
 * The agent panel's caller and open items as rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\Pipelinq\Service\Calls\AgentPanelRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who is on the line, and which open items the panel lists in which order.
 */
#[CoversClass(\OCA\Pipelinq\Service\Calls\AgentPanelRows::class)]
class AgentPanelRowsTest extends TestCase {
	/**
	 * No call gives no caller and no items.
	 *
	 * @return void
	 */
	public function testNoCallGivesNothing(): void {
		$rows = (new AgentPanelRows())->forCall(call: null);

		$this->assertSame(expected: 'No active call. The panel fills when a call comes in.', actual: $rows['caller']['name']);
		$this->assertSame(expected: [], actual: $rows['items']);
		$this->assertStringStartsWith(prefix: 'Calls are not mirrored', string: (new AgentPanelRows())->forCall(call: null, absence: AgentPanelRows::ABSENT_UNMIRRORED)['caller']['name']);
	}//end testNoCallGivesNothing()

	/**
	 * The telephony source's name wins and the one matching record is linked.
	 *
	 * @return void
	 */
	public function testTheResolvedNameIsLinkedToTheOnlyMatchingRecord(): void {
		$call = ['callerName' => 'Anna', 'inPipelinq' => [['type' => 'contact', 'id' => 'c 1', 'name' => 'Other']]];
		$rows = (new AgentPanelRows())->forCall(call: $call);

		$this->assertSame(
			expected: ['name' => 'Anna', 'type' => 'contact', 'href' => '/apps/pipelinq/contacts/c%201', 'several' => false],
			actual: $rows['caller']
		);
	}//end testTheResolvedNameIsLinkedToTheOnlyMatchingRecord()

	/**
	 * Without a name, the one matching record names the caller; a client links to its page.
	 *
	 * @return void
	 */
	public function testTheOnlyMatchNamesTheCaller(): void {
		$call = ['inPipelinq' => [['type' => 'client', 'id' => 'k1', 'name' => 'Acme']]];
		$rows = (new AgentPanelRows())->forCall(call: $call);

		$this->assertSame(expected: 'Acme', actual: $rows['caller']['name']);
		$this->assertSame(expected: '/apps/pipelinq/clients/k1', actual: $rows['caller']['href']);
	}//end testTheOnlyMatchNamesTheCaller()

	/**
	 * Several matches and no name say so, rather than pick one; no match at all is unknown.
	 *
	 * @return void
	 */
	public function testSeveralMatchesWithoutANameAreReportedAsSuch(): void {
		$several = ['inPipelinq' => [['type' => 'client', 'id' => 'a', 'name' => 'A'], ['type' => 'contact', 'id' => 'b', 'name' => 'B']]];
		$rows    = (new AgentPanelRows())->forCall(call: $several);

		$this->assertTrue(condition: $rows['caller']['several']);
		$this->assertSame(expected: 'Several clients or contacts have this number', actual: $rows['caller']['name']);
		$this->assertSame(expected: '', actual: $rows['caller']['href']);
	}//end testSeveralMatchesWithoutANameAreReportedAsSuch()

	/**
	 * Tickets, then case references, then records elsewhere; nameless and idless entries are left out.
	 *
	 * @return void
	 */
	public function testItemsComeInTheBoardsOrder(): void {
		$call = [
			'inPipelinq' => [['type' => 'client', 'id' => 'k1', 'openTickets' => [['id' => 't1', 'title' => 'Broken'], ['title' => 'No id'], ['id' => 't2']]]],
			'openCases'  => [['reference' => 'Z-1', 'source' => 'zgw'], ['source' => 'zgw']],
			'elsewhere'  => [
				['app' => 'dossiq', 'id' => 'd1', 'name' => 'File', 'url' => '/apps/dossiq/contacts/d1'],
				['app' => 'decidiq', 'id' => 'x', 'register' => 'r', 'schema' => 's'],
				['app' => 'decidiq', 'id' => ''],
			],
		];
		$items = (new AgentPanelRows())->forCall(call: $call)['items'];

		$this->assertSame(
			expected: ['ticket:t1', 'ticket:t2', 'case:zgw:Z-1', 'elsewhere:dossiq:d1', 'elsewhere:decidiq:x'],
			actual: array_column(array: $items, column_key: 'key')
		);
		$this->assertSame(expected: 't2', actual: $items[1]['title']);
		$this->assertSame(expected: '/apps/pipelinq/tickets/t1', actual: $items[0]['href']);
		$this->assertSame(expected: '', actual: $items[2]['href']);
		$this->assertSame(expected: '/apps/dossiq/contacts/d1', actual: $items[3]['href']);
		$this->assertSame(expected: '/apps/openregister/objects/r/s/x', actual: $items[4]['href']);
		$this->assertSame(expected: 'x', actual: $items[4]['title']);
	}//end testItemsComeInTheBoardsOrder()

	/**
	 * A path that is not a safe local one is not used.
	 *
	 * @return void
	 */
	public function testAnUnsafeUrlFallsBackToTheObjectPage(): void {
		$call  = ['elsewhere' => [['app' => 'a', 'id' => '1', 'url' => '//evil.example/x', 'register' => 'r', 'schema' => 's']]];
		$items = (new AgentPanelRows())->forCall(call: $call)['items'];

		$this->assertSame(expected: '/apps/openregister/objects/r/s/1', actual: $items[0]['href']);
	}//end testAnUnsafeUrlFallsBackToTheObjectPage()

	/**
	 * A call with no resolved name and no matching record has no caller.
	 *
	 * @return void
	 */
	public function testNoNameAndNoMatchGivesNoCaller(): void {
		$rows = (new AgentPanelRows())->forCall(call: ['callerName' => '', 'inPipelinq' => []]);

		$this->assertSame(expected: 'Unknown caller', actual: $rows['caller']['name']);
		$this->assertSame(expected: '', actual: $rows['caller']['href']);
		$this->assertSame(expected: [], actual: $rows['items']);
	}//end testNoNameAndNoMatchGivesNoCaller()

	/**
	 * With a translator the states come out in the user's language.
	 *
	 * @return void
	 */
	public function testTheStatesAreTranslated(): void {
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		$rows = (new AgentPanelRows($l10n))->forCall(call: ['inPipelinq' => []]);

		$this->assertSame(expected: 'nl:Unknown caller', actual: $rows['caller']['name']);
	}//end testTheStatesAreTranslated()

	/**
	 * A record elsewhere that names no page and no object has no address, and a nameless one shows its id.
	 *
	 * @return void
	 */
	public function testAMatchThatSaysNoWhereHasNoAddress(): void {
		$call  = ['elsewhere' => [['app' => 'a', 'id' => '9', 'register' => 'r']]];
		$items = (new AgentPanelRows())->forCall(call: $call)['items'];

		$this->assertSame(expected: '', actual: $items[0]['href']);
		$this->assertSame(expected: '9', actual: $items[0]['title']);
	}//end testAMatchThatSaysNoWhereHasNoAddress()
}//end class
