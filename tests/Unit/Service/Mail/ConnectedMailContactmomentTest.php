<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Mail;

use OCA\Pipelinq\Service\Mail\ConnectedMailContactmoment;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A mail connected to a request or complaint is recorded once as its inbound e-mail contactmoment.
 *
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
 */
#[CoversClass(\OCA\Pipelinq\Service\Mail\ConnectedMailContactmoment::class)]
class ConnectedMailContactmomentTest extends TestCase {

	/**
	 * The service over a store that already holds the given rows.
	 *
	 * @param array<int, array<string, mixed>> $existing The rows a lookup finds.
	 * @param array<int, array<string, mixed>> $saved    Collects every save.
	 *
	 * @return ConnectedMailContactmoment
	 */
	private function service(array $existing, array &$saved): ConnectedMailContactmoment {
		$store = $this->createMock(MainRegisterReader::class);
		$store->method('findAll')->willReturnCallback(
			function (string $schemaKey, array $filters) use ($existing): array {
				$this->assertSame('ticket', $schemaKey);
				$this->assertSame(['parentTicket' => 't-1', 'externalKey' => 'mail:7/193654'], $filters);
				return $existing;
			}
		);
		$store->method('save')->willReturnCallback(
			static function (string $schemaKey, array $data) use (&$saved): array {
				$saved[] = $data;
				return array_merge($data, ['id' => 'cm-1']);
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1797934729);

		return new ConnectedMailContactmoment($store, $time);
	}//end service()

	/**
	 * The mail on a request becomes an inbound e-mail contactmoment under it, carrying its client.
	 *
	 * @return void
	 */
	public function testRecordsTheMailOnARequest(): void {
		$saved = [];
		$id    = $this->service(existing: [], saved: $saved)->record(
			ticket: ['id' => 't-1', 'data' => ['ticketType' => 'request', 'title' => 'Beveiligingsmelding', 'client' => 'c-1', 'contact' => '']],
			link: '7/193654',
			mail: ['subject' => 'Beveiligingsmelding', 'sentAt' => '2026-12-22T09:08:00+00:00']
		);

		$this->assertSame('cm-1', $id);
		$this->assertSame(
			[[
				'ticketType'     => 'interaction',
				'channel'        => 'email',
				'direction'      => 'inbound',
				'status'         => 'completed',
				'parentTicket'   => 't-1',
				'title'          => 'Beveiligingsmelding',
				'occurredAt'     => '2026-12-22T09:08:00+00:00',
				'externalKey'    => 'mail:7/193654',
				'externalSystem' => 'mail',
				'client'         => 'c-1',
			]],
			$saved
		);
	}//end testRecordsTheMailOnARequest()

	/**
	 * A mail that was not readable takes the ticket's title and the moment it was connected.
	 *
	 * @return void
	 */
	public function testAnUnreadMailTakesTheTicketTitleAndNow(): void {
		$saved = [];
		$this->service(existing: [], saved: $saved)->record(
			ticket: ['id' => 't-1', 'data' => ['ticketType' => 'complaint', 'title' => 'Klacht over levering']],
			link: '7/193654',
			mail: []
		);

		$this->assertSame('Klacht over levering', $saved[0]['title']);
		$this->assertSame('2026-12-22T10:18:49+00:00', $saved[0]['occurredAt']);
		$this->assertArrayNotHasKey('client', $saved[0]);
	}//end testAnUnreadMailTakesTheTicketTitleAndNow()

	/**
	 * A mail without a subject on a ticket without a title is called 'E-mail'.
	 *
	 * @return void
	 */
	public function testAMailWithoutAnyTitleIsCalledEmail(): void {
		$saved = [];
		$this->service(existing: [], saved: $saved)->record(
			ticket: ['id' => 't-1', 'data' => ['ticketType' => 'complaint']],
			link: '7/193654',
			mail: ['subject' => '  ']
		);

		$this->assertSame('E-mail', $saved[0]['title']);
	}//end testAMailWithoutAnyTitleIsCalledEmail()

	/**
	 * The same mail connected twice, a lead, a contactmoment and a ticket without id record nothing.
	 *
	 * @return void
	 */
	public function testRecordsNothingTwiceOrOnAnotherKind(): void {
		$saved   = [];
		$service = $this->service(existing: [['id' => 'cm-0']], saved: $saved);
		$this->assertNull($service->record(ticket: ['id' => 't-1', 'data' => ['ticketType' => 'request']], link: '7/193654', mail: []));

		$service = $this->service(existing: [], saved: $saved);
		foreach ([['id' => 't-1', 'data' => ['title' => 'A lead']], ['id' => 't-1', 'data' => ['ticketType' => 'interaction']], ['id' => '', 'data' => ['ticketType' => 'request']]] as $ticket) {
			$this->assertNull($service->record(ticket: $ticket, link: '7/193654', mail: []));
		}

		$this->assertSame([], $saved);
	}//end testRecordsNothingTwiceOrOnAnotherKind()
}//end class
