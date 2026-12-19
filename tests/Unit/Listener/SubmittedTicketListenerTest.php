<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Listener\SubmittedTicketListener;
use OCA\Pipelinq\Service\Support\TicketSenderParties;
use OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes\FakeContainer;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Support/InMemoryListObjectStore.php';

/**
 * A ticket a web form created names the contact and client its reporter already is.
 */
class SubmittedTicketListenerTest extends TestCase {

	private InMemoryListObjectStore $store;

	/**
	 * The listener over the real lookup and an in-memory store; the ticket schema id is 40.
	 */
	private function listener(?LoggerInterface $logger = null): SubmittedTicketListener {
		$this->store = new InMemoryListObjectStore(
			[
				'contact' => [
					['uuid' => 'c-1', 'email' => 'jan@klant.nl', 'client' => 'k-1'],
					['uuid' => 'c-2', 'email' => 'info@klant.nl', 'client' => 'k-2'],
					['uuid' => 'c-3', 'email' => 'info@klant.nl', 'client' => 'k-3'],
				],
			]
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'ticket_schema') ? '40' : $default
		);
		$logger = ($logger ?? $this->createMock(LoggerInterface::class));
		$services = new FakeContainer(services: [TicketSenderParties::class => new TicketSenderParties($this->store, $logger)]);

		return new SubmittedTicketListener($config, $services, $logger);
	}//end listener()

	/**
	 * An entity of a schema.
	 *
	 * @param array<string, mixed> $data The object data.
	 */
	private static function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('ticket-1');
		$entity->setSchema($schema);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	public function testAWebFormTicketFromAKnownSenderNamesItsContactAndClient(): void {
		$event = new ObjectCreatingEvent(self::entity('40', ['title' => 'Login werkt niet', 'reporterEmail' => 'Jan@Klant.nl', 'source' => 'website-support']));

		$this->listener()->handle($event);

		$this->assertSame(['contact' => 'c-1', 'client' => 'k-1'], $event->getModifiedData());
	}

	public function testAWebFormTicketFromAnUnknownSenderStaysUnlinkedAndCreatesNoContact(): void {
		$event = new ObjectCreatingEvent(self::entity('40', ['title' => 'Vraag', 'reporterEmail' => 'nieuw@elders.nl', 'reporterName' => 'Nieuw']));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
		$this->assertSame([], $this->store->writes);
	}

	public function testTwoContactsWithTheSenderAddressLinkNothingAndAreLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$event = new ObjectCreatingEvent(self::entity('40', ['title' => 'Vraag', 'reporterEmail' => 'info@klant.nl']));

		$this->listener($logger)->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}

	public function testAContactOrClientTheTicketAlreadyNamesIsKept(): void {
		$event = new ObjectCreatingEvent(self::entity('40', ['reporterEmail' => 'jan@klant.nl', 'client' => 'k-9']));

		$this->listener()->handle($event);

		$this->assertSame(['contact' => 'c-1'], $event->getModifiedData());
	}

	public function testOnlyNewTicketsWithAReporterAddressAreTouched(): void {
		$other = new ObjectCreatingEvent(self::entity('30', ['reporterEmail' => 'jan@klant.nl']));
		$noReporter = new ObjectCreatingEvent(self::entity('40', ['title' => 'Intern']));
		$created = new ObjectCreatedEvent(self::entity('40', ['reporterEmail' => 'jan@klant.nl']));
		$listener = $this->listener();

		$listener->handle($other);
		$listener->handle($noReporter);
		$listener->handle($created);

		$this->assertSame([], $other->getModifiedData());
		$this->assertSame([], $noReporter->getModifiedData());
		$this->assertSame([], $this->store->reads);
	}

	public function testTheListenerIsRegisteredBeforeTheTicketIsStored(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../../lib/Listener/IntakeListenerRegistrar.php');

		$this->assertMatchesRegularExpression(
			'/registerEventListener\(\s*event: ObjectCreatingEvent::class,\s*listener: SubmittedTicketListener::class\s*\)/',
			$source
		);
	}
}//end class
