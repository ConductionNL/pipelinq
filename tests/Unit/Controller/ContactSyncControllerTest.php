<?php

/**
 * Unit tests for ContactSyncController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\Pipelinq\Controller\ContactSyncController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\ContactDataBuilder;
use OCA\Pipelinq\Service\ContactImportService;
use OCA\Pipelinq\Service\ContactLinkedUidsService;
use OCA\Pipelinq\Service\ContactSyncService;
use OCA\Pipelinq\Service\ContactSyncSettingsService;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\VcardRevision;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * Tests for ContactSyncController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 */
class ContactSyncControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var ContactSyncController
	 */
	private ContactSyncController $controller;

	/**
	 * Mock sync service.
	 *
	 * @var ContactSyncService
	 */
	private ContactSyncService $syncService;

	/**
	 * Mock request.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->syncService = $this->createMock(ContactSyncService::class);
		$userSession = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('test-user');
		$userSession->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createMock(LoggerInterface::class);

		$this->controller = new ContactSyncController($this->request,
			$this->syncService,
			$this->createConfiguredMock(ContactSyncSettingsService::class, ['writesBack' => true]),
			$userSession,
			$l10n,
			$logger,
		);
	}//end setUp()

	/**
	 * Test search returns results.
	 *
	 * @return void
	 */
	public function testSearchReturnsResults(): void {
		$this->request->method('getParam')->willReturn('test query');
		$this->syncService->method('searchContacts')->willReturn([
			['FN' => 'Test User'],
		]);

		$response = $this->controller->search();

		$this->assertSame(200, $response->getStatus());
	}//end testSearchReturnsResults()

	/**
	 * The contact-FIRST create returns 201 with the created object when the
	 * service provisions a contact and saves the client with the resolved
	 * contactsUid.
	 *
	 * @return void
	 */
	public function testCreateReturnsCreatedWithContactsUid(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', 'client', 'client'],
				['object', [], ['name' => 'Acme BV', 'type' => 'organization', 'email' => 'a@b.test']],
			]
		);

		$created = [
			'id' => 'obj-1',
			'name' => 'Acme BV',
			'email' => 'a@b.test',
			'contactsUid' => 'uid-123',
		];
		$this->syncService->expects($this->once())
			->method('createWithContact')
			->with('client', ['name' => 'Acme BV', 'type' => 'organization', 'email' => 'a@b.test'])
			->willReturn($created);

		$response = $this->controller->create();

		$this->assertSame(201, $response->getStatus());
		$data = $response->getData();
		$this->assertTrue($data['success']);
		$this->assertSame('uid-123', $data['object']['contactsUid']);
		$this->assertSame('Acme BV', $data['object']['name']);
	}//end testCreateReturnsCreatedWithContactsUid()

	/**
	 * The create endpoint rejects a missing name with 400 before touching the
	 * service.
	 *
	 * @return void
	 */
	public function testCreateRejectsMissingName(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', 'client', 'client'],
				['object', [], ['type' => 'organization']],
			]
		);

		$this->syncService->expects($this->never())->method('createWithContact');

		$response = $this->controller->create();

		$this->assertSame(400, $response->getStatus());
	}//end testCreateRejectsMissingName()

	/**
	 * The create endpoint rejects an invalid objectType with 400.
	 *
	 * @return void
	 */
	public function testCreateRejectsInvalidObjectType(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', 'client', 'invoice'],
				['object', [], ['name' => 'Acme BV']],
			]
		);

		$this->syncService->expects($this->never())->method('createWithContact');

		$response = $this->controller->create();

		$this->assertSame(400, $response->getStatus());
	}//end testCreateRejectsInvalidObjectType()

	/**
	 * When provisioning fails (e.g. Contacts disabled) the service throws a
	 * RuntimeException and the endpoint surfaces a clean 400 with the message
	 * instead of an opaque 500.
	 *
	 * @return void
	 */
	public function testCreateSurfacesProvisionFailureAs400(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', 'client', 'client'],
				['object', [], ['name' => 'Acme BV']],
			]
		);

		$this->syncService->method('createWithContact')
			->willThrowException(new \RuntimeException('Could not provision the Nextcloud contact'));

		$response = $this->controller->create();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('Could not provision the Nextcloud contact', $response->getData()['error']);
	}//end testCreateSurfacesProvisionFailureAs400()

	/**
	 * Build a controller whose session is anonymous, for the auth-guard tests.
	 *
	 * @return ContactSyncController The controller.
	 */
	private function anonymousController(): ContactSyncController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ContactSyncController($this->createMock(IRequest::class),
			$this->syncService,
			$this->createConfiguredMock(ContactSyncSettingsService::class, ['writesBack' => true]),
			$session,
			$l10n,
			$this->createMock(LoggerInterface::class),
		);
	}//end anonymousController()

	/**
	 * What the CRM privilege middleware answers an anonymous caller before an action runs, with the real check.
	 *
	 * @param string $method The action's method name.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function anonymousRefusal(string $method): JSONResponse {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$check = new CrmPrivilegeCheck($session, $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => true, 'mayAccess' => true]));
		$middleware = new CrmPrivilegeMiddleware(check: $check, l10n: $l10n);
		$controller = $this->anonymousController();
		try {
			$middleware->beforeController($controller, $method);
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, $method, $refused);
		}

		$this->fail(message: $method . '() must be refused before it runs.');
	}//end anonymousRefusal()

	// ------------------------------------------------------------------
	// import — POST /api/contacts-sync/import
	// ------------------------------------------------------------------

	/**
	 * An anonymous import is refused with 401 and never touches the service.
	 *
	 * @return void
	 */
	public function testImportRejectsAnonymousCaller(): void {
		$this->syncService->expects($this->never())->method('importContact');

		$response = $this->anonymousRefusal('import');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testImportRejectsAnonymousCaller()

	/**
	 * A missing uid is a 400 and imports nothing.
	 *
	 * @return void
	 */
	public function testImportRejectsAMissingUid(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['uid', '', ''],
				['addressBookKey', '', 'book-1'],
				['type', 'client', 'client'],
				['clientId', null, null],
			]
		);
		$this->syncService->expects($this->never())->method('importContact');

		$response = $this->controller->import();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Missing uid parameter'], $response->getData());
	}//end testImportRejectsAMissingUid()

	/**
	 * Importing several contacts is one API call per contact: each call hands
	 * exactly one uid to the service, in the order the user picked them.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 *
	 * @return void
	 */
	public function testEachImportCallHandsExactlyOneContactToTheService(): void {
		$uids = ['nc-uid-1', 'nc-uid-2'];
		$this->request->method('getParam')->willReturnCallback(
			function (string $key, $default = null) use (&$uids) {
				if ($key === 'uid') {
					return $uids[0];
				}

				if ($key === 'addressBookKey') {
					return 'book-1';
				}

				return $default;
			}
		);

		$imported = [];
		$this->syncService->expects($this->exactly(count: 2))
			->method('importContact')
			->willReturnCallback(
				function (string $uid) use (&$imported) {
					$imported[] = $uid;
					return ['id' => 'obj-'.$uid, 'contactsUid' => $uid];
				}
			);

		$first = $this->controller->import();
		array_shift($uids);
		$second = $this->controller->import();

		$this->assertSame(expected: ['nc-uid-1', 'nc-uid-2'], actual: $imported);
		$this->assertSame(expected: 'obj-nc-uid-1', actual: $first->getData()['object']['id']);
		$this->assertSame(expected: 'obj-nc-uid-2', actual: $second->getData()['object']['id']);
	}//end testEachImportCallHandsExactlyOneContactToTheService()

	/**
	 * A successful import is 200 with `{success, object}` and forwards the
	 * four request parameters unchanged.
	 *
	 * @return void
	 */
	public function testImportReturnsTheCreatedObjectEnvelope(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['uid', '', 'nc-uid-1'],
				['addressBookKey', '', 'book-1'],
				['type', 'client', 'contact'],
				['clientId', null, 'client-9'],
			]
		);

		$this->syncService->expects($this->once())
			->method('importContact')
			->with('nc-uid-1', 'book-1', 'contact', 'client-9')
			->willReturn(['id' => 'obj-1', 'name' => 'Jan Jansen', 'contactsUid' => 'nc-uid-1']);

		$response = $this->controller->import();
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success', 'object'], array_keys($data));
		$this->assertTrue($data['success']);
		$this->assertSame('obj-1', $data['object']['id']);
		$this->assertSame('nc-uid-1', $data['object']['contactsUid']);
	}//end testImportReturnsTheCreatedObjectEnvelope()

	/**
	 * A service failure is a 500 with a STATIC message; the exception text
	 * must never reach the caller.
	 *
	 * @return void
	 */
	public function testImportMapsAServiceFailureTo500WithoutLeakingDetail(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['uid', '', 'nc-uid-1'],
				['addressBookKey', '', ''],
				['type', 'client', 'client'],
				['clientId', null, null],
			]
		);

		$this->syncService->method('importContact')->willThrowException(
			new \RuntimeException('Pipelinq: app-config "client_schema" is not configured.')
		);

		$response = $this->controller->import();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'An unexpected error occurred'], $response->getData());
		$this->assertStringNotContainsString(
			'client_schema',
			(string)json_encode($response->getData())
		);
	}//end testImportMapsAServiceFailureTo500WithoutLeakingDetail()

	/**
	 * A SPARSE Nextcloud contact — one field beyond the UID — must not emit
	 * empty strings for the fields it does not carry. OpenRegister's
	 * saveObject is PUT-semantic, so a payload carrying `email => ''` blanks
	 * the stored value; only an OMITTED key is safe.
	 *
	 * Run through the REAL ContactSyncService + ContactImportService +
	 * ContactDataBuilder with an ObjectService that captures the payload.
	 *
	 * @return void
	 */
	public function testImportOfASparseContactOmitsRatherThanBlanksTheOtherFields(): void {
		$captured = [];
		$service = $this->realSyncService(
			ncContacts: [['UID' => 'nc-uid-1', 'FN' => 'Jan Jansen']],
			captured: $captured
		);

		$created = $service->importContact(
			uid: 'nc-uid-1',
			addressBookKey: 'book-1',
			type: 'client'
		);

		$this->assertCount(1, $captured, 'the import did not reach saveObject');
		$payload = $captured[0]['object'];

		$this->assertSame('Jan Jansen', $payload['name']);
		$this->assertSame('nc-uid-1', $payload['contactsUid']);
		foreach (['email', 'phone', 'website', 'industry'] as $absent) {
			$this->assertArrayNotHasKey($absent,
				$payload,
				$absent . ' was sent as an empty value and would blank the stored field'
			);
		}

		$this->assertSame('Jan Jansen', $created['name']);
	}//end testImportOfASparseContactOmitsRatherThanBlanksTheOtherFields()

	/**
	 * A RICH Nextcloud contact must survive the import with every mapped field
	 * intact — the counterpart control for the sparse case above, without
	 * which "no empty keys" could not be told apart from "no keys at all".
	 *
	 * @return void
	 */
	public function testImportOfARichContactCarriesEveryMappedField(): void {
		$captured = [];
		$service = $this->realSyncService(
			ncContacts: [
				[
					'UID' => 'nc-uid-2',
					'FN' => 'Acme BV',
					'ORG' => 'Acme BV',
					'EMAIL' => 'info@acme.test',
					'TEL' => '+31612345678',
					'URL' => 'https://acme.test',
				],
			],
			captured: $captured
		);

		$service->importContact(uid: 'nc-uid-2', addressBookKey: 'book-1', type: 'client');

		$payload = $captured[0]['object'];
		$this->assertSame('Acme BV', $payload['name']);
		$this->assertSame('info@acme.test', $payload['email']);
		$this->assertSame('+31612345678', $payload['phone']);
		$this->assertSame('https://acme.test', $payload['website']);
		$this->assertSame('nc-uid-2', $payload['contactsUid']);
	}//end testImportOfARichContactCarriesEveryMappedField()

	/**
	 * Importing the SAME Nextcloud contact twice must not create a second
	 * Pipelinq object. `contactsUid` is the link key and carries no uniqueness
	 * constraint in the register, so a non-idempotent import silently forks
	 * one person into two records that then drift apart.
	 *
	 * @return void
	 */
	public function testImportOfTheSameContactTwiceIsIdempotent(): void {
		$captured = [];
		$service = $this->realSyncService(
			ncContacts: [['UID' => 'nc-uid-1', 'FN' => 'Jan Jansen']],
			captured: $captured
		);

		$service->importContact(uid: 'nc-uid-1', addressBookKey: 'book-1', type: 'client');
		$service->importContact(uid: 'nc-uid-1', addressBookKey: 'book-1', type: 'client');

		$creates = array_filter($captured, static fn (array $call): bool => $call['uuid'] === null);
		$this->assertCount(1, $creates, 'the second import created a duplicate object');
	}//end testImportOfTheSameContactTwiceIsIdempotent()

	// ------------------------------------------------------------------
	// writeBack — POST /api/contacts-sync/write-back
	// ------------------------------------------------------------------

	/**
	 * An anonymous write-back is refused with 401 and syncs nothing.
	 *
	 * @return void
	 */
	public function testWriteBackRejectsAnonymousCaller(): void {
		$this->syncService->expects($this->never())->method('syncToContacts');

		$response = $this->anonymousRefusal('writeBack');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testWriteBackRejectsAnonymousCaller()

	/**
	 * A user who turned write-back off gets a skip, and nothing is written.
	 *
	 * @return void
	 */
	public function testWriteBackIsSkippedForAUserWhoTurnedItOff(): void {
		$userSession = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('test-user');
		$userSession->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$controller = new ContactSyncController($this->request,
			$this->syncService,
			$this->createConfiguredMock(ContactSyncSettingsService::class, ['writesBack' => false]),
			$userSession,
			$l10n,
			$this->createMock(LoggerInterface::class),
		);
		$this->syncService->expects($this->never())->method('syncToContacts');

		$response = $controller->writeBack();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true, 'skipped' => true], $response->getData());
	}//end testWriteBackIsSkippedForAUserWhoTurnedItOff()

	/**
	 * Missing objectType or objectId is a 400 and syncs nothing.
	 *
	 * @return void
	 */
	public function testWriteBackRejectsMissingParameters(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', '', 'client'],
				['objectId', '', ''],
			]
		);
		$this->syncService->expects($this->never())->method('syncToContacts');

		$response = $this->controller->writeBack();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Missing objectType or objectId'], $response->getData());
	}//end testWriteBackRejectsMissingParameters()

	/**
	 * An objectType outside the allowlist is a 400 — the value reaches an
	 * app-config key lookup (`{objectType}_schema`) inside the vCard service,
	 * so an unconstrained value would select an arbitrary schema.
	 *
	 * @return void
	 */
	public function testWriteBackRejectsAnObjectTypeOutsideTheAllowlist(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', '', 'invoice'],
				['objectId', '', 'obj-1'],
			]
		);
		$this->syncService->expects($this->never())->method('syncToContacts');

		$response = $this->controller->writeBack();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'Invalid objectType -- must be client or contact'],
			$response->getData()
		);
	}//end testWriteBackRejectsAnObjectTypeOutsideTheAllowlist()

	/**
	 * A successful write-back is 200 with `{success, contactsUid}` carrying the
	 * uid the vCard write resolved.
	 *
	 * @return void
	 */
	public function testWriteBackReturnsTheResolvedContactsUid(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', '', 'client'],
				['objectId', '', 'obj-1'],
			]
		);

		$this->syncService->expects($this->once())
			->method('syncToContacts')
			->with('client', 'obj-1')
			->willReturn('nc-uid-7');

		$response = $this->controller->writeBack();
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success', 'contactsUid'], array_keys($data));
		$this->assertTrue($data['success']);
		$this->assertSame('nc-uid-7', $data['contactsUid']);
	}//end testWriteBackReturnsTheResolvedContactsUid()

	/**
	 * A service failure is a 500 with a STATIC message.
	 *
	 * @return void
	 */
	public function testWriteBackMapsAServiceFailureTo500WithoutLeakingDetail(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', '', 'client'],
				['objectId', '', 'obj-1'],
			]
		);

		$this->syncService->method('syncToContacts')->willThrowException(
			new \RuntimeException('carddav: addressbook default not writable by test-user')
		);

		$response = $this->controller->writeBack();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'An unexpected error occurred'], $response->getData());
		$this->assertStringNotContainsString(
			'carddav',
			(string)json_encode($response->getData())
		);
	}//end testWriteBackMapsAServiceFailureTo500WithoutLeakingDetail()

	/**
	 * A write-back that resolved NO contact uid must not answer `success:
	 * true`. The service returns null when Contacts is unavailable, when the
	 * object could not be loaded, or when the vCard write failed — three
	 * distinct failures that the caller currently cannot tell from a
	 * completed sync.
	 *
	 * @return void
	 */
	public function testWriteBackDoesNotReportSuccessWhenNothingWasSynced(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['objectType', '', 'client'],
				['objectId', '', 'obj-does-not-exist'],
			]
		);

		$this->syncService->method('syncToContacts')->willReturn(null);

		$response = $this->controller->writeBack();

		$this->assertGreaterThanOrEqual(400, $response->getStatus());
		$this->assertNotTrue($response->getData()['success'] ?? null);
	}//end testWriteBackDoesNotReportSuccessWhenNothingWasSynced()

	/**
	 * Build a REAL ContactSyncService whose import path runs the shipped
	 * ContactImportService + ContactDataBuilder against an ObjectService that
	 * captures every saveObject call.
	 *
	 * @param array<int, array<string, mixed>> $ncContacts The addressbook rows.
	 * @param array<int, array<string, mixed>> $captured Capture sink, by reference.
	 *
	 * @return ContactSyncService The real service.
	 */
	private function realSyncService(array $ncContacts, array &$captured): ContactSyncService {
		$contactsManager = $this->createMock(IContactsManager::class);
		$contactsManager->method('isEnabled')->willReturn(true);
		$contactsManager->method('search')->willReturn($ncContacts);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') {
				$cfg = [
					'register' => 'reg-1',
					'client_schema' => 'schema-client',
					'contact_schema' => 'schema-contact',
				];
				return $cfg[$key] ?? $default;
			}
		);

		$objectService = new class($captured) extends \OCA\OpenRegister\Service\ObjectService {
			/**
			 * @param array<int, array<string, mixed>> $captured Capture sink, by reference.
			 */
			/**
			 * Objects this fake has stored, keyed by uuid.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			private array $stored = [];

			public function __construct(
				private array &$captured,
			) {
			}//end __construct()

			/**
			 * Capture and echo back the saved object.
			 *
			 * Mirrors ObjectService::saveObject() exactly — twelve parameters and
			 * a non-nullable `ObjectEntityInterface` return (ADR-084). PHP checks
			 * signature compatibility at CLASS-LOAD time, so a narrower override
			 * is a fatal before test 1 rather than a test failure.
			 *
			 * @param array<string, mixed> $object The object.
			 * @param array<string, mixed>|null $extend Extend list.
			 * @param string|int|null $register Register.
			 * @param string|int|null $schema Schema.
			 * @param string|null $uuid Uuid.
			 * @param bool $_rbac Unused.
			 * @param bool $_multitenancy Unused.
			 * @param bool $silent Unused.
			 * @param bool $_validation Unused.
			 * @param array<string, mixed>|null $uploadedFiles Unused.
			 * @param IUser|null $currentUser Unused.
			 * @param bool $failIfExists Unused.
			 *
			 * @return ObjectEntityInterface The saved object, wrapped as an entity.
			 */
			public function saveObject(
				array|ObjectEntity $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$silent = $options->policy->silent ?? false;
				$_validation = $options->policy->validation ?? true;
				$uploadedFiles = $options->uploadedFiles;
				$currentUser = $options->actor->currentUser;
				$failIfExists = $options->policy->failIfExists ?? false;
				$_unowned = $options->actor->unowned ?? false;
				$_dedupOverride = $options->policy->dedupOverride ?? false;
				$_owner = $options->actor->owner;
				$this->captured[] = ['object' => $object, 'uuid' => $uuid, 'schema' => (string)$schema];

				$assigned = ($uuid ?? ('obj-' . count($this->captured)));
				// Remember what was stored, so findAll() below can answer the
				// duplicate lookup. A fake whose findAll() always answers []
				// cannot represent 'already imported', which is the whole
				// scenario -- it would pass whether or not the lookup exists.
				$this->stored[$assigned] = $object + ['id' => $assigned];

				$entity = new ObjectEntity();
				$entity->setUuid($assigned);
				$entity->setRegister((string)$register);
				$entity->setSchema((string)$schema);
				$entity->setObject($object);

				return $entity;
			}//end saveObject()

			/**
			 * Answer the stored objects matching a `contactsUid` filter.
			 *
			 * Only that one filter key is honoured, which is all the import
			 * path asks for. Register/schema are read from `filters` exactly as
			 * the real service does, so a caller that puts them at the top
			 * level gets nothing back -- the same silent-empty behaviour the
			 * real ObjectService has.
			 *
			 * @param array<string, mixed> $config The config.
			 * @param bool $_rbac RBAC posture.
			 * @param bool $_multitenancy Tenancy posture.
			 *
			 * @return array<int, mixed> Matching rows.
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$wanted = (string)($config['filters']['contactsUid'] ?? '');
				if ($wanted === '') {
					return [];
				}

				$out = [];
				foreach ($this->stored as $object) {
					if ((string)($object['contactsUid'] ?? '') === $wanted) {
						$out[] = $object;
					}
				}

				return $out;
			}//end findAll()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new ContactSyncService($contactsManager,
			new ContactImportService($appConfig, new ContactDataBuilder(),
				objectService: $objectService,
				registerResolver: new RegisterResolverService(appConfig: $appConfig),
			),
			$this->createMock(ContactVcardService::class),
			$this->createMock(ContactLinkedUidsService::class),
			$appConfig,
			objectService: $objectService,
			revisions: new VcardRevision(),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end realSyncService()

	/**
	 * Golden: every action's unexpected failure logs its own line with the exception, and answers the generic 500.
	 *
	 * @return void
	 */
	public function testEveryUnexpectedFailureLogsItsActionAndAnswers500(): void {
		$failure = new \RuntimeException('directory offline');
		$cases = [
			'status' => [['uid' => 'u-1'], 'cardStatus'],
			'search' => [['q' => 'acme'], 'searchContacts'],
			'import' => [['uid' => 'u-1'], 'importContact'],
			'create' => [['objectType' => 'client', 'object' => ['name' => 'Acme']], 'createWithContact'],
			'writeBack' => [['objectType' => 'client', 'objectId' => 'obj-1'], 'syncToContacts'],
		];
		foreach ($cases as $action => [$params, $serviceMethod]) {
			$request = $this->createMock(IRequest::class);
			$request->method('getParam')->willReturnCallback(
				static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
			);
			$service = $this->createMock(ContactSyncService::class);
			$service->method($serviceMethod)->willThrowException(
				$action === 'create' ? new \LogicException('directory offline') : $failure
			);
			$logged = [];
			$logger = $this->createMock(LoggerInterface::class);
			$logger->method('error')->willReturnCallback(
				static function (string $message, array $context = []) use (&$logged): void {
					$logged[] = [$message, get_class($context['exception']), $context['exception']->getMessage()];
				}
			);
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('test-user');
			$session = $this->createMock(IUserSession::class);
			$session->method('getUser')->willReturn($user);
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnArgument(0);
			$controller = new ContactSyncController($request,
				$service,
				$this->createConfiguredMock(ContactSyncSettingsService::class, ['writesBack' => true]),
				$session,
				$l10n,
				$logger,
			);

			$response = $controller->$action();

			$this->assertSame([500, ['error' => 'An unexpected error occurred']], [$response->getStatus(), $response->getData()], $action);
			$expectedClass = \RuntimeException::class;
			if ($action === 'create') {
				$expectedClass = \LogicException::class;
			}

			$this->assertSame([['ContactSyncController::'.$action.' failed', $expectedClass, 'directory offline']], $logged, $action);
		}
	}//end testEveryUnexpectedFailureLogsItsActionAndAnswers500()
}//end class
