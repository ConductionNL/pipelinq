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

		foreach (['assignee', 'notes', 'transcript', 'recording_url', 'handoverNote', 'channelMetadata'] as $internal) {
			$this->assertNotContains(needle: $internal, haystack: $collection['fields']);
		}

		// Every field the inbox maps is one the client may read.
		foreach (array_merge(array_values($collection['messageFields']), ['portalSender', 'portalAbout', 'portalAboutLink', 'portalTab']) as $field) {
			$this->assertContains(needle: $field, haystack: $collection['fields']);
		}
	}//end testTheInboxReadsTheInteractionsPortalFieldsOnly()
}//end class
