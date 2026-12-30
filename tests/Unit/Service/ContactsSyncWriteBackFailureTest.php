<?php

/**
 * Unit test for the contacts-sync scenario "Write-back failure does not block save".
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ContactObjectReader;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\ContactVcardWriterService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\Constants;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IAddressBook;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The post-save sync of a client over a Contacts backend that throws.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactVcardService::class)]
#[CoversClass(\OCA\Pipelinq\Service\ContactVcardWriterService::class)]
#[UsesClass(\OCA\Pipelinq\Service\VcardWrite::class)]
class ContactsSyncWriteBackFailureTest extends TestCase {
	/**
	 * A failing Contacts backend is logged at error level with its message and the sync
	 * answers null instead of throwing, so the saved object stays saved and nothing is
	 * stored back on it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-sync-error-handling-v1
	 */
	public function testAThrowingContactsBackendIsLoggedAndTheSyncDoesNotThrow(): void {
		$book = $this->createMock(originalClassName: IAddressBook::class);
		$book->method('isSystemAddressBook')->willReturn(false);
		$book->method('getPermissions')->willReturn(Constants::PERMISSION_ALL);
		$book->method('search')->willReturn([]);
		$book->method('createOrUpdate')->willThrowException(new RuntimeException('Contacts backend is down'));

		$contacts = $this->createMock(originalClassName: IContactsManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->method('getUserAddressBooks')->willReturn([$book]);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Pipelinq: Failed to sync contact to addressbook',
			['exception' => 'Contacts backend is down']
		);

		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('saveObject');

		$resolver = $this->createMock(originalClassName: RegisterResolverService::class);
		$resolver->method('resolve')->willReturn('reg-1');
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('sch-1');

		$reader = $this->createMock(originalClassName: ContactObjectReader::class);
		$reader->method('fetch')->willReturn(['id' => 'client-1', 'name' => 'Acme BV', 'type' => 'organization']);

		$service = new ContactVcardService(
			contactsManager: $contacts,
			writerService: new ContactVcardWriterService(
				contactsManager: $contacts,
				appConfig: $appConfig,
				logger: $logger,
				registerResolver: $resolver,
				objectService: $objectService
			),
			propBuilder: $this->createMock(originalClassName: ContactVcardPropertyBuilder::class),
			logger: $logger,
			objects: $reader,
		);

		$this->assertNull(actual: $service->syncToContacts(objectType: 'client', objectId: 'client-1'));
	}//end testAThrowingContactsBackendIsLoggedAndTheSyncDoesNotThrow()
}//end class
