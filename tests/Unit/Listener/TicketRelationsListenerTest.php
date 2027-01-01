<?php

/**
 * Tests for TicketRelationsListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TicketRelationsListener;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A ticket keeps what it belongs to as words, never uuids.
 */
class TicketRelationsListenerTest extends TestCase {

	/**
	 * The listener over environments env-zd (org-1), env-other (org-2), anders (org-1), env-broken (throws).
	 *
	 * @return TicketRelationsListener
	 */
	private function listener(): TicketRelationsListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);

		$environments = [
			'env-zd'    => [
				'name'   => 'Zuiddrecht productie',
				'host'   => 'zuiddrecht.conduction.cloud',
				'client' => 'org-1',
				'apps'   => [
					['appId' => 'opencatalogi', 'name' => 'OpenCatalogi', 'installedVersion' => '2.4.0'],
					['appId' => 'dossiq', 'installedVersion' => '1.2.0'],
					// No name and no id: never the app of a ticket without a category.
					['installedVersion' => '9.9.9'],
				],
			],
			'env-other' => ['name' => 'Elders', 'host' => 'elders.example', 'client' => 'org-2'],
			// Found if read, so a relation for anders shows the listener read it.
			'anders'    => ['name' => 'Toevallig', 'host' => 'anders.example', 'client' => 'org-1'],
		];
		$contracts    = [
			'k-sla'      => $this->contract(title: 'SLA Plus 2026', number: 'C-2026-007', counterparty: 'contacts://shillinq/admin/zuiddrecht.vcf'),
			'k-uid'      => $this->contract(title: 'Hosting 2026', number: 'C-2026-008', counterparty: 'zuiddrecht'),
			'k-elders'   => $this->contract(title: 'SLA Elders', number: 'C-2026-009', counterparty: 'contacts://shillinq/admin/elders'),
			'k-nobody'   => ['title' => 'Zonder partij', 'direction' => 'outbound', 'status' => 'active'],
			'k-supplier' => ['title' => 'Schoonmaak 2026', 'direction' => 'inbound', 'status' => 'active', 'counterpartyReference' => 'zuiddrecht'],
			'k-draft'    => ['title' => 'Concept', 'direction' => 'outbound', 'status' => 'draft', 'counterpartyReference' => 'zuiddrecht'],
			'k-ended'    => ['title' => 'Oud', 'direction' => 'outbound', 'status' => 'terminated', 'counterpartyReference' => 'zuiddrecht'],
		];
		$clients      = [
			'org-1' => ['name' => 'Gemeente Zuiddrecht', 'contactsUid' => 'zuiddrecht'],
			'org-2' => ['name' => 'Elders', 'contactsUid' => 'elders'],
		];
		$environments = array_merge($environments, $contracts, $clients);
		$objects      = $this->createStub(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, mixed $options=null) use ($environments): ?ObjectEntity {
				if ($id === 'env-broken') {
					throw new RuntimeException('down');
				}

				// An environment is only found under stackiq's own schema slug.
				if (str_starts_with((string)$id, 'env-') === true && ($options?->schema ?? null) !== 'clientEnvironment') {
					return null;
				}

				if (isset($environments[$id]) === false) {
					return null;
				}

				return $this->entity('stackiq-env', $environments[$id]);
			}
		);

		return new TicketRelationsListener($objects, $config, new NullLogger());
	}//end listener()

	/**
	 * An active customer contract.
	 *
	 * @param string $title        The title.
	 * @param string $number       The contract number.
	 * @param string $counterparty The counterparty's address book reference.
	 *
	 * @return array<string, string>
	 */
	private function contract(string $title, string $number, string $counterparty): array {
		return [
			'title'                 => $title,
			'contractNumber'        => $number,
			'direction'             => 'outbound',
			'status'                => 'active',
			'counterpartyReference' => $counterparty,
		];
	}//end contract()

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
	 * The ticket's app with its version, over the host; no uuid.
	 *
	 * @return void
	 */
	public function testTheAppInTheClientsEnvironmentIsNamed(): void {
		$stored = ['client' => 'org-1', 'category' => 'OpenCatalogi'];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['environment' => 'env-zd'])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(
			[
				'relations' => [['kind' => 'environment', 'title' => 'OpenCatalogi 2.4.0', 'detail' => 'zuiddrecht.conduction.cloud']],
				'appName'   => 'OpenCatalogi 2.4.0',
			],
			$event->getModifiedData()
		);
	}//end testTheAppInTheClientsEnvironmentIsNamed()

	/**
	 * Without the app in its client's environment the card names the category in the organisation's words.
	 *
	 * @return void
	 */
	public function testTheAppNameFallsBackToTheCategory(): void {
		foreach ([
			[['client' => 'org-1', 'environment' => 'env-zd', 'category' => 'dossiq'], 'dossiq 1.2.0'],
			[['client' => 'org-1', 'environment' => 'env-zd', 'category' => 'keepiq'], 'KeepIQ'],
			[['client' => 'org-1', 'environment' => 'env-other', 'category' => 'opencatalogi'], 'OpenCatalogi'],
			[['client' => 'org-1', 'category' => 'werkplek'], 'Werkplek'],
			[['client' => 'org-1', 'category' => 'Iets anders'], 'Iets anders'],
		] as [$ticket, $appName]) {
			$event = new ObjectCreatingEvent($this->entity('40', $ticket));

			$this->listener()->handle($event);

			$this->assertSame($appName, $event->getModifiedData()['appName'], json_encode($ticket));
		}
	}//end testTheAppNameFallsBackToTheCategory()

	/**
	 * A ticket that loses its category loses its app name; one without either writes none.
	 *
	 * @return void
	 */
	public function testTheAppNameGoesWithTheCategory(): void {
		$stored = ['client' => 'org-1', 'category' => 'keepiq', 'appName' => 'KeepIQ', 'relations' => []];
		$event  = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['category' => ''])), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(['appName' => ''], $event->getModifiedData());
	}//end testTheAppNameGoesWithTheCategory()

	/**
	 * An app found by its id, and an unknown app falls back to the environment's name.
	 *
	 * @return void
	 */
	public function testTheAppIdOrTheEnvironmentNameTitlesIt(): void {
		foreach (['dossiq' => 'dossiq 1.2.0', 'Iets anders' => 'Zuiddrecht productie', '' => 'Zuiddrecht productie'] as $category => $title) {
			$event = new ObjectCreatingEvent($this->entity('40', ['client' => 'org-1', 'environment' => 'env-zd', 'category' => $category]));

			$this->listener()->handle($event);

			$this->assertSame($title, $event->getModifiedData()['relations'][0]['title'], "category '{$category}'");
		}
	}//end testTheAppIdOrTheEnvironmentNameTitlesIt()

	/**
	 * Another client's, an unknown or unreadable environment, or no client: no relation.
	 *
	 * @return void
	 */
	public function testOnlyTheTicketsOwnClientsEnvironmentCounts(): void {
		$stored = ['relations' => [['kind' => 'environment', 'title' => 'Oud', 'detail' => 'oud.example']]];
		foreach ([
			['client' => 'org-1', 'environment' => 'env-other'],
			['client' => 'org-1', 'environment' => 'env-gone'],
			['client' => 'org-1', 'environment' => 'env-broken'],
			['environment' => 'env-zd'],
		] as $ticket) {
			$event = new ObjectUpdatingEvent($this->entity('40', array_merge($stored, $ticket)), $this->entity('40', $stored));

			$this->listener()->handle($event);

			$this->assertSame(['relations' => []], $event->getModifiedData(), json_encode($ticket));
		}
	}//end testOnlyTheTicketsOwnClientsEnvironmentCounts()

	/**
	 * Anders and N.v.t. name no environment: nothing is read and no relation is written.
	 *
	 * @return void
	 */
	public function testAndersAndNvtNameNoEnvironment(): void {
		foreach (['anders', 'nvt'] as $escape) {
			$event = new ObjectCreatingEvent($this->entity(schema: '40', data: ['client' => 'org-1', 'environment' => $escape]));

			$this->listener()->handle($event);

			$this->assertSame(expected: [], actual: $event->getModifiedData(), message: $escape);
		}
	}//end testAndersAndNvtNameNoEnvironment()

	/**
	 * The governing customer contract reads as its title over its number, after the environment.
	 *
	 * @return void
	 */
	public function testTheCustomerContractIsTheAgreement(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['client' => 'org-1', 'environment' => 'env-zd', 'category' => 'OpenCatalogi', 'contract' => 'k-sla']));

		$this->listener()->handle($event);

		$this->assertSame(
			[
				['kind' => 'environment', 'title' => 'OpenCatalogi 2.4.0', 'detail' => 'zuiddrecht.conduction.cloud'],
				['kind' => 'agreement', 'title' => 'SLA Plus 2026', 'detail' => 'C-2026-007'],
			],
			$event->getModifiedData()['relations']
		);
	}//end testTheCustomerContractIsTheAgreement()

	/**
	 * A contract whose counterparty is the client's bare contacts UID counts too.
	 *
	 * @return void
	 */
	public function testABareContactsUidNamesTheClient(): void {
		$event = new ObjectCreatingEvent($this->entity(schema: '40', data: ['client' => 'org-1', 'contract' => 'k-uid']));

		$this->listener()->handle($event);

		$this->assertSame(
			expected: [['kind' => 'agreement', 'title' => 'Hosting 2026', 'detail' => 'C-2026-008']],
			actual: $event->getModifiedData()['relations']
		);
	}//end testABareContactsUidNamesTheClient()

	/**
	 * A supplier's, a draft or a terminated contract, an unknown one, or no client: no agreement.
	 * Nor another organisation's contract, or one without a counterparty, or an unknown client.
	 *
	 * @return void
	 */
	public function testOnlyALiveCustomerContractCounts(): void {
		foreach ([
			['client' => 'org-1', 'contract' => 'k-supplier'],
			['client' => 'org-1', 'contract' => 'k-draft'],
			['client' => 'org-1', 'contract' => 'k-ended'],
			['client' => 'org-1', 'contract' => 'k-gone'],
			['client' => 'org-1', 'contract' => 'k-elders'],
			['client' => 'org-1', 'contract' => 'k-nobody'],
			['client' => 'org-2', 'contract' => 'k-sla'],
			['client' => 'org-9', 'contract' => 'k-sla'],
			['contract' => 'k-sla'],
		] as $ticket) {
			$event = new ObjectCreatingEvent($this->entity('40', $ticket));

			$this->listener()->handle($event);

			$this->assertSame([], $event->getModifiedData(), json_encode($ticket));
		}
	}//end testOnlyALiveCustomerContractCounts()

	/**
	 * Nothing is written when the relations hold, for other schemas, or other events.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenNothingChanges(): void {
		$stored = [
			'client'      => 'org-1',
			'environment' => 'env-zd',
			'category'    => 'OpenCatalogi',
			'appName'     => 'OpenCatalogi 2.4.0',
			'relations'   => [['kind' => 'environment', 'title' => 'OpenCatalogi 2.4.0', 'detail' => 'zuiddrecht.conduction.cloud']],
		];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('41', ['client' => 'org-1', 'environment' => 'env-zd'])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingIsWrittenWhenNothingChanges()
}//end class
