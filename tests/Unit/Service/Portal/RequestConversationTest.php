<?php

/**
 * Tests for the conversation on one organisation ticket.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/organisation-ticket-conversation/specs/portal-contribution/spec.md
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
	 * @spec openspec/changes/organisation-ticket-timeline/specs/portal-contribution/spec.md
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
}//end class
