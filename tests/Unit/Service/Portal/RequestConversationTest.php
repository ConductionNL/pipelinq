<?php

/**
 * Tests for the conversation on one organisation ticket.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\RequestConversation;
use PHPUnit\Framework\TestCase;

/**
 * Board conduction/PtTicket: the messages on one request, both ways, from the
 * request's own client only.
 */
class RequestConversationTest extends TestCase {

	/**
	 * A conversation over these tickets.
	 *
	 * @param array<string, mixed>|null       $request The request ticket.
	 * @param array<int, array<string, mixed>> $rows    What the filtered read returns.
	 *
	 * @return RequestConversation
	 */
	private function conversation(?array $request, array $rows): RequestConversation {
		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->method('find')->willReturnCallback(
			static fn (string $schemaKey, string $id): ?array => ($schemaKey === 'ticket' && $id === 'req-1') ? $request : null
		);
		$reader->method('findAll')->willReturnCallback(
			static function (string $schemaKey, array $filters) use ($rows): array {
				TestCase::assertSame('ticket', $schemaKey);
				TestCase::assertSame(['parentTicket' => 'req-1', 'ticketType' => 'interaction', 'channel' => 'portal'], $filters);
				return $rows;
			}
		);
		return new RequestConversation(tickets: $reader);
	}//end conversation()

	/**
	 * Both directions come back as case message entries.
	 *
	 * @return void
	 */
	public function testTheConversationReadsBothWays(): void {
		$messages = $this->conversation(
			request: ['ticketType' => 'request', 'client' => 'org-1'],
			rows: [
				['id' => 'm-1', 'client' => 'org-1', 'parentTicket' => 'req-1', 'direction' => 'inbound', 'description' => 'Het werkt nog niet.', 'occurredAt' => '2026-12-14T10:00:00+00:00'],
				['id' => 'm-2', 'client' => 'org-1', 'parentTicket' => 'req-1', 'direction' => 'outbound', 'description' => 'We kijken ernaar.', 'occurredAt' => '2026-12-14T11:00:00+00:00', 'portalSender' => 'Bram'],
			]
		)->messages(requestId: 'req-1');

		$this->assertSame(
			[
				['id' => 'm-1', 'subject' => '', 'body' => 'Het werkt nog niet.', 'receivedAt' => '2026-12-14T10:00:00+00:00', 'direction' => RequestConversation::FROM_CLIENT, 'senderName' => '', 'read' => true],
				['id' => 'm-2', 'subject' => '', 'body' => 'We kijken ernaar.', 'receivedAt' => '2026-12-14T11:00:00+00:00', 'direction' => RequestConversation::TO_CLIENT, 'senderName' => 'Bram', 'read' => false],
			],
			$messages
		);
	}//end testTheConversationReadsBothWays()

	/**
	 * The request opens its own conversation with the client's description,
	 * then the handler's dated answers; a latest answer not among them follows.
	 *
	 * @return void
	 */
	public function testTheRequestOpensWithItsDescriptionAndAnswers(): void {
		$messages = $this->conversation(
			request: [
				'ticketType'      => 'request',
				'client'          => 'org-1',
				'description'     => 'De index hangt.',
				'occurredAt'      => '2026-12-09T11:20:00+00:00',
				'reporterName'    => 'Fatima el Idrissi',
				'portalAnswers'   => [
					['message' => 'Ik zie het ook.', 'createdAt' => '2026-12-09T12:05:00+00:00'],
					['message' => ' '],
					'geen antwoord',
				],
				'customerMessage' => 'Klopt het?',
				'@self'           => ['updated' => '2026-12-11T16:12:00+00:00'],
			],
			rows: []
		)->messages(requestId: 'req-1');

		$this->assertSame(
			[
				['id' => 'req-1-opening', 'subject' => '', 'body' => 'De index hangt.', 'receivedAt' => '2026-12-09T11:20:00+00:00', 'direction' => RequestConversation::FROM_CLIENT, 'senderName' => 'Fatima el Idrissi', 'senderOrganisation' => '', 'read' => true],
				['id' => 'req-1-answer-0', 'subject' => '', 'body' => 'Ik zie het ook.', 'receivedAt' => '2026-12-09T12:05:00+00:00', 'direction' => RequestConversation::TO_CLIENT, 'senderName' => '', 'read' => true],
				['id' => 'req-1-answer-latest', 'subject' => '', 'body' => 'Klopt het?', 'receivedAt' => '2026-12-11T16:12:00+00:00', 'direction' => RequestConversation::TO_CLIENT, 'senderName' => '', 'read' => true],
			],
			$messages
		);
	}//end testTheRequestOpensWithItsDescriptionAndAnswers()

	/**
	 * The conversation names who wrote (board conduction/PtTicket): the
	 * opening with the reporter's organisation, an answer by the handler's
	 * first name when the handler chose no portal sender.
	 *
	 * @return void
	 */
	public function testTheConversationNamesTheReporterOrganisationAndTheHandler(): void {
		$messages = $this->conversation(
			request: [
				'ticketType'           => 'request',
				'client'               => 'org-1',
				'description'          => 'De index hangt.',
				'reporterName'         => 'Fatima el Idrissi',
				'reporterOrganisation' => 'Gemeente Zuiddrecht',
				'handlerName'          => 'Jules',
				'portalAnswers'        => [['message' => 'Ik zie het ook.', 'createdAt' => '2026-12-09T12:05:00+00:00']],
			],
			rows: []
		)->messages(requestId: 'req-1');

		$this->assertSame('Gemeente Zuiddrecht', $messages[0]['senderOrganisation']);
		$this->assertSame('Jules', $messages[1]['senderName']);

		$chosen = $this->conversation(
			request: [
				'ticketType'    => 'request',
				'client'        => 'org-1',
				'handlerName'   => 'Jules',
				'portalSender'  => 'Conduction support',
				'portalAnswers' => [['message' => 'Opgelost.']],
			],
			rows: []
		)->messages(requestId: 'req-1');

		$this->assertSame('Conduction support', $chosen[0]['senderName'], 'a chosen portal sender wins over the handler');
	}//end testTheConversationNamesTheReporterOrganisationAndTheHandler()

	/**
	 * Answers carry the handler's full name from the latest assignment, and
	 * fall back to the first name when that assignment is someone else.
	 *
	 * @return void
	 */
	public function testTheConversationNamesTheHandlerInFull(): void {
		$request = [
			'ticketType'    => 'request',
			'client'        => 'org-1',
			'handlerName'   => 'Jules',
			'assignments'   => [
				['name' => 'Noor de Vries', 'at' => '2026-12-09T10:00:00+00:00'],
				['name' => 'Jules Bakker', 'at' => '2026-12-09T11:00:00+00:00'],
			],
			'portalAnswers' => [['message' => 'Ik zie het ook.', 'createdAt' => '2026-12-09T12:05:00+00:00']],
		];

		$messages = $this->conversation(request: $request, rows: [])->messages(requestId: 'req-1');
		$this->assertSame('Jules Bakker', $messages[0]['senderName']);

		$request['assignments'][] = ['name' => 'Noor de Vries', 'at' => '2026-12-09T13:00:00+00:00'];
		$stale = $this->conversation(request: $request, rows: [])->messages(requestId: 'req-1');
		$this->assertSame('Jules', $stale[0]['senderName'], 'an assignment that is not the current handler is not used');

		$request['portalSender'] = 'Conduction support';
		$chosen = $this->conversation(request: $request, rows: [])->messages(requestId: 'req-1');
		$this->assertSame('Conduction support', $chosen[0]['senderName'], 'a chosen portal sender still wins');
	}//end testTheConversationNamesTheHandlerInFull()

	/**
	 * The latest answer is not repeated when a dated answer already holds it.
	 *
	 * @return void
	 */
	public function testTheLatestAnswerIsNotRepeated(): void {
		$messages = $this->conversation(
			request: [
				'ticketType'      => 'request',
				'client'          => 'org-1',
				'portalAnswers'   => [['message' => 'Klopt het?', 'createdAt' => '2026-12-11T16:12:00+00:00']],
				'customerMessage' => 'Klopt het?',
			],
			rows: []
		)->messages(requestId: 'req-1');

		$this->assertSame(['req-1-answer-0'], array_column($messages, 'id'));
	}//end testTheLatestAnswerIsNotRepeated()

	/**
	 * A reply another organisation filed against this request never shows.
	 *
	 * @return void
	 */
	public function testAnotherClientsReplyIsLeftOut(): void {
		$messages = $this->conversation(
			request: ['ticketType' => 'request', 'client' => 'org-1'],
			rows: [
				['id' => 'm-1', 'client' => 'org-2', 'parentTicket' => 'req-1', 'direction' => 'inbound', 'description' => 'Ingeschoven.'],
				['id' => 'm-2', 'client' => 'org-1', 'parentTicket' => 'req-9', 'direction' => 'inbound', 'description' => 'Ander ticket.'],
			]
		)->messages(requestId: 'req-1');

		$this->assertSame([], $messages);
	}//end testAnotherClientsReplyIsLeftOut()

	/**
	 * No request, a request without a client, or another kind: no messages.
	 *
	 * @return void
	 */
	public function testOnlyARequestWithAClientHasAConversation(): void {
		$row = [['id' => 'm-1', 'client' => '', 'parentTicket' => 'req-1', 'description' => 'x']];
		$this->assertSame([], $this->conversation(request: null, rows: $row)->messages(requestId: 'req-1'));
		$this->assertSame([], $this->conversation(request: ['ticketType' => 'request'], rows: $row)->messages(requestId: 'req-1'));
		$this->assertSame([], $this->conversation(request: ['ticketType' => 'complaint', 'client' => 'org-1'], rows: $row)->messages(requestId: 'req-1'));
	}//end testOnlyARequestWithAClientHasAConversation()

	/**
	 * The timeline names each status the request took, with its moment, and nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheTimelineListsEachStatusWithItsMoment(): void {
		$timeline = $this->conversation(
			request: [
				'ticketType' => 'request',
				'client' => 'org-1',
				'assignee' => 'bram',
				'statusChanges' => [
					['status' => 'new', 'at' => '2026-12-14T09:00:00+00:00'],
					['status' => 'in_progress', 'at' => '2026-12-14T10:00:00+00:00', 'by' => 'bram'],
					['status' => '', 'at' => '2026-12-14T10:30:00+00:00'],
					['status' => 'onbekend', 'at' => '2026-12-14T11:00:00+00:00'],
				],
			],
			rows: []
		)->timeline(requestId: 'req-1', labels: ['new' => 'Ontvangen', 'in_progress' => 'In behandeling']);

		$this->assertSame(
			[
				['id' => 'status-0', 'occurredAt' => '2026-12-14T09:00:00+00:00', 'message' => 'Ontvangen'],
				['id' => 'status-1', 'occurredAt' => '2026-12-14T10:00:00+00:00', 'message' => 'In behandeling'],
				['id' => 'status-3', 'occurredAt' => '2026-12-14T11:00:00+00:00', 'message' => 'onbekend'],
			],
			$timeline
		);
	}//end testTheTimelineListsEachStatusWithItsMoment()

	/**
	 * No request, another kind, or no history: an empty timeline.
	 *
	 * @return void
	 */
	public function testOnlyARequestWithHistoryHasATimeline(): void {
		$this->assertSame([], $this->conversation(request: null, rows: [])->timeline(requestId: 'req-1', labels: []));
		$this->assertSame([], $this->conversation(request: ['ticketType' => 'complaint', 'statusChanges' => [['status' => 'new']]], rows: [])->timeline(requestId: 'req-1', labels: []));
		$this->assertSame([], $this->conversation(request: ['ticketType' => 'request'], rows: [])->timeline(requestId: 'req-1', labels: []));
	}//end testOnlyARequestWithHistoryHasATimeline()

	/**
	 * The timeline names each handler the request was given between its statuses, oldest first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	public function testTheTimelineNamesEachHandlerBetweenTheStatuses(): void {
		$timeline = $this->conversation(
			request: [
				'ticketType' => 'request',
				'client' => 'org-1',
				'statusChanges' => [
					['status' => 'new', 'at' => '2026-12-09T11:20:00+00:00'],
					['status' => 'in_progress', 'at' => '2026-12-09T12:05:00+00:00'],
				],
				'assignments' => [
					['name' => 'Jules Bakker', 'at' => '2026-12-09T11:34:00+00:00'],
					['name' => '', 'at' => '2026-12-09T11:40:00+00:00'],
					'kapot',
				],
			],
			rows: []
		)->timeline(requestId: 'req-1', labels: ['new' => 'Ontvangen', 'in_progress' => 'In behandeling']);

		$this->assertSame(
			[
				['id' => 'status-0', 'occurredAt' => '2026-12-09T11:20:00+00:00', 'message' => 'Ontvangen'],
				['id' => 'assigned-0', 'occurredAt' => '2026-12-09T11:34:00+00:00', 'message' => 'Toegewezen aan Jules Bakker'],
				['id' => 'status-1', 'occurredAt' => '2026-12-09T12:05:00+00:00', 'message' => 'In behandeling'],
			],
			$timeline
		);
	}//end testTheTimelineNamesEachHandlerBetweenTheStatuses()
}//end class
