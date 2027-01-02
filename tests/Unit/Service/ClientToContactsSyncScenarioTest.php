<?php

/**
 * Scenario test: syncing a Pipelinq client to Nextcloud Contacts end to end.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\ContactObjectReader;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\ContactVcardWriterService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\Constants;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IAddressBook;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Client -> vCard sync through the real property builder and writer.
 *
 *
 * @spec openspec/specs/client-management/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactVcardService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ContactVcardPropertyBuilder::class)]
#[UsesClass(\OCA\Pipelinq\Service\ContactVcardWriterService::class)]
#[UsesClass(\OCA\Pipelinq\Service\VcardWrite::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ClientToContactsSyncScenarioTest extends TestCase {
	/**
	 * The object service: every saveObject call's arguments land here.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Arguments of every saveObject call.
	 *
	 * @var array<int, array<int|string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Set up the object service spy.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (mixed ...$args): ObjectEntityInterface {
				$this->saved[] = $args;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
	}//end setUp()

	/**
	 * Build the sync service with real builder + writer over one addressbook.
	 *
	 * @param IAddressBook $book The user's single addressbook.
	 * @param array $client The object the reader returns.
	 * @param string $type The object type the reader is asked for.
	 * @param string $id The object id the reader is asked for.
	 *
	 * @return ContactVcardService
	 */
	private function service(IAddressBook $book, array $client, string $type='client', string $id='client-1'): ContactVcardService {
		$contacts = $this->createMock(IContactsManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->method('getUserAddressBooks')->willReturn([$book]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('sch-1');

		$resolver = $this->createMock(RegisterResolverService::class);
		$resolver->method('resolve')->willReturn('reg-1');

		$logger = $this->createMock(LoggerInterface::class);

		$reader = $this->createMock(ContactObjectReader::class);
		$reader->method('fetch')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([$type, $id], array_slice($args, 0, count([$type, $id]))) ?? $client));

		$writer = new ContactVcardWriterService(
			$contacts,
			$appConfig,
			$logger,
			$resolver,
			objectService: $this->objectService,
		);
		$builder = new ContactVcardPropertyBuilder($appConfig, $this->objectService);

		return new ContactVcardService($contacts, $writer, $builder, $logger, $reader);
	}//end service()

	/**
	 * A writable, non-system addressbook whose UID search returns $hits.
	 *
	 * @param array $hits The UID search result.
	 *
	 * @return IAddressBook&MockObject
	 */
	private function book(array $hits = []): IAddressBook&MockObject {
		$book = $this->createMock(IAddressBook::class);
		$book->method('isSystemAddressBook')->willReturn(false);
		$book->method('getPermissions')->willReturn(Constants::PERMISSION_ALL);
		$book->method('search')->willReturn($hits);
		return $book;
	}//end book()

	/**
	 * Whether any value nested in $haystack is an array carrying contactsUid = $uid.
	 *
	 * @param mixed $haystack The saveObject arguments.
	 * @param string $uid The expected UID.
	 *
	 * @return bool
	 */
	private function carriesUid(mixed $haystack, string $uid): bool {
		if (is_array($haystack) === false) {
			return false;
		}

		if (($haystack['contactsUid'] ?? null) === $uid) {
			return true;
		}

		foreach ($haystack as $value) {
			if ($this->carriesUid($value, $uid) === true) {
				return true;
			}
		}

		return false;
	}//end carriesUid()

	/**
	 * Flatten vCard property values (scalars or typed entry lists) to strings.
	 *
	 * @param mixed $value A property value.
	 *
	 * @return string
	 */
	private function flat(mixed $value): string {
		if (is_array($value) === true) {
			return implode(' ', array_map(fn ($v): string => $this->flat($v), $value));
		}

		return (string)$value;
	}//end flat()

	/**
	 * Scenario "Create Nextcloud contact from client": FN/EMAIL/TEL go to
	 * IAddressBook::createOrUpdate() and the returned UID is stored on the client.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public function testClientSyncCreatesVcardAndStoresUidOnClient(): void {
		$client = [
			'id' => 'client-1',
			'name' => 'Gemeente Utrecht',
			'type' => 'organization',
			'email' => 'info@utrecht.nl',
			'phone' => '+31 30 286 0000',
		];

		$sent = null;
		$book = $this->book();
		$book->expects($this->once())->method('createOrUpdate')->willReturnCallback(
			function (array $properties) use (&$sent): array {
				$sent = $properties;
				return ['UID' => 'vcard-utrecht'];
			}
		);

		$uid = $this->service($book, $client)->syncToContacts('client', 'client-1');

		$this->assertSame('vcard-utrecht', $uid);
		$this->assertSame('Gemeente Utrecht', $sent['FN']);
		$this->assertStringContainsString('info@utrecht.nl', $this->flat($sent['EMAIL'] ?? null));
		$this->assertStringContainsString('+31 30 286 0000', $this->flat($sent['TEL'] ?? null));
		$this->assertArrayNotHasKey('UID', $sent, 'an unlinked client must create a new card');
		$this->assertCount(1, $this->saved);
		$this->assertTrue($this->carriesUid($this->saved[0], 'vcard-utrecht'), 'the vCard UID must be stored on the client');
	}//end testClientSyncCreatesVcardAndStoresUidOnClient()

	/**
	 * Scenario "Create new contact syncs to Nextcloud", the contact half: a new
	 * contact person gets a card with FN, EMAIL, TEL, ROLE and its client's name
	 * as ORG, and the card's UID is stored back on the contact.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-create-new-contact-syncs-to-nextcloud
	 */
	public function testNewContactSyncCreatesVcardWithRoleAndOrgAndStoresUid(): void {
		$client = new ObjectEntity();
		$client->setUuid('client-uuid-1');
		$client->setObject(['name' => 'Acme BV']);
		$this->objectService->method('find')->willReturn($client);

		$contact = [
			'id' => 'contact-1',
			'name' => 'Jan Jansen',
			'email' => 'jan@acme.example',
			'phone' => '+31612345678',
			'role' => 'Inkoper',
			'client' => 'client-uuid-1',
		];

		$sent = null;
		$book = $this->book();
		$book->expects($this->once())->method('createOrUpdate')->willReturnCallback(
			function (array $properties) use (&$sent): array {
				$sent = $properties;
				return ['UID' => 'vcard-jan'];
			}
		);

		$uid = $this->service($book, $contact, 'contact', 'contact-1')->syncToContacts('contact', 'contact-1');

		$this->assertSame('vcard-jan', $uid);
		$this->assertSame('Jan Jansen', $sent['FN']);
		$this->assertStringContainsString('jan@acme.example', $this->flat($sent['EMAIL'] ?? null));
		$this->assertStringContainsString('+31612345678', $this->flat($sent['TEL'] ?? null));
		$this->assertSame('Inkoper', $sent['ROLE']);
		$this->assertSame('Acme BV', $sent['ORG']);
		$this->assertArrayNotHasKey('UID', $sent, 'an unlinked contact must create a new card');
		$this->assertCount(1, $this->saved);
		$this->assertTrue($this->carriesUid($this->saved[0], 'vcard-jan'), 'the vCard UID must be stored on the contact');
	}//end testNewContactSyncCreatesVcardWithRoleAndOrgAndStoresUid()

	/**
	 * Same scenario, "subsequent updates propagate": a client already linked
	 * updates its own card (UID + URI) and is not re-saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public function testLinkedClientUpdatePropagatesToItsCard(): void {
		$client = [
			'id' => 'client-1',
			'name' => 'Gemeente Utrecht',
			'type' => 'organization',
			'email' => 'post@utrecht.nl',
			'phone' => '+31 30 286 0000',
			'contactsUid' => 'vcard-utrecht',
		];

		$sent = null;
		$book = $this->book([['UID' => 'vcard-utrecht', 'URI' => 'vcard-utrecht.vcf']]);
		$book->expects($this->once())->method('createOrUpdate')->willReturnCallback(
			function (array $properties) use (&$sent): array {
				$sent = $properties;
				return ['UID' => 'vcard-utrecht'];
			}
		);

		$uid = $this->service($book, $client)->syncToContacts('client', 'client-1');

		$this->assertSame('vcard-utrecht', $uid);
		$this->assertSame('vcard-utrecht', $sent['UID']);
		$this->assertSame('vcard-utrecht.vcf', $sent['URI']);
		$this->assertStringContainsString('post@utrecht.nl', $this->flat($sent['EMAIL'] ?? null));
		$this->assertSame([], $this->saved, 'a linked client is not re-saved');
	}//end testLinkedClientUpdatePropagatesToItsCard()
}//end class
