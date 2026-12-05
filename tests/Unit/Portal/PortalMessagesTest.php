<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalMessages;
use PHPUnit\Framework\TestCase;

/**
 * Board zuidwaard/PtMessages: the client's portal messages as a portal inbox collection.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-reads-their-messages-in-the-customer-portal-req-cmp-001
 */
class PortalMessagesTest extends TestCase {

	/**
	 * The collection is an inbox over the client's own portal interactions.
	 *
	 * @return void
	 */
	public function testTheClientReadsOnlyTheirOwnPortalInteractions(): void {
		$collection = PortalMessages::collection();

		$this->assertSame(expected: 'inbox', actual: $collection['kind']);
		$this->assertSame(expected: 'ticket', actual: $collection['schema']);
		$this->assertSame(expected: 'client', actual: $collection['scopeField']);
		$this->assertSame(expected: 'clientRef', actual: $collection['scopeClaim']);
		$this->assertSame(expected: ['ticketType' => 'interaction', 'channel' => 'portal'], actual: $collection['filter']);
	}//end testTheClientReadsOnlyTheirOwnPortalInteractions()

	/**
	 * The inbox reads the interaction's own names, and no internal field reaches the client.
	 *
	 * @return void
	 */
	public function testTheInboxReadsTheInteractionsPortalFieldsOnly(): void {
		$collection = PortalMessages::collection();

		$this->assertSame(
			expected: ['subject' => 'title', 'body' => 'description', 'receivedAt' => 'occurredAt', 'readAt' => 'portalReadAt'],
			actual: $collection['messageFields']
		);
		$this->assertSame(expected: 'portalSender', actual: $collection['senderRoleField']);
		$this->assertSame(expected: 'portalAbout', actual: $collection['aboutField']);
		$this->assertSame(expected: 'portalAboutLink', actual: $collection['aboutLinkField']);
		$this->assertSame(expected: 'portalTab', actual: $collection['tabField']);
		$this->assertSame(expected: 'parentTicket', actual: $collection['threadField']);

		foreach (['assignee', 'notes', 'transcript', 'recording_url', 'handoverNote', 'channelMetadata'] as $internal) {
			$this->assertNotContains(needle: $internal, haystack: $collection['fields']);
		}

		// Every field the inbox maps is one the client may read.
		$mapped = ['portalSender', 'portalAbout', 'portalAboutLink', 'portalTab', 'parentTicket'];
		foreach (array_merge(array_values($collection['messageFields']), $mapped) as $field) {
			$this->assertContains(needle: $field, haystack: $collection['fields']);
		}
	}//end testTheInboxReadsTheInteractionsPortalFieldsOnly()

	/**
	 * The reply is an endpoint row action on the inbox that carries files
	 * under a field that is neither a text field nor the row field.
	 *
	 * @return void
	 */
	public function testTheClientRepliesOnTheirMessageWithFiles(): void {
		$action = PortalMessages::replyAction();

		$this->assertSame(expected: 'replyToMessage', actual: $action['id']);
		$this->assertSame(expected: '/index.php/apps/pipelinq/api/portal/messages/reply', actual: $action['endpoint']);
		$this->assertSame(expected: 'POST', actual: $action['method']);
		$this->assertSame(
			expected: ['app' => 'pipelinq', 'schema' => 'ticket', 'collection' => PortalMessages::COLLECTION],
			actual: $action['attachTo']
		);
		$this->assertSame(expected: 'message', actual: $action['rowField']);
		$this->assertSame(expected: 'clientRef', actual: $action['scopeClaim']);
		$this->assertSame(expected: ['text'], actual: $action['requiredFields']);
		$this->assertSame(expected: 'files', actual: $action['files']['field']);
		$this->assertSame(expected: 5, actual: $action['files']['max']);
		$this->assertNotContains(needle: $action['files']['field'], haystack: $action['fields']);
		$this->assertNotSame(expected: $action['rowField'], actual: $action['files']['field']);
	}//end testTheClientRepliesOnTheirMessageWithFiles()
}//end class
