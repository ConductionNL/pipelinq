<?php

/**
 * EndpointQuoteAcceptance: a client accepts only their own sent quote.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Endpoint;

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointQuoteAcceptance;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The acceptance of a quote from the customer portal.
 */
class EndpointQuoteAcceptanceTest extends TestCase {
	/**
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $quotes;

	/**
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->quotes = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->engine = $this->createMock(originalClassName: TransitionEngine::class);
	}//end setUp()

	/**
	 * The service with a fixed clock.
	 *
	 * @return EndpointQuoteAcceptance
	 */
	private function service(): EndpointQuoteAcceptance {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(datetime: '2026-12-05T10:15:00+00:00'));
		return new EndpointQuoteAcceptance(quotes: $this->quotes, engine: $this->engine, time: $time);
	}//end service()

	/**
	 * Every statement ticked.
	 *
	 * @return array<int, string>
	 */
	private function allTicked(): array {
		return array_keys(PortalQuotes::STATEMENTS);
	}//end allTicked()

	/**
	 * The client's own sent quote is accepted: name, moment and the words read, then the transition.
	 *
	 * @return void
	 */
	public function testTheClientsOwnSentQuoteIsAccepted(): void {
		$this->quotes->method('find')->willReturn(['id' => 'q1', 'client' => 'c1', 'status' => 'sent']);
		$this->quotes->expects($this->once())->method('save')->with(
			'salesQuote',
			$this->callback(callback:
				static fn (array $data): bool => $data['acceptedName'] === 'Ahmed Benali'
					&& $data['acceptedAt'] === '2026-12-05T10:15:00+00:00'
					&& $data['acceptedStatements'] === array_values(PortalQuotes::STATEMENTS)
					&& $data['status'] === 'sent'
			),
			'q1'
		);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('q1', 'accept', 'pipelinq');

		$result = $this->service()->accept(clientRef: 'c1', quoteId: 'q1', name: ' Ahmed Benali ', ticked: $this->allTicked());
		$this->assertSame(expected: 'accepted', actual: $result['status']);
	}//end testTheClientsOwnSentQuoteIsAccepted()

	/**
	 * Another client's quote, a missing one or no client reference: not found, nothing written.
	 *
	 * @return void
	 */
	public function testAnotherClientsQuoteIsNotFound(): void {
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c2', 'status' => 'sent']],
				['salesQuote', 'q9', null],
			]
		);
		$this->quotes->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$service = $this->service();
		$this->assertSame(expected: 'not_found', actual: $service->accept(clientRef: 'c1', quoteId: 'q1', name: 'A', ticked: $this->allTicked())['status']);
		$this->assertSame(expected: 'not_found', actual: $service->accept(clientRef: 'c1', quoteId: 'q9', name: 'A', ticked: $this->allTicked())['status']);
		$this->assertSame(expected: 'not_found', actual: $service->accept(clientRef: '', quoteId: 'q1', name: 'A', ticked: $this->allTicked())['status']);
	}//end testAnotherClientsQuoteIsNotFound()

	/**
	 * A quote that is not waiting, a missing statement or a blank name: refused, nothing written.
	 *
	 * @return void
	 */
	public function testOnlyASentQuoteWithEveryStatementAndANameIsAccepted(): void {
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c1', 'status' => 'accepted']],
				['salesQuote', 'q2', ['id' => 'q2', 'client' => 'c1', 'status' => 'sent']],
			]
		);
		$this->quotes->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$service = $this->service();
		$this->assertSame(expected: 'not_open', actual: $service->accept(clientRef: 'c1', quoteId: 'q1', name: 'A', ticked: $this->allTicked())['status']);
		$this->assertSame(expected: 'incomplete', actual: $service->accept(clientRef: 'c1', quoteId: 'q2', name: 'A', ticked: ['statementRead'])['status']);
		$blankName = $service->accept(clientRef: 'c1', quoteId: 'q2', name: '  ', ticked: $this->allTicked());
		$this->assertSame(expected: 'incomplete', actual: $blankName['status']);
	}//end testOnlyASentQuoteWithEveryStatementAndANameIsAccepted()

	/**
	 * The action asks every statement as a required tick and the name, on a sent quote, scoped by the client.
	 *
	 * @return void
	 */
	public function testTheActionAsksTheStatementsAndTheName(): void {
		$action = PortalQuotes::acceptAction();
		$this->assertSame(expected: ['field' => 'status', 'in' => ['sent']], actual: $action['rowWhen']);
		$this->assertSame(expected: 'clientId', actual: $action['scopeClaim']);
		foreach (array_keys(PortalQuotes::STATEMENTS) as $field) {
			$this->assertSame(expected: 'tick', actual: $action['fieldConfigs'][$field]['widget']);
			$this->assertContains(needle: $field, haystack: $action['requiredFields']);
		}

		$this->assertContains(needle: 'acceptedName', haystack: $action['requiredFields']);
		$this->assertSame(expected: 'client', actual: PortalQuotes::collection()['scopeField']);
		$states = PortalQuotes::collection()['filter']['status'];
		$this->assertNotContains(needle: 'draft', haystack: $states, message: 'a draft quote never reaches the client');
	}//end testTheActionAsksTheStatementsAndTheName()
	/**
	 * A quote opens on its own page with its lines, read through the quote's client.
	 *
	 * @return void
	 */
	public function testAQuoteOpensOnItsPageWithItsLines(): void {
		$page = PortalQuotes::recordPage();
		$this->assertSame(expected: PortalQuotes::COLLECTION, actual: $page['record']['collection']);
		$this->assertFalse(condition: $page['menu']);
		$linesBlock = ['type' => 'collection', 'collection' => PortalQuotes::LINES, 'recordField' => 'quote'];
		$this->assertSame(expected: $linesBlock, actual: $page['blocks'][1]);
		$lines = PortalQuotes::linesCollection();
		$this->assertSame(expected: 'quote', actual: $lines['scopeField']);
		$via = ['register' => 'pipelinq', 'schema' => 'salesQuote', 'scopeField' => 'client', 'targetField' => 'id', 'match' => 'scopeField'];
		$this->assertSame(expected: $via, actual: $lines['via']);
		$detail = ['type' => 'detail', 'collection' => PortalQuotes::COLLECTION];
		$this->assertNotContains(needle: $detail, haystack: PortalQuotes::page()['blocks'], message: 'the list opens the quote page');
	}//end testAQuoteOpensOnItsPageWithItsLines()
}//end class
