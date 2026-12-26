<?php

/**
 * Unit tests for PosCustomerLinkService.
 *
 * Covers the substring-match search logic, the doNotContact privacy flag
 * enforcement on consent sync, the on-account-requires-customer invariant,
 * the admin-config readers (search fields / history depth / sync toggle /
 * require-customer-for-on-account) and the history depth / status filter
 * scrubber. The OR ObjectService is mocked so the tests stay isolated.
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
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\PosCustomerLinkService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for PosCustomerLinkService.
 */
class PosCustomerLinkServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var PosCustomerLinkService
	 */
	private PosCustomerLinkService $service;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig&\PHPUnit\Framework\MockObject\MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock OR ObjectService.
	 *
	 * @var ObjectServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new PosCustomerLinkService(
			appConfig: $this->appConfig,
			logger: $logger,
			objectService: $this->objectService,
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
		);

	}//end setUp()

	/**
	 * Wrap a row in the entity `find()` / `saveObject()` now return (ADR-084).
	 *
	 * @param array<string, mixed> $row The object data.
	 *
	 * @return ObjectEntityInterface The entity carrying the row.
	 */
	private static function entity(array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['id'] ?? ''));
		$entity->setObject($row);

		return $entity;

	}//end entity()

	/**
	 * Default-config app config reads: register, contact_schema,
	 * posTransaction_schema all populated; admin keys at defaults.
	 *
	 * @return void
	 */
	private function stubAppConfig(array $overrides = []): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') use ($overrides) {
					$values = $overrides + [
						'register' => 'reg-1',
						'contact_schema' => 'contact',
						'posTransaction_schema' => 'posTransaction',
						'customerSearchFields' => 'name,email,phone',
						'customerHistoryDepth' => '10',
						'enablePipelinqSync' => 'true',
						'requireCustomerForOnAccount' => 'true',
					];

					return $values[$key] ?? $default;
				}
			);

	}//end stubAppConfig()

	/**
	 * SearchCustomers rejects queries shorter than 2 characters.
	 *
	 * @return void
	 */
	public function testSearchRejectsShortQuery(): void {
		$this->stubAppConfig();

		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->searchCustomers(query: 'a');

	}//end testSearchRejectsShortQuery()

	/**
	 * SearchCustomers performs a case-insensitive substring match across the
	 * enabled search fields and returns decorated rows.
	 *
	 * @return void
	 */
	public function testSearchMatchesAcrossEnabledFields(): void {
		$this->stubAppConfig();
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'c1', 'name' => 'Maria García',  'email' => 'maria@example.nl', 'phone' => '+31 6 1234 5678'],
				['id' => 'c2', 'name' => 'Henk de Vries', 'email' => 'henk@example.nl',  'phone' => '+31 6 8765 4321'],
				['id' => 'c3', 'name' => 'Lisa van Loon', 'email' => 'lisa@example.nl',  'phone' => '+31 6 1111 2222'],
			]
		);

		$results = $this->service->searchCustomers(query: 'maria');

		$this->assertCount(expectedCount: 1, haystack: $results);
		$this->assertSame(expected: 'c1', actual: $results[0]['id']);
		$this->assertSame(expected: 'Maria García', actual: $results[0]['name']);
		$this->assertFalse(condition: $results[0]['doNotContact']);

	}//end testSearchMatchesAcrossEnabledFields()

	/**
	 * SearchCustomers decorates contacts with the doNotContact badge so the
	 * lookup modal can surface the privacy flag (REQ-PCL-007).
	 *
	 * @return void
	 */
	public function testSearchSurfacesDoNotContactFlag(): void {
		$this->stubAppConfig();
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'c1', 'name' => 'Anonymous AB', 'email' => 'a@b.c', 'doNotContact' => true],
			]
		);

		$results = $this->service->searchCustomers(query: 'anon');

		$this->assertTrue(condition: $results[0]['doNotContact']);
		$this->assertSame(expected: 'Niet benaderen', actual: $results[0]['doNotContactBadge']);

	}//end testSearchSurfacesDoNotContactFlag()

	/**
	 * A contact row has every field in order, its id from @self when it has no id or uuid, and its defaults.
	 *
	 * @return void
	 */
	public function testSearchRowsHaveTheirShapeAndSelfId(): void {
		$this->stubAppConfig();
		$this->objectService->method('findAll')->willReturn(
			[
				['@self' => ['id' => 's-1'], 'name' => 'Anna', 'marketingConsent' => 1],
			]
		);

		$results = $this->service->searchCustomers(query: 'anna');

		$this->assertSame(
			expected: [
				'id' => 's-1',
				'name' => 'Anna',
				'email' => '',
				'phone' => '',
				'role' => '',
				'client' => '',
				'contactsUid' => '',
				'marketingConsent' => true,
				'doNotContact' => false,
				'doNotContactBadge' => '',
			],
			actual: $results[0]
		);
	}//end testSearchRowsHaveTheirShapeAndSelfId()

	/**
	 * AssertOnAccountHasCustomer raises when on-account is set without a customer.
	 *
	 * @return void
	 */
	public function testOnAccountRequiresCustomer(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/op rekening/');

		$this->service->assertOnAccountHasCustomer(
			transaction: [
				'tenderType' => 'onAccount',
				'customer' => '',
			]
		);

	}//end testOnAccountRequiresCustomer()

	/**
	 * AssertOnAccountHasCustomer respects the admin toggle: when
	 * requireCustomerForOnAccount is 'false', missing customer is allowed.
	 *
	 * @return void
	 */
	public function testOnAccountInvariantDisabledByAdminToggle(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					if ($key === 'requireCustomerForOnAccount') {
						return 'false';
					}

					return $default;
				}
			);

		// Should NOT throw.
		$this->service->assertOnAccountHasCustomer(
			transaction: [
				'tenderType' => 'onAccount',
				'customer' => '',
			]
		);

		$this->addToAssertionCount(count: 1);

	}//end testOnAccountInvariantDisabledByAdminToggle()

	/**
	 * AssertOnAccountHasCustomer is a no-op when the customer is set or the
	 * tender is not on-account.
	 *
	 * @return void
	 */
	public function testOnAccountWithCustomerPasses(): void {
		$this->service->assertOnAccountHasCustomer(
			transaction: [
				'tenderType' => 'onAccount',
				'customer' => 'c-uuid',
			]
		);

		$this->service->assertOnAccountHasCustomer(
			transaction: [
				'tenderType' => 'cash',
				'customer' => '',
			]
		);

		$this->addToAssertionCount(count: 2);

	}//end testOnAccountWithCustomerPasses()

	/**
	 * SyncConsent returns 'skipped' (and does not write) when the contact
	 * carries the doNotContact flag (REQ-PCL-007 Scenario 2).
	 *
	 * @return void
	 */
	public function testSyncConsentSkippedForDoNotContact(): void {
		$this->stubAppConfig();
		$this->objectService->expects($this->never())->method('saveObject');

		$status = $this->service->syncConsent(
			contact: [
				'id' => 'c1',
				'doNotContact' => true,
			],
			consent: true
		);

		$this->assertSame(expected: 'skipped', actual: $status);

	}//end testSyncConsentSkippedForDoNotContact()

	/**
	 * SyncConsent writes the consent to the contact via OR ObjectService and
	 * returns 'success' on a clean write.
	 *
	 * @return void
	 */
	public function testSyncConsentWritesContact(): void {
		$this->stubAppConfig();

		// syncConsent() re-reads the STORED contact before writing, because the
		// array it is handed is decorateContact()'s ten-key projection and
		// saveObject() is PUT-semantic — writing the projection back nulled
		// every stored field it does not carry. So the read has to be stubbed,
		// and the write is asserted to carry a field only the stored record has.
		$this->objectService->method('find')->willReturn(
			self::entity(
				[
					'id' => 'c1',
					'name' => 'Maria',
					'doNotContact' => false,
					'vatNumber' => 'NL001234567B01',
				]
			)
		);

		$written = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				function (array $object, ...$rest) use (&$written) {
					$rest = array_slice(LegacyObjectArgs::positional(method: 'saveObject', args: [$object, ...$rest]), 1);
					$written = $object;
					return self::entity(['id' => 'c1', 'marketingConsent' => true]);
				}
			);

		$status = $this->service->syncConsent(
			contact: [
				'id' => 'c1',
				'name' => 'Maria',
				'doNotContact' => false,
			],
			consent: true
		);

		$this->assertSame(expected: 'success', actual: $status);
		$this->assertTrue(condition: $written['marketingConsent']);
		$this->assertSame(
			expected: 'NL001234567B01',
			actual: ($written['vatNumber'] ?? null),
			message: 'the write must carry stored fields the projection does not'
		);

	}//end testSyncConsentWritesContact()

	/**
	 * SyncConsent catches OR throwables and returns 'failed' (POS write is
	 * authoritative; the contact-side error must never block the POS save).
	 *
	 * @return void
	 */
	public function testSyncConsentReturnsFailedOnError(): void {
		$this->stubAppConfig();
		$this->objectService->method('saveObject')->willThrowException(new \RuntimeException('boom'));

		$status = $this->service->syncConsent(
			contact: [
				'id' => 'c1',
				'doNotContact' => false,
			],
			consent: true
		);

		$this->assertSame(expected: 'failed', actual: $status);

	}//end testSyncConsentReturnsFailedOnError()

	/**
	 * GetCustomer raises a 404 when the contact does not exist.
	 *
	 * @return void
	 */
	public function testGetCustomerNotFoundRaises404(): void {
		$this->stubAppConfig();
		$this->objectService->method('find')->willReturn(null);

		$this->expectException(exception: OCSNotFoundException::class);
		$this->service->getCustomer(contactUuid: 'missing-uuid');

	}//end testGetCustomerNotFoundRaises404()

	/**
	 * EnabledSearchFields defaults to the full set when the config string is
	 * empty or invalid.
	 *
	 * @return void
	 */
	public function testEnabledSearchFieldsDefaultsToAll(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					if ($key === 'customerSearchFields') {
						return '';
					}

					return $default;
				}
			);

		$fields = $this->service->enabledSearchFields();

		$this->assertSame(expected: ['name', 'email', 'phone'], actual: $fields);

	}//end testEnabledSearchFieldsDefaultsToAll()

	/**
	 * EnabledSearchFields filters out unknown values and respects the admin
	 * subset.
	 *
	 * @return void
	 */
	public function testEnabledSearchFieldsFiltersUnknownValues(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					if ($key === 'customerSearchFields') {
						return 'email,bogus,phone';
					}

					return $default;
				}
			);

		$fields = $this->service->enabledSearchFields();

		$this->assertSame(expected: ['email', 'phone'], actual: $fields);

	}//end testEnabledSearchFieldsFiltersUnknownValues()

	/**
	 * HistoryDepth defaults to 10 on empty / non-numeric values and caps at 50.
	 *
	 * @return void
	 */
	public function testHistoryDepthBounds(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					if ($key === 'customerHistoryDepth') {
						return '999';
					}

					return $default;
				}
			);

		$this->assertSame(expected: 50, actual: $this->service->historyDepth());

	}//end testHistoryDepthBounds()

	/**
	 * An admin history depth of 20 makes a lookup that names no limit return
	 * twenty sales instead of the default ten.
	 *
	 * @return void
	 */
	public function testAnAdminHistoryDepthOfTwentyReturnsTwentySales(): void {
		$this->stubAppConfig(overrides: ['customerHistoryDepth' => '20']);
		$rows = [];
		for ($i = 1; $i <= 25; $i++) {
			$rows[] = ['id' => 't' . $i, 'status' => 'settled', 'confirmedAt' => sprintf('2026-05-%02dT10:00:00Z', $i), 'total' => $i];
		}

		$this->objectService->method('findAll')->willReturn($rows);

		$history = $this->service->getCustomerHistory(contactUuid: 'c1', limit: 0);

		$this->assertCount(expectedCount: 20, haystack: $history);
		// The newest sale leads, the twenty-first newest is cut off.
		$this->assertSame(expected: 't25', actual: $history[0]['id']);
		$this->assertSame(expected: 't6', actual: $history[19]['id']);

	}//end testAnAdminHistoryDepthOfTwentyReturnsTwentySales()

	/**
	 * With the email field unchecked a lookup matches the name and the phone
	 * number, and an address typed in finds nothing.
	 *
	 * @return void
	 */
	public function testALookupIgnoresTheEmailWhenTheAdminUnchecksIt(): void {
		$this->stubAppConfig(overrides: ['customerSearchFields' => 'name,phone']);
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 'c1', 'name' => 'Maria García', 'email' => 'maria@example.nl', 'phone' => '+31 6 1234 5678'],
				['id' => 'c2', 'name' => 'Henk de Vries', 'email' => 'henk@example.nl', 'phone' => '+31 6 8765 4321'],
			]
		);

		$this->assertSame(expected: [], actual: $this->service->searchCustomers(query: 'henk@example'));

		$byName = $this->service->searchCustomers(query: 'henk');
		$this->assertSame(expected: ['c2'], actual: array_column($byName, 'id'));

		$byPhone = $this->service->searchCustomers(query: '8765');
		$this->assertSame(expected: ['c2'], actual: array_column($byPhone, 'id'));

	}//end testALookupIgnoresTheEmailWhenTheAdminUnchecksIt()

	/**
	 * IsSyncEnabled defaults to true; 'false' string disables.
	 *
	 * @return void
	 */
	public function testSyncEnabledTogglesOnFalseString(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					if ($key === 'enablePipelinqSync') {
						return 'false';
					}

					return $default;
				}
			);

		$this->assertFalse(condition: $this->service->isSyncEnabled());

	}//end testSyncEnabledTogglesOnFalseString()

	/**
	 * RequiresCustomerForOnAccount defaults to true.
	 *
	 * @return void
	 */
	public function testRequiresCustomerForOnAccountDefault(): void {
		$this->appConfig->method('getValueString')->willReturnArgument(2);

		$this->assertTrue(condition: $this->service->requiresCustomerForOnAccount());

	}//end testRequiresCustomerForOnAccountDefault()

	/**
	 * GetCustomerHistory excludes drafts / parked carts and sorts descending
	 * by createdAt (most recent first).
	 *
	 * @return void
	 */
	public function testGetCustomerHistoryFiltersDraftsAndSorts(): void {
		$this->stubAppConfig();
		$this->objectService->method('findAll')->willReturn(
			[
				['id' => 't1', 'status' => 'confirmed', 'confirmedAt' => '2026-05-01T10:00:00Z', 'total' => 10],
				['id' => 't2', 'status' => 'draft',     'confirmedAt' => '2026-05-02T10:00:00Z', 'total' => 99],
				['id' => 't3', 'status' => 'settled',   'confirmedAt' => '2026-05-03T10:00:00Z', 'total' => 30],
				['id' => 't4', 'status' => 'parked',    'confirmedAt' => '2026-05-04T10:00:00Z', 'total' => 55],
				['id' => 't5', 'status' => 'refunded',  'confirmedAt' => '2026-05-02T10:00:00Z', 'total' => 20],
			]
		);

		$history = $this->service->getCustomerHistory(contactUuid: 'c1', limit: 10);

		$this->assertCount(expectedCount: 3, haystack: $history);
		// DESC by createdAt: t3 (2026-05-03) > t5 (2026-05-02) > t1 (2026-05-01).
		$this->assertSame(expected: 't3', actual: $history[0]['id']);
		$this->assertSame(expected: 't5', actual: $history[1]['id']);
		$this->assertSame(expected: 't1', actual: $history[2]['id']);

	}//end testGetCustomerHistoryFiltersDraftsAndSorts()

	/**
	 * The history counts each sale's lines as its items; no stored count is read.
	 *
	 * @return void
	 */
	public function testGetCustomerHistoryCountsTheSalesLines(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => [
				'register' => 'reg-1',
				'posTransaction_schema' => 'posTransaction',
				'posTransactionLine_schema' => 'posTransactionLine',
			][$key] ?? $default
		);
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $config): array {
				$filters = $config['filters'];
				if ($filters['schema'] === 'posTransactionLine') {
					$lines = ['t1' => [['id' => 'l1']], 't3' => [['id' => 'l2'], ['id' => 'l3']]];
					return $lines[$filters['transaction']] ?? [];
				}

				return [
					['id' => 't1', 'status' => 'settled', 'confirmedAt' => '2026-09-12T10:00:00Z', 'itemCount' => 9],
					['id' => 't3', 'status' => 'settled', 'confirmedAt' => '2026-03-03T10:00:00Z'],
				];
			}
		);

		$history = $this->service->getCustomerHistory(contactUuid: 'c1', limit: 10);

		$this->assertSame(expected: [1, 2], actual: array_column($history, 'itemCount'));

	}//end testGetCustomerHistoryCountsTheSalesLines()

	/**
	 * DetachCustomer refuses to mutate a closed (settled / confirmed) transaction.
	 *
	 * @return void
	 */
	public function testDetachRefusesClosedTransaction(): void {
		$this->stubAppConfig();
		$this->objectService->method('find')->willReturn(self::entity(['id' => 't1', 'status' => 'settled']));

		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->detachCustomer(transactionId: 't1');

	}//end testDetachRefusesClosedTransaction()

	/**
	 * AttachCustomer refuses to attach when the transaction is no longer mutable.
	 *
	 * @return void
	 */
	public function testAttachRefusesClosedTransaction(): void {
		$this->stubAppConfig();
		// `find()` is invoked with named arguments, so the callback must accept
		// the CONTRACT's parameter order — a `(string $id, string $register)`
		// callback receives `$_extend` (an array) in slot 2 and TypeErrors,
		// which the service's `catch (Throwable)` then hides as a 404.
		$this->objectService->method('find')->willReturnCallback(
			static function (int|string $id) {
				if ($id === 'c1') {
					return self::entity(['id' => 'c1', 'name' => 'Maria', 'doNotContact' => false]);
				}

				return self::entity(['id' => 't1', 'status' => 'settled']);
			}
		);

		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->attachCustomer(transactionId: 't1', contactUuid: 'c1');

	}//end testAttachRefusesClosedTransaction()

	/**
	 * AttachCustomer writes customer + marketingConsent + consentSyncStatus
	 * on a draft transaction.
	 *
	 * @return void
	 */
	public function testAttachWritesCustomerAndConsent(): void {
		$this->stubAppConfig();
		$this->objectService->method('find')->willReturnCallback(
			static function (int|string $id) {
				if ($id === 'c1') {
					return self::entity(['id' => 'c1', 'name' => 'Maria', 'doNotContact' => false]);
				}

				return self::entity(['id' => 't1', 'status' => 'draft']);
			}
		);
		$this->objectService->expects($this->atLeastOnce())
			->method('saveObject')
			->willReturnCallback(
				static function (array $object) {
					return self::entity($object);
				}
			);

		$saved = $this->service->attachCustomer(
			transactionId: 't1',
			contactUuid: 'c1',
			marketingConsent: true
		);

		$this->assertSame(expected: 'c1', actual: $saved['customer']);
		$this->assertTrue(condition: $saved['marketingConsent']);
		$this->assertSame(expected: 'success', actual: $saved['consentSyncStatus']);

	}//end testAttachWritesCustomerAndConsent()

	/**
	 * Attach with the consent box unchecked and with the sync switched off.
	 *
	 * @param bool                  $consent   Whether the cashier ticked the consent box.
	 * @param array<string, string> $overrides App config values replacing the defaults.
	 *
	 * @return array{saved: array<string, mixed>, writes: list<array<string, mixed>>}
	 */
	private function attachWith(bool $consent, array $overrides = []): array {
		$this->stubAppConfig(overrides: $overrides);
		$this->objectService->method('find')->willReturnCallback(
			static function (int|string $id) {
				if ($id === 'c1') {
					return self::entity(['id' => 'c1', 'name' => 'Maria', 'doNotContact' => false]);
				}

				return self::entity(['id' => 't1', 'status' => 'draft']);
			}
		);
		$writes = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$writes) {
				$writes[] = $object;
				return self::entity($object);
			}
		);

		$saved = $this->service->attachCustomer(transactionId: 't1', contactUuid: 'c1', marketingConsent: $consent);

		return ['saved' => $saved, 'writes' => $writes];
	}//end attachWith()

	/**
	 * An unchecked consent box saves marketingConsent false and writes nothing to the contact.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-004
	 *
	 * @return void
	 */
	public function testUncheckedConsentWritesOnlyTheTransaction(): void {
		$result = $this->attachWith(consent: false);

		$this->assertFalse(condition: $result['saved']['marketingConsent']);
		$this->assertSame(expected: '', actual: $result['saved']['consentSyncStatus']);
		$this->assertCount(expectedCount: 1, haystack: $result['writes']);
		$this->assertSame(expected: 't1', actual: $result['writes'][0]['id']);
	}//end testUncheckedConsentWritesOnlyTheTransaction()

	/**
	 * With the Pipelinq sync switched off a ticked consent stays on the
	 * transaction and is not written to the contact.
	 *
	 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-004
	 *
	 * @return void
	 */
	public function testSyncSwitchedOffKeepsConsentOnTheTransactionOnly(): void {
		$result = $this->attachWith(consent: true, overrides: ['enablePipelinqSync' => 'false']);

		$this->assertTrue(condition: $result['saved']['marketingConsent']);
		$this->assertSame(expected: '', actual: $result['saved']['consentSyncStatus']);
		$this->assertCount(expectedCount: 1, haystack: $result['writes']);
		$this->assertSame(expected: 't1', actual: $result['writes'][0]['id']);
	}//end testSyncSwitchedOffKeepsConsentOnTheTransactionOnly()
}//end class
