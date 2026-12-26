<?php

/**
 * Tests for TicketFollowerNamesListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TicketFollowerNamesListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A ticket keeps the names of its client's contacts who follow it, never their ids.
 */
class TicketFollowerNamesListenerTest extends TestCase {

	/**
	 * The listener over contacts c-fatima and c-bram (org-1), c-eva (org-2), c-broken (throws).
	 *
	 * @return TicketFollowerNamesListener
	 */
	private function listener(): TicketFollowerNamesListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ([
				'ticket_schema'  => '40',
				'contact_schema' => '12',
				'register'       => '3',
			][$key] ?? $default)
		);

		$contacts = [
			'c-fatima' => ['name' => 'Fatima el Idrissi', 'client' => 'org-1'],
			'c-bram'   => ['name' => 'Bram Kok', 'client' => 'org-1'],
			'c-eva'    => ['name' => 'Eva Smit', 'client' => 'org-2'],
		];
		$objects  = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) use ($contacts): ?ObjectEntity {
				if ($id === 'c-broken') {
					throw new RuntimeException('down');
				}

				if (isset($contacts[$id]) === false) {
					return null;
				}

				return $this->entity('12', $contacts[$id]);
			}
		);

		return new TicketFollowerNamesListener($objects, $config, new NullLogger(), new RegisterResolverService($config));
	}//end listener()

	/**
	 * An object entity of the given schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * The reporter comes first, then the followers, each name once.
	 *
	 * @return void
	 */
	public function testTheReporterAndTheFollowersAreNamed(): void {
		$stored = ['client' => 'org-1', 'contact' => 'c-fatima'];
		$event  = new ObjectUpdatingEvent(
			$this->entity('40', array_merge($stored, ['followers' => ['c-bram', 'c-fatima', 'c-bram']])),
			$this->entity('40', $stored)
		);

		$this->listener()->handle($event);

		$this->assertSame(
			['followerNames' => ['Fatima el Idrissi', 'Bram Kok'], 'reporterName' => 'Fatima el Idrissi'],
			$event->getModifiedData()
		);
	}//end testTheReporterAndTheFollowersAreNamed()

	/**
	 * A contact of another client, an unknown or unreadable contact is left out.
	 *
	 * @return void
	 */
	public function testOnlyContactsOfTheTicketsOwnClientCount(): void {
		$event = new ObjectCreatingEvent(
			$this->entity('40', ['client' => 'org-1', 'followers' => ['c-eva', 'c-gone', 'c-broken', 'c-bram', 7]])
		);
		$event->setModifiedData(['reference' => 'PQ-1']);

		$this->listener()->handle($event);

		$this->assertSame(['reference' => 'PQ-1', 'followerNames' => ['Bram Kok']], $event->getModifiedData());
	}//end testOnlyContactsOfTheTicketsOwnClientCount()

	/**
	 * A ticket without a client names nobody, and a stale list is cleared.
	 *
	 * @return void
	 */
	public function testNoClientNamesNobody(): void {
		$stored = ['contact' => 'c-fatima', 'followerNames' => ['Fatima el Idrissi'], 'reporterName' => 'Fatima el Idrissi'];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'x'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(['followerNames' => [], 'reporterName' => ''], $event->getModifiedData());
	}//end testNoClientNamesNobody()

	/**
	 * Nothing is written when the names hold, for other schemas, or other events.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenNothingChanges(): void {
		$stored = [
			'client'        => 'org-1',
			'contact'       => 'c-fatima',
			'followerNames' => ['Fatima el Idrissi'],
			'reporterName'  => 'Fatima el Idrissi',
		];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('41', ['client' => 'org-1', 'contact' => 'c-fatima'])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingIsWrittenWhenNothingChanges()

	/**
	 * A reporter of another client is not named, also not as reporter.
	 *
	 * @return void
	 */
	public function testAReporterOfAnotherClientIsNotNamed(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['client' => 'org-1', 'contact' => 'c-eva']));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAReporterOfAnotherClientIsNotNamed()

	/**
	 * A ticket seeded with a reporter not on file (no contact) keeps it, on
	 * create and on a later save: the example set's "Gemeld door" survives.
	 *
	 * @return void
	 */
	public function testASeededReporterWithoutContactIsKept(): void {
		$seeded = ['client' => 'org-1', 'reporterName' => 'Team Communicatie'];
		$create = new ObjectCreatingEvent($this->entity('40', $seeded));

		$this->listener()->handle($create);

		$this->assertArrayNotHasKey('reporterName', $create->getModifiedData());
		$this->assertSame(expected: 'team', actual: $create->getModifiedData()['reporterKind']);

		$update = new ObjectUpdatingEvent($this->entity('40', array_merge($seeded, ['title' => 'x'])), $this->entity('40', $seeded));

		$this->listener()->handle($update);

		$saved = array_merge($seeded, $update->getModifiedData());
		$this->assertSame('Team Communicatie', $saved['reporterName']);
		$this->assertSame(expected: 'team', actual: $saved['reporterKind']);
	}//end testASeededReporterWithoutContactIsKept()

	/**
	 * A ticket that holds "team" and then gets a reporting contact drops the
	 * kind, and a ticket without any reporter holds none.
	 *
	 * @return void
	 */
	public function testAReportingContactClearsTheTeamKind(): void {
		$stored = ['client' => 'org-1', 'reporterName' => 'Team Communicatie', 'reporterKind' => 'team'];
		$event  = new ObjectUpdatingEvent(
			$this->entity(schema: '40', data: array_merge($stored, ['contact' => 'c-bram'])),
			$this->entity(schema: '40', data: $stored)
		);

		$this->listener()->handle(event: $event);

		$this->assertSame(expected: 'Bram Kok', actual: $event->getModifiedData()['reporterName']);
		$this->assertSame(expected: '', actual: $event->getModifiedData()['reporterKind']);

		$blank = new ObjectCreatingEvent($this->entity(schema: '40', data: ['client' => 'org-1', 'reporterName' => ' ']));
		$this->listener()->handle(event: $blank);
		$this->assertArrayNotHasKey(key: 'reporterKind', array: $blank->getModifiedData());
	}//end testAReportingContactClearsTheTeamKind()

	/**
	 * With a reporting contact the name is derived, over any value given.
	 *
	 * @return void
	 */
	public function testAContactsNameReplacesAGivenReporter(): void {
		$event = new ObjectCreatingEvent(
			$this->entity('40', ['client' => 'org-1', 'contact' => 'c-bram', 'reporterName' => 'Team Communicatie'])
		);

		$this->listener()->handle($event);

		$this->assertSame('Bram Kok', $event->getModifiedData()['reporterName']);
	}//end testAContactsNameReplacesAGivenReporter()
}//end class
