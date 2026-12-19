<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use OCA\Pipelinq\Service\Support\TicketSenderParties;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/../../Support/InMemoryListObjectStore.php';

/**
 * A ticket sender's address names one contact and its client, or nothing.
 */
class TicketSenderPartiesTest extends TestCase {

	/**
	 * The lookup over a store seeded with these contacts.
	 *
	 * @param array<int, array<string, mixed>> $contacts The contacts.
	 * @param LoggerInterface|null             $logger   The logger.
	 */
	private function parties(array $contacts, ?LoggerInterface $logger = null, ?InMemoryListObjectStore &$store = null): TicketSenderParties {
		$store = new InMemoryListObjectStore(['contact' => $contacts]);

		return new TicketSenderParties($store, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end parties()

	public function testAKnownSenderNamesItsContactAndItsClient(): void {
		$parties = $this->parties([['uuid' => 'c-1', 'email' => 'jan@klant.nl', 'client' => 'k-1']]);

		$this->assertSame(['contact' => 'c-1', 'client' => 'k-1'], $parties->partiesFor(address: ' Jan@Klant.nl '));
	}

	public function testAContactStoredWithCapitalsIsFoundByTheSubmittedSpelling(): void {
		$parties = $this->parties([['uuid' => 'c-1', 'email' => 'Jan@Klant.nl', 'client' => 'k-1']]);

		$this->assertSame(['contact' => 'c-1', 'client' => 'k-1'], $parties->partiesFor(address: 'Jan@Klant.nl'));
	}

	public function testAContactWithoutAClientNamesOnlyTheContact(): void {
		$parties = $this->parties([['uuid' => 'c-1', 'email' => 'jan@klant.nl', 'client' => '']]);

		$this->assertSame(['contact' => 'c-1'], $parties->partiesFor(address: 'jan@klant.nl'));
	}

	public function testAnUnknownSenderNamesNothingAndCreatesNothing(): void {
		$store = null;
		$parties = $this->parties([['uuid' => 'c-1', 'email' => 'piet@klant.nl', 'client' => 'k-1']], null, $store);

		$this->assertSame([], $parties->partiesFor(address: 'jan@klant.nl'));
		$this->assertSame([], $store->writes, 'a support request never creates a contact or a client');
	}

	public function testTwoContactsWithOneAddressNameNothingAndAreLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: a ticket sender matches more than one contact, the ticket is not linked',
			['contacts' => ['c-1', 'c-2']]
		);
		$parties = $this->parties(
			[
				['uuid' => 'c-1', 'email' => 'info@klant.nl', 'client' => 'k-1'],
				['uuid' => 'c-2', 'email' => 'info@klant.nl', 'client' => 'k-2'],
			],
			$logger
		);

		$this->assertSame([], $parties->partiesFor(address: 'info@klant.nl'));
	}

	public function testNoAddressNamesNothing(): void {
		$this->assertSame([], $this->parties([['uuid' => 'c-1', 'email' => '', 'client' => 'k-1']])->partiesFor(address: '  '));
	}
	public function testATicketGetsOnlyThePartiesItDoesNotNameYet(): void {
		$parties = $this->parties([['uuid' => 'c-1', 'email' => 'jan@klant.nl', 'client' => 'k-1']]);

		$this->assertSame(['contact' => 'c-1'], $parties->patchFor(ticket: ['reporterEmail' => 'jan@klant.nl', 'client' => 'k-9']));
		$this->assertSame([], $parties->patchFor(ticket: ['title' => 'Intern']));
	}

	public function testAFailingLookupNeverBlocksTheTicket(): void {
		$store = $this->createMock(SystemObjectStoreInterface::class);
		$store->method('findAll')->willReturn([['email' => 'jan@klant.nl']]);
		$store->method('idOf')->willThrowException(new RuntimeException('broken'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Pipelinq: a submitted ticket could not get its contact or client', ['reason' => 'broken']);

		$this->assertSame([], (new TicketSenderParties($store, $logger))->patchFor(ticket: ['reporterEmail' => 'jan@klant.nl']));
	}
}//end class
