<?php

/**
 * Unit tests for KassakoppelingAuditService.
 *
 * Covers the append-only create path (server-recomputed signature + chain
 * hash, client-supplied signature / hash fields are stripped), the per-
 * register chain linkage (a new entry's previousHash equals the prior
 * entry's currentHash on the SAME register), the filtered list endpoint,
 * single-entry fetch, signature + chain re-verification, and the date-range
 * Belastingdienst export pack with `exportedAt` stamping. A FakeObjectService
 * stands in for OR's ObjectService (keyed by schema + uuid in-memory), the
 * REAL KassakoppelingSignatureService is used so cryptography stays end-to-
 * end, and BelastingdienstExportService is the real formatter.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\BelastingdienstExportService;
use OCA\Pipelinq\Service\KassakoppelingAuditService;
use OCA\Pipelinq\Service\KassakoppelingSignatureService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * In-memory ObjectService double for the audit-service tests. Saves are
 * captured for assertions; finds and findAll are filtered by schema slug
 * and (for findAll) the configured filter map.
 *
 * Extends the ObjectService stub so it satisfies the `ObjectServiceInterface`
 * type-hint KassakoppelingAuditService now declares (ADR-084).
 */
class FakeAuditObjectService extends ObjectService {

	/**
	 * Keyed [schema][uuid] => array.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Captured saveObject calls.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saves = [];

	/**
	 * Auto-incrementing uuid generator (matches OR contract — opaque string).
	 *
	 * @var int
	 */
	private int $cursor = 0;

	/**
	 * Read one row from the schema table.
	 *
	 * @param integer|string $id The object UUID.
	 * @param array<string, mixed>|null $_extend Unused.
	 * @param boolean $files Unused.
	 * @param string|int|null $register Unused — single-register fake.
	 * @param string|int|null $schema The schema slug.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 * @param boolean $_render Unused.
	 * @param boolean $_audit Unused.
	 *
	 * @return ObjectEntityInterface|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 */
	public function find(
		int|string $id,
		ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?ObjectEntityInterface {
		$_extend = $options?->extend ?? [];
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		$_render = $options?->render ?? true;
		$_audit = $options?->audit ?? true;
		$row = ($this->store[(string)$schema][(string)$id] ?? null);
		if ($row === null) {
			return null;
		}

		return self::entity(uuid: (string)$id, row: $row);
	}//end find()

	/**
	 * Read every row for the schema named in the reserved `schema` filter.
	 *
	 * @param array<string, mixed> $config The findAll config.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$filters = ($config['filters'] ?? []);
		$schema = (string)($filters['schema'] ?? '');

		return array_values($this->store[$schema] ?? []);
	}//end findAll()

	/**
	 * Upsert a row; an absent uuid mints a new opaque one.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema slug.
	 * @param string|null $uuid The row UUID, or null/'' to create.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 * @param boolean $silent Unused.
	 * @param boolean $_validation Unused.
	 * @param array<string, mixed>|null $uploadedFiles Unused.
	 * @param IUser|null $currentUser Unused.
	 * @param boolean $failIfExists Unused.
	 *
	 * @return ObjectEntityInterface
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Parent signature.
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
		$schemaKey = (string)$schema;
		$resolvedUuid = $uuid;
		if ($resolvedUuid === null || $resolvedUuid === '') {
			$this->cursor++;
			$resolvedUuid = 'aud-' . $this->cursor;
		}

		$object['id'] = $resolvedUuid;
		$object['uuid'] = $resolvedUuid;
		$this->store[$schemaKey][$resolvedUuid] = $object;
		$this->saves[] = [
			'schema' => $schemaKey,
			'uuid' => $resolvedUuid,
			'object' => $object,
		];

		return self::entity(uuid: $resolvedUuid, row: $object);
	}//end saveObject()

	/**
	 * Wrap a stored row in the entity the contract now returns.
	 *
	 * @param string $uuid The object UUID.
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return ObjectEntityInterface
	 */
	private static function entity(string $uuid, array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($row);

		return $entity;
	}//end entity()

}//end class

/**
 * Tests for KassakoppelingAuditService.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires the fakes the audit
 *  lifecycle legitimately exercises (container, app config, real signature,
 *  real exporter, in-memory OR fake).
 */
class KassakoppelingAuditServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var KassakoppelingAuditService
	 */
	private KassakoppelingAuditService $service;

	/**
	 * In-memory OR double.
	 *
	 * @var FakeAuditObjectService
	 */
	private FakeAuditObjectService $objects;

	/**
	 * The logger the service writes to.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the audit service with real signature + exporter and an in-memory
	 * OR fake. The app config returns a constant register / schema slug.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeAuditObjectService();

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')
			->willReturnCallback(
				static function (string $app, string $key, string $default = '') {
					$values = [
						'register' => 'pipelinq',
						'kassakoppelingAuditLog_schema' => 'kassakoppelingAuditLog',
						'kassakoppeling.secret' => 'unit-test-secret',
					];

					return $values[$key] ?? $default;
				}
			);

		$config = $this->createMock(originalClassName: IConfig::class);

		$signature = new KassakoppelingSignatureService(appConfig: $appConfig, config: $config);
		$exporter = new BelastingdienstExportService(signature: $signature);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new KassakoppelingAuditService(
			appConfig: $appConfig,
			signature: $signature,
			exporter: $exporter,
			logger: $this->logger,
			objectService: $this->objects,
		);

	}//end setUp()

	/**
	 * A reusable sale-entry payload.
	 *
	 * @param string $register The register slug.
	 *
	 * @return array<string, mixed>
	 */
	private function saleInput(string $register = 'REG-001'): array {
		return [
			'operatorId' => 'user_john',
			'registerNumber' => $register,
			'action' => 'sale',
			'amount' => 4950,
			'itemCount' => 3,
			'taxAmount' => 870,
			'timestamp' => '2026-05-20T08:15:30+00:00',
			'transactionUuid' => 'uuid-txn-001',
			'description' => 'Regular sale',
		];

	}//end saleInput()

	/**
	 * createEntry() persists with a server-recomputed signature, the genesis
	 * previousHash and a recomputed currentHash; verified starts as null.
	 *
	 * @return void
	 */
	public function testCreateEntryPersistsWithSignaturesAndGenesisHash(): void {
		$entry = $this->service->createEntry(data: $this->saleInput());

		$this->assertNotEmpty($entry['id']);
		$this->assertSame('0', $entry['previousHash']);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $entry['signature']);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $entry['currentHash']);
		$this->assertNull($entry['verified']);
		$this->assertNull($entry['exportedAt']);

	}//end testCreateEntryPersistsWithSignaturesAndGenesisHash()

	/**
	 * A refund entry keeps the UUID of the refund transaction it records.
	 *
	 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
	 *
	 * @return void
	 */
	public function testARefundEntryStoresItsTransactionUuid(): void {
		$entry = $this->service->createEntry(
			data: array_merge($this->saleInput(), ['action' => 'refund', 'transactionUuid' => 'uuid-txn-20260520-002'])
		);

		$this->assertSame('refund', $entry['action']);
		$this->assertSame('uuid-txn-20260520-002', $entry['transactionUuid']);
		$this->assertSame(
			'uuid-txn-20260520-002',
			$this->service->getEntry(id: (string)$entry['id'])['transactionUuid']
		);

	}//end testARefundEntryStoresItsTransactionUuid()

	/**
	 * createEntry() strips client-supplied signature / hash / verified /
	 * exportedAt fields and recomputes server-side. An attacker pre-signing
	 * a tampered amount can NOT influence the stored signature.
	 *
	 * @return void
	 */
	public function testCreateEntryIgnoresClientSuppliedSignatureAndHashes(): void {
		$data = $this->saleInput();
		$data['signature'] = str_repeat('a', 64);
		$data['previousHash'] = str_repeat('b', 64);
		$data['currentHash'] = str_repeat('c', 64);
		$data['verified'] = true;
		$data['exportedAt'] = '2026-01-01T00:00:00+00:00';

		$entry = $this->service->createEntry(data: $data);

		$this->assertNotSame(str_repeat('a', 64), $entry['signature']);
		$this->assertSame('0', $entry['previousHash']);
		$this->assertNotSame(str_repeat('c', 64), $entry['currentHash']);
		$this->assertNull($entry['verified']);
		$this->assertNull($entry['exportedAt']);

	}//end testCreateEntryIgnoresClientSuppliedSignatureAndHashes()

	/**
	 * Two consecutive entries on the SAME register are chained: the second
	 * entry's previousHash equals the first entry's currentHash.
	 *
	 * @return void
	 */
	public function testCreateEntryChainsPerRegister(): void {
		$first = $this->service->createEntry(data: $this->saleInput());
		$second = $this->service->createEntry(
			data: array_merge($this->saleInput(),
				[
					'action' => 'void',
					'timestamp' => '2026-05-20T08:18:15+00:00',
				]
			)
		);

		$this->assertSame($first['currentHash'], $second['previousHash']);
		$this->assertNotSame($first['currentHash'], $second['currentHash']);

	}//end testCreateEntryChainsPerRegister()

	/**
	 * Two registers maintain independent chains — an entry on REG-002 starts
	 * from the genesis sentinel even if entries exist on REG-001.
	 *
	 * @return void
	 */
	public function testCreateEntryChainsAreIndependentPerRegister(): void {
		$this->service->createEntry(data: $this->saleInput(register: 'REG-001'));
		$second = $this->service->createEntry(data: $this->saleInput(register: 'REG-002'));

		$this->assertSame('0', $second['previousHash']);

	}//end testCreateEntryChainsAreIndependentPerRegister()

	/**
	 * validateInput rejects an entry with an empty registerNumber.
	 *
	 * @return void
	 */
	public function testCreateEntryRejectsMissingRegister(): void {
		$data = $this->saleInput();
		$data['registerNumber'] = '';

		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->createEntry(data: $data);

	}//end testCreateEntryRejectsMissingRegister()

	/**
	 * validateInput rejects an unknown action enum value.
	 *
	 * @return void
	 */
	public function testCreateEntryRejectsUnknownAction(): void {
		$data = $this->saleInput();
		$data['action'] = 'pirate';

		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->createEntry(data: $data);

	}//end testCreateEntryRejectsUnknownAction()

	/**
	 * listEntries returns entries sorted ascending by timestamp.
	 *
	 * @return void
	 */
	public function testListEntriesReturnsAllSortedByTimestamp(): void {
		$this->service->createEntry(
			data: array_merge($this->saleInput(), ['timestamp' => '2026-05-20T10:00:00+00:00'])
		);
		$this->service->createEntry(
			data: array_merge($this->saleInput(), ['timestamp' => '2026-05-20T08:00:00+00:00', 'action' => 'void'])
		);

		$entries = $this->service->listEntries();
		$this->assertCount(2, $entries);
		$this->assertSame('2026-05-20T08:00:00+00:00', $entries[0]['timestamp']);
		$this->assertSame('2026-05-20T10:00:00+00:00', $entries[1]['timestamp']);

	}//end testListEntriesReturnsAllSortedByTimestamp()

	/**
	 * listEntries filters by registerNumber.
	 *
	 * @return void
	 */
	public function testListEntriesFiltersByRegister(): void {
		$this->service->createEntry(data: $this->saleInput(register: 'REG-001'));
		$this->service->createEntry(data: $this->saleInput(register: 'REG-002'));

		$entries = $this->service->listEntries(filters: ['registerNumber' => 'REG-002']);
		$this->assertCount(1, $entries);
		$this->assertSame('REG-002', $entries[0]['registerNumber']);

	}//end testListEntriesFiltersByRegister()

	/**
	 * listEntries filters by action.
	 *
	 * @return void
	 */
	public function testListEntriesFiltersByAction(): void {
		$this->service->createEntry(data: $this->saleInput());
		$this->service->createEntry(
			data: array_merge($this->saleInput(), ['action' => 'void', 'timestamp' => '2026-05-20T08:18:15+00:00'])
		);

		$entries = $this->service->listEntries(filters: ['action' => 'void']);
		$this->assertCount(1, $entries);
		$this->assertSame('void', $entries[0]['action']);

	}//end testListEntriesFiltersByAction()

	/**
	 * listEntries narrows to the entries whose signature check failed, or to
	 * the ones nobody checked yet.
	 *
	 * @return void
	 */
	public function testListEntriesFiltersByVerification(): void {
		$tampered = $this->service->createEntry(data: $this->saleInput(register: 'REG-001'));
		$this->service->createEntry(data: $this->saleInput(register: 'REG-002'));
		$this->objects->store['kassakoppelingAuditLog'][(string)$tampered['id']]['amount'] = 9999;
		$this->service->verifyEntry(id: (string)$tampered['id']);

		$invalid = $this->service->listEntries(filters: ['verified' => 'false']);
		$this->assertCount(expectedCount: 1, haystack: $invalid);
		$this->assertSame(expected: 'REG-001', actual: $invalid[0]['registerNumber']);

		$pending = $this->service->listEntries(filters: ['verified' => 'pending']);
		$this->assertCount(expectedCount: 1, haystack: $pending);
		$this->assertSame(expected: 'REG-002', actual: $pending[0]['registerNumber']);
		$this->assertSame(expected: 'pending', actual: $pending[0]['verification']);
		$this->assertSame(expected: 'false', actual: $invalid[0]['verification']);

	}//end testListEntriesFiltersByVerification()

	/**
	 * listEntries narrows to the entries not exported yet.
	 *
	 * @return void
	 */
	public function testListEntriesFiltersByExport(): void {
		$this->service->createEntry(data: $this->saleInput());
		$this->service->exportForBelastingdienst(fromDate: '2026-05-20', toDate: '2026-05-20', format: 'xml');
		$this->service->createEntry(
			data: array_merge($this->saleInput(), ['timestamp' => '2026-06-02T09:00:00+00:00'])
		);

		$open = $this->service->listEntries(filters: ['exported' => 'false']);
		$this->assertCount(expectedCount: 1, haystack: $open);
		$this->assertSame(expected: '2026-06-02T09:00:00+00:00', actual: $open[0]['timestamp']);
		$this->assertCount(expectedCount: 1, haystack: $this->service->listEntries(filters: ['exported' => 'true']));

	}//end testListEntriesFiltersByExport()

	/**
	 * listEntries searches register, operator and transaction, and lists
	 * newest first on request.
	 *
	 * @return void
	 */
	public function testListEntriesSearchesAndOrdersNewestFirst(): void {
		$this->service->createEntry(
			data: array_merge($this->saleInput(register: 'REG-001'), ['timestamp' => '2026-05-20T08:00:00+00:00'])
		);
		$this->service->createEntry(
			data: array_merge($this->saleInput(register: 'REG-002'), ['timestamp' => '2026-05-20T10:00:00+00:00'])
		);

		$found = $this->service->listEntries(filters: ['search' => 'reg-002']);
		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertSame(expected: 'REG-002', actual: $found[0]['registerNumber']);

		$newest = $this->service->listEntries(filters: ['order' => 'desc']);
		$this->assertSame(expected: '2026-05-20T10:00:00+00:00', actual: $newest[0]['timestamp']);

	}//end testListEntriesSearchesAndOrdersNewestFirst()

	/**
	 * getEntry throws OCSNotFoundException when the entry is missing.
	 *
	 * @return void
	 */
	public function testGetEntryThrowsForMissingId(): void {
		$this->expectException(exception: OCSNotFoundException::class);
		$this->service->getEntry(id: 'does-not-exist');

	}//end testGetEntryThrowsForMissingId()

	/**
	 * verifyEntry flips verified to true on a clean entry and updates the
	 * stored object.
	 *
	 * @return void
	 */
	public function testVerifyEntryMarksValidEntryAsVerified(): void {
		$created = $this->service->createEntry(data: $this->saleInput());
		$result = $this->service->verifyEntry(id: (string)$created['id']);

		$this->assertTrue($result['verified']);
		$this->assertTrue($result['signatureValid']);
		$this->assertTrue($result['hashValid']);
		$this->assertTrue($result['entry']['verified']);

	}//end testVerifyEntryMarksValidEntryAsVerified()

	/**
	 * verifyEntry returns verified=false on a tampered entry — we manually
	 * mutate the stored amount and confirm both signature and hash flags fall.
	 *
	 * @return void
	 */
	public function testVerifyEntryDetectsTampering(): void {
		$created = $this->service->createEntry(data: $this->saleInput());
		$id = (string)$created['id'];

		// Tamper directly in the in-memory store.
		$this->objects->store['kassakoppelingAuditLog'][$id]['amount'] = 9999;

		$result = $this->service->verifyEntry(id: $id);
		$this->assertFalse($result['verified']);
		$this->assertFalse($result['signatureValid']);
		$this->assertFalse($result['hashValid']);

	}//end testVerifyEntryDetectsTampering()

	/**
	 * A stored entry without its current hash fails the hash check on its own.
	 *
	 * @return void
	 */
	public function testVerifyEntryFailsAnEntryWithoutItsStoredHash(): void {
		$created = $this->service->createEntry(data: $this->saleInput());
		$id = (string)$created['id'];
		$this->objects->store['kassakoppelingAuditLog'][$id]['currentHash'] = '';

		$result = $this->service->verifyEntry(id: $id);

		$this->assertFalse($result['hashValid']);
		$this->assertFalse($result['verified']);
	}//end testVerifyEntryFailsAnEntryWithoutItsStoredHash()

	/**
	 * Verifying an entry logs the entry id with the three verdicts.
	 *
	 * @return void
	 */
	public function testVerifyEntryLogsTheEntryAndItsVerdicts(): void {
		$created = $this->service->createEntry(data: $this->saleInput());
		$id = (string)$created['id'];
		$this->logger->expects($this->once())->method('info')->with(
			'Pipelinq: kassakoppeling audit entry verified',
			['id' => $id, 'verified' => true, 'signatureValid' => true, 'hashValid' => true]
		);

		$this->service->verifyEntry(id: $id);
	}//end testVerifyEntryLogsTheEntryAndItsVerdicts()

	/**
	 * exportForBelastingdienst returns an XML payload with all entries in the
	 * range, the chainIntegrity manifest field set to valid and stamps the
	 * exportedAt timestamp on every included entry.
	 *
	 * @return void
	 */
	public function testExportForBelastingdienstStampsExportedAt(): void {
		$this->service->createEntry(data: $this->saleInput());
		$this->service->createEntry(
			data: array_merge($this->saleInput(),
				['action' => 'void', 'timestamp' => '2026-05-20T08:18:15+00:00']
			)
		);

		$export = $this->service->exportForBelastingdienst(
			fromDate: '2026-05-20',
			toDate: '2026-05-20',
			format: 'xml'
		);

		$this->assertSame(2, $export['entryCount']);
		$this->assertSame('application/xml', $export['contentType']);
		$this->assertStringContainsString('<KassakoppelingExport>', $export['body']);
		$this->assertStringContainsString('<ChainIntegrity>valid</ChainIntegrity>', $export['body']);

		$stored = array_values($this->objects->store['kassakoppelingAuditLog']);
		foreach ($stored as $entry) {
			$this->assertNotEmpty($entry['exportedAt']);
		}

	}//end testExportForBelastingdienstStampsExportedAt()

	/**
	 * exportForBelastingdienst returns JSON when format=json.
	 *
	 * @return void
	 */
	public function testExportForBelastingdienstAsJson(): void {
		$this->service->createEntry(data: $this->saleInput());

		$export = $this->service->exportForBelastingdienst(
			fromDate: '2026-05-20',
			toDate: '2026-05-20',
			format: 'json'
		);

		$this->assertSame('application/json', $export['contentType']);
		$payload = json_decode($export['body'], true);
		$this->assertIsArray($payload);
		$this->assertArrayHasKey('exportMetadata', $payload);
		$this->assertArrayHasKey('entries', $payload);
		$this->assertSame(1, count($payload['entries']));

	}//end testExportForBelastingdienstAsJson()

	/**
	 * exportForBelastingdienst rejects an inverted date range with an
	 * OCSBadRequestException.
	 *
	 * @return void
	 */
	public function testExportForBelastingdienstRejectsInvertedRange(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->service->exportForBelastingdienst(
			fromDate: '2026-05-21',
			toDate: '2026-05-20',
			format: 'xml'
		);

	}//end testExportForBelastingdienstRejectsInvertedRange()

}//end class
