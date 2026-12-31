<?php

/**
 * Scenario tests for the contacts-sync write-back: the create path, a failing
 * write-back, the absence of a background pull and the search scope.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-write-back-sync-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ContactImportService;
use OCA\Pipelinq\Service\ContactLinkedUidsService;
use OCA\Pipelinq\Service\ContactObjectReader;
use OCA\Pipelinq\Service\ContactSyncService;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\ContactVcardWriterService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\VcardRevision;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;
use OCP\Constants;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IAddressBook;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The write-back paths of the contacts sync, proven without a Nextcloud.
 */
class ContactsSyncWriteBackScenarioTest extends TestCase {

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The contacts manager mock.
	 *
	 * @var IContactsManager&MockObject
	 */
	private IContactsManager&MockObject $contacts;

	/**
	 * Set up the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger        = $this->createMock(originalClassName: LoggerInterface::class);
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->contacts      = $this->createMock(originalClassName: IContactsManager::class);
		$this->contacts->method('isEnabled')->willReturn(true);
	}//end setUp()

	/**
	 * A writable addressbook mock.
	 *
	 * @return IAddressBook&MockObject
	 */
	private function writableBook(): IAddressBook&MockObject {
		$book = $this->createMock(originalClassName: IAddressBook::class);
		$book->method('isSystemAddressBook')->willReturn(false);
		$book->method('getPermissions')->willReturn(Constants::PERMISSION_ALL);
		$book->method('search')->willReturn([]);

		return $book;
	}//end writableBook()

	/**
	 * The vCard sync service over a stored object, the real builder and writer.
	 *
	 * @param IAddressBook $book   The addressbook the user can write to.
	 * @param array        $object The stored client or contact.
	 *
	 * @return ContactVcardService
	 */
	private function vcardService(IAddressBook $book, array $object): ContactVcardService {
		$this->contacts->method('getUserAddressBooks')->willReturn([$book]);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('sch-1');
		$resolver = $this->createMock(originalClassName: RegisterResolverService::class);
		$resolver->method('resolve')->willReturn('reg-1');

		$reader = $this->createMock(originalClassName: ContactObjectReader::class);
		$reader->method('fetch')->willReturn($object);

		$writer = new ContactVcardWriterService(
			contactsManager: $this->contacts,
			appConfig: $appConfig,
			logger: $this->logger,
			registerResolver: $resolver,
			objectService: $this->objectService,
		);

		return new ContactVcardService(
			contactsManager: $this->contacts,
			writerService: $writer,
			propBuilder: new ContactVcardPropertyBuilder(appConfig: $appConfig, objectService: $this->objectService),
			logger: $this->logger,
			objects: $reader,
		);
	}//end vcardService()

	/**
	 * A new person client is written to the user's addressbook with its FN,
	 * EMAIL and TEL, and the UID the addressbook returns is stored back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-create-new-contact-syncs-to-nextcloud
	 */
	public function testANewClientCreatesAVcardAndStoresItsUid(): void {
		$book = $this->writableBook();
		$book->expects($this->once())->method('createOrUpdate')->with(
			$this->callback(
				callback: static fn (array $props): bool => $props['FN'] === 'Jan Jansen'
					&& $props['EMAIL'] === 'jan@acme.example'
					&& $props['TEL'] === '+31 6 1234 5678'
					&& isset($props['URI']) === false
			)
		)->willReturn(['UID' => 'nc-uid-9']);
		$this->objectService->expects($this->once())->method('saveObject')
			->with(...LegacyObjectArgs::with(method: 'saveObject', expected: [
				'object' => [
					'id' => 'c-1',
					'name' => 'Jan Jansen',
					'type' => 'person',
					'email' => 'jan@acme.example',
					'phone' => '+31 6 1234 5678',
					'contactsUid' => 'nc-uid-9',
				],
				'extend' => [],
				'register' => 'reg-1',
				'schema' => 'sch-1',
				'uuid' => null,
			]));

		$uid = $this->vcardService(
			book: $book,
			object: ['id' => 'c-1', 'name' => 'Jan Jansen', 'type' => 'person', 'email' => 'jan@acme.example', 'phone' => '+31 6 1234 5678']
		)->syncToContacts(objectType: 'client', objectId: 'c-1');

		$this->assertSame(expected: 'nc-uid-9', actual: $uid);
	}//end testANewClientCreatesAVcardAndStoresItsUid()

	/**
	 * A throwing Contacts backend is logged at error level with its message,
	 * the sync answers null instead of throwing, and nothing is stored back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-write-back-failure-does-not-block-save
	 */
	public function testAFailingWriteBackIsLoggedAndDoesNotThrow(): void {
		$book = $this->writableBook();
		$book->method('createOrUpdate')->willThrowException(new RuntimeException('Contacts backend is down'));
		$this->logger->expects($this->once())->method('error')->with(
			'Pipelinq: Failed to sync contact to addressbook',
			['exception' => 'Contacts backend is down']
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$uid = $this->vcardService(
			book: $book,
			object: ['id' => 'c-2', 'name' => 'Piet Pieters', 'type' => 'person']
		)->syncToContacts(objectType: 'client', objectId: 'c-2');

		$this->assertNull(actual: $uid);
	}//end testAFailingWriteBackIsLoggedAndDoesNotThrow()

	/**
	 * No background job and no event listener reads from Nextcloud Contacts:
	 * only the explicit import, search and write-back endpoints reach it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-no-automatic-background-sync
	 */
	public function testNoBackgroundJobPullsFromContacts(): void {
		$root     = dirname(path: __DIR__, levels: 3);
		$syncing  = [];
		$contacts = '/ContactSyncService|ContactVcardService|ContactImportService|IContactsManager|OCP\\\\Contacts/';
		foreach (glob($root.'/lib/BackgroundJob/*.php') as $file) {
			if (preg_match($contacts, (string) file_get_contents($file)) === 1) {
				$syncing[] = basename($file);
			}
		}

		$this->assertSame(expected: [], actual: $syncing, message: 'A background job touches Nextcloud Contacts');

		$info = (string) file_get_contents($root.'/appinfo/info.xml');
		preg_match_all('#<job>([^<]+)</job>#', $info, $jobs);
		$this->assertNotEmpty(actual: $jobs[1]);
		foreach ($jobs[1] as $job) {
			$this->assertDoesNotMatchRegularExpression(pattern: '/Contact(s)?(Sync|Import|Vcard)/i', string: $job);
		}
	}//end testNoBackgroundJobPullsFromContacts()

	/**
	 * A search asks the contacts manager, which answers from the signed-in
	 * user's accessible and shared addressbooks, and returns only what it gave.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-search-results-are-scoped-to-the-current-user
	 */
	public function testSearchReturnsOnlyWhatTheUsersContactsManagerAnswers(): void {
		$this->contacts->expects($this->once())->method('search')
			->with('jan', ['FN', 'EMAIL', 'TEL', 'ORG'], ['limit' => 50])
			->willReturn([
				['UID' => 'own-1', 'FN' => 'Jan Own', 'addressbook-key' => '1'],
				['UID' => 'shared-1', 'FN' => 'Jan Shared', 'addressbook-key' => '7'],
			]);
		$this->contacts->expects($this->never())->method('getUserAddressBooks');
		$linked = $this->createMock(originalClassName: ContactLinkedUidsService::class);
		$linked->method('getLinkedContactsUids')->willReturn([]);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);

		$service = new ContactSyncService(
			contactsManager: $this->contacts,
			contactImportService: $this->createMock(originalClassName: ContactImportService::class),
			contactVcardService: $this->createMock(originalClassName: ContactVcardService::class),
			linkedUidsService: $linked,
			appConfig: $appConfig,
			objectService: $this->objectService,
			revisions: new VcardRevision(),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		$results = $service->searchContacts(query: 'jan');

		$this->assertSame(expected: ['own-1', 'shared-1'], actual: array_column($results, 'uid'));
		$this->assertSame(expected: ['1', '7'], actual: array_column($results, 'addressBookKey'));
	}//end testSearchReturnsOnlyWhatTheUsersContactsManagerAnswers()
}//end class
