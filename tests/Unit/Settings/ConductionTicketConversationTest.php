<?php
/**
 * Example data for board conduction/PtTicket: the open ticket T-2026-0871 of
 * Gemeente Zuiddrecht carries its conversation as portal interactions under
 * it (parentTicket), which is what RequestConversation reads for the ticket's
 * Gesprek. Without parentTicket the messages only reach the inbox.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The conversation under ticket T-2026-0871.
 */
class ConductionTicketConversationTest extends TestCase {

	/**
	 * Support's question stands under T-2026-0871, on the portal, for the
	 * ticket's own client, as RequestConversation filters them. No new row:
	 * the board counts 42 contact moments for Zuiddrecht.
	 *
	 * @return void
	 */
	public function testTicket0871CarriesItsConversation(): void {
		$file = __DIR__.'/../../../lib/Settings/example-sets/conduction.json';
		$set  = json_decode((string)file_get_contents($file), true);
		$this->assertIsArray(actual: $set);
		$rows   = array_column($set['objects'], 'data', 'key');
		$ticket = $rows['cd-ticket-0871'];
		$this->assertSame(expected: 'request', actual: $ticket['ticketType']);

		$messages = array_filter(
			$rows,
			static fn(array $row): bool => ($row['parentTicket'] ?? null) === '{{object:cd-ticket-0871.id}}'
		);
		$this->assertSame(
			expected: ['cd-moment-bericht-0871'],
			actual: array_keys($messages)
		);
		foreach ($messages as $message) {
			$this->assertSame(expected: 'interaction', actual: $message['ticketType']);
			$this->assertSame(expected: 'portal', actual: $message['channel']);
			$this->assertSame(expected: $ticket['client'], actual: $message['client']);
			$this->assertSame(expected: 'outbound', actual: $message['direction']);
		}
	}//end testTicket0871CarriesItsConversation()
}//end class
