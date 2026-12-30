<?php

/**
 * Unit tests for PosStaffService.
 *
 * Covers PIN validation format, bcrypt hashing on save, the 5-strike
 * 15-minute lockout, pinHash stripping on all reads, and permission matrix
 * resolution from posRole (REQ-PSP-002 / REQ-PSP-003).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\PosRoleService;
use OCA\Pipelinq\Service\PosStaffService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * In-memory object service stub for the staff + role tests.
 *
 * Extends the ObjectService stub so it satisfies the `ObjectServiceInterface`
 * type-hint PosStaffService / PosRoleService now declare (ADR-084). Every
 * override carries the parent's exact signature — PHP checks compatibility at
 * class-load time, so drift is a fatal before test 1.
 */
class StaffFakeObjectService extends ObjectService {

	/**
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Read one row from the schema table.
	 *
	 * @param integer|string $id The object UUID.
	 * @param array<string, mixed>|null $_extend Unused.
	 * @param boolean $files Unused.
	 * @param string|int|null $register Unused — single-register fake.
	 * @param string|int|null $schema The schema key.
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
	 * Mirror the real OR ObjectService::findAll(array $config) signature and
	 * resolve the schema from the metadata filters, then apply any remaining
	 * field filters (e.g. posRole) in-memory.
	 *
	 * @param array<string, mixed> $config Config with `filters`, `limit`.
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
		unset($filters['register'], $filters['schema']);

		$rows = array_values($this->store[$schema] ?? []);
		if ($filters === []) {
			return $rows;
		}

		$out = [];
		foreach ($rows as $row) {
			foreach ($filters as $k => $v) {
				if (($row[$k] ?? null) !== $v) {
					continue 2;
				}
			}

			$out[] = $row;
		}

		return $out;
	}//end findAll()

	/**
	 * Count objects matching the config filters (real OR signature).
	 *
	 * @param array<string, mixed> $config Config with `filters`.
	 *
	 * @return int
	 */
	public function count(array $config = []): int {
		return count($this->findAll(config: $config));
	}//end count()

	/**
	 * Upsert a row into a schema table.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param string|null $uuid The row UUID.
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
		$key = (string)$uuid;
		$object['id'] = $key;
		$this->store[(string)$schema][$key] = $object;

		return self::entity(uuid: $key, row: $object);
	}//end saveObject()

	/**
	 * Remove a row from a schema table.
	 *
	 * @param string $uuid The object UUID.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param boolean $_rbac Unused.
	 * @param boolean $_multitenancy Unused.
	 * @param boolean $_retentionSweep Unused.
	 * @param IUser|null $currentUser Unused.
	 * @param boolean $permanent Unused — an in-memory table has no soft-delete.
	 *
	 * @return boolean
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Parent signature.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parent signature.
	 */
	public function deleteObject(
		ObjectDeletion|PublishedObjectDeletion $deletion,
		bool $_rbac = true,
		bool $_multitenancy = true,
		bool $_retentionSweep = false
	): bool {
		$uuid = $deletion->uuid;
		$register = $deletion->target->register;
		$schema = $deletion->target->schema;
		$currentUser = $deletion->currentUser;
		$permanent = $deletion->permanent ?? false;
		unset($this->store[(string)$schema][$uuid]);

		return true;
	}//end deleteObject()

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
 * Tests for PosStaffService.
 */
class PosStaffServiceTest extends TestCase {

	private StaffFakeObjectService $os;

	private IAppConfig $appConfig;

	private PosRoleService $roleService;

	private PosStaffService $service;

	private string $roleId = 'role-1';

	protected function setUp(): void {
		$this->os = new StaffFakeObjectService();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$map = [
					'register' => 'reg-pipelinq',
					'posRole_schema' => 'sch-posRole',
					'posStaff_schema' => 'sch-posStaff',
				];
				return $map[$key] ?? $default;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		// Both services read the SAME in-memory store: the staff service looks
		// its role up through the role service, so handing either of them an
		// unprogrammed mock makes every lookup return null ("POS role not
		// found") rather than exercising the behaviour under test.
		$this->roleService = new PosRoleService(
			appConfig: $this->appConfig,
			logger: $logger,
			objectService: $this->os,
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		$this->service = new PosStaffService(
			appConfig: $this->appConfig,
			posRoleService: $this->roleService,
			logger: $logger,
			objectService: $this->os,
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);

		// Seed a role.
		$this->os->store['sch-posRole'][$this->roleId] = [
			'id' => $this->roleId,
			'name' => 'Supervisor',
			'description' => '',
			'canVoid' => false,
			'maxDiscountPercent' => 15,
			'canRefund' => true,
			'canNoSale' => true,
		];
	}//end setUp()

	public function testSaveStaffHashesPinAndStripsHashOnResponse(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Anna de Vries',
				'posRole' => $this->roleId,
				'pin' => '1234',
				'isActive' => true,
			]
		);

		$this->assertSame('Anna de Vries', $saved['displayName']);
		$this->assertArrayNotHasKey('pinHash', $saved, 'pinHash MUST be stripped from API responses');

		// The persisted object DOES have a bcrypt hash though.
		$stored = $this->os->store['sch-posStaff'];
		$this->assertCount(1, $stored);
		$row = array_values($stored)[0];
		$this->assertNotEmpty($row['pinHash']);
		$this->assertTrue(password_verify('1234', $row['pinHash']));
		$this->assertNotSame('1234', $row['pinHash']);
	}//end testSaveStaffHashesPinAndStripsHashOnResponse()

	public function testSaveStaffRejectsInvalidPinFormat(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->service->saveStaff(
			data: [
				'displayName' => 'Anna',
				'posRole' => $this->roleId,
				'pin' => '12',
			]
		);
	}//end testSaveStaffRejectsInvalidPinFormat()

	public function testValidatePinSucceedsWithCorrectPinAndReturnsPermissions(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Carla Peters',
				'posRole' => $this->roleId,
				'pin' => '5678',
			]
		);

		$session = $this->service->validatePin(staffId: $saved['id'], pin: '5678');
		$this->assertSame($saved['id'], $session['staffId']);
		$this->assertSame('Carla Peters', $session['displayName']);
		$this->assertTrue($session['permissions']['canRefund']);
		$this->assertSame(15, $session['permissions']['maxDiscountPercent']);
	}//end testValidatePinSucceedsWithCorrectPinAndReturnsPermissions()

	public function testValidatePinRejectsBadPin(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Bob',
				'posRole' => $this->roleId,
				'pin' => '5678',
			]
		);

		$this->expectException(OCSForbiddenException::class);
		$this->service->validatePin(staffId: $saved['id'], pin: '0000');
	}//end testValidatePinRejectsBadPin()

	public function testFiveFailedAttemptsLocksAccount(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'David',
				'posRole' => $this->roleId,
				'pin' => '5678',
			]
		);

		// 5 bad attempts.
		for ($i = 0; $i < PosStaffService::LOCKOUT_THRESHOLD; $i++) {
			try {
				$this->service->validatePin(staffId: $saved['id'], pin: '0000');
				$this->fail('Bad PIN should throw');
			} catch (OCSForbiddenException $e) {
				// expected
			}
		}

		$stored = $this->os->store['sch-posStaff'][$saved['id']];
		$this->assertNotEmpty($stored['lockedUntil'] ?? '',
			'Account must have lockedUntil set after 5 failed attempts'
		);

		// 6th attempt — even with the right PIN — must be blocked.
		$this->expectException(OCSForbiddenException::class);
		$this->service->validatePin(staffId: $saved['id'], pin: '5678');
	}//end testFiveFailedAttemptsLocksAccount()

	public function testAFailedPinOnARecordWithoutActiveFlagKeepsItActive(): void {
		$saved = $this->service->saveStaff(
			data: ['displayName' => 'Eva', 'posRole' => $this->roleId, 'pin' => '5678']
		);
		unset($this->os->store['sch-posStaff'][$saved['id']]['isActive']);

		try {
			$this->service->validatePin(staffId: $saved['id'], pin: '0000');
			$this->fail('Bad PIN should throw');
		} catch (OCSForbiddenException $e) {
			// expected
		}

		$stored = $this->os->store['sch-posStaff'][$saved['id']];
		$this->assertTrue($stored['isActive']);
		$this->assertSame(1, $stored['failedPinAttempts']);
	}

	public function testInactiveAccountIsRejected(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Emma',
				'posRole' => $this->roleId,
				'pin' => '5678',
				'isActive' => false,
			]
		);

		$this->expectException(OCSForbiddenException::class);
		$this->service->validatePin(staffId: $saved['id'], pin: '5678');
	}//end testInactiveAccountIsRejected()

	public function testEditPreservesPinWhenBlank(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Bob',
				'posRole' => $this->roleId,
				'pin' => '5678',
			]
		);

		$originalHash = $this->os->store['sch-posStaff'][$saved['id']]['pinHash'];

		// Update only the displayName — the PIN field stays blank.
		$updated = $this->service->saveStaff(
			data: [
				'displayName' => 'Bob Janssen',
				'posRole' => $this->roleId,
				'pin' => '',
			],
			id: $saved['id']
		);

		$this->assertSame('Bob Janssen', $updated['displayName']);
		$this->assertSame($originalHash, $this->os->store['sch-posStaff'][$saved['id']]['pinHash']);
	}//end testEditPreservesPinWhenBlank()

	public function testListStaffStripsHashFromEveryRow(): void {
		$this->service->saveStaff(
			data: [
				'displayName' => 'Anna',
				'posRole' => $this->roleId,
				'pin' => '1234',
			]
		);
		$this->service->saveStaff(
			data: [
				'displayName' => 'Bob',
				'posRole' => $this->roleId,
				'pin' => '5678',
			]
		);

		$rows = $this->service->listStaff();
		$this->assertCount(2, $rows);
		foreach ($rows as $row) {
			$this->assertArrayNotHasKey('pinHash', $row);
		}
	}//end testListStaffStripsHashFromEveryRow()

	public function testDeleteRoleBlockedWhenStaffStillAssigned(): void {
		$this->service->saveStaff(
			data: [
				'displayName' => 'Anna',
				'posRole' => $this->roleId,
				'pin' => '1234',
			]
		);

		$this->expectException(OCSForbiddenException::class);
		$this->roleService->deleteRole(id: $this->roleId);
	}//end testDeleteRoleBlockedWhenStaffStillAssigned()

	/**
	 * A permitted delete actually REMOVES the row.
	 *
	 * Regression cover for an ADR-084 drift no existing test could see: both
	 * services called `deleteObject(id: ...)`, but the contract's first
	 * parameter is `$uuid`. PHP raises "Unknown named parameter $id", the
	 * service's `catch (\Throwable)` swallows it, and the caller is handed a
	 * plausible-looking "kon niet worden verwijderd" 404 — so delete was
	 * inert in production while nothing in the suite disagreed. Asserting the
	 * row is GONE, rather than that no exception was thrown, is what makes the
	 * difference visible.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheRowForBothStaffAndRole(): void {
		$saved = $this->service->saveStaff(
			data: [
				'displayName' => 'Anna',
				'posRole' => $this->roleId,
				'pin' => '1234',
			]
		);
		$staffId = (string)$saved['id'];
		$this->assertArrayHasKey($staffId, $this->os->store['sch-posStaff']);

		$this->service->deleteStaff(id: $staffId);
		$this->assertArrayNotHasKey($staffId, $this->os->store['sch-posStaff']);

		// With no staff left referencing it, the role deletes too.
		$this->roleService->deleteRole(id: $this->roleId);
		$this->assertArrayNotHasKey($this->roleId, $this->os->store['sch-posRole']);
	}//end testDeleteRemovesTheRowForBothStaffAndRole()

	public function testMaxDiscountPercentBoundsAreEnforced(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->roleService->saveRole(
			data: [
				'name' => 'Bad role',
				'maxDiscountPercent' => 150,
			]
		);
	}//end testMaxDiscountPercentBoundsAreEnforced()
	/**
	 * Swap in an object service whose writes throw, keeping the seeded store.
	 *
	 * @param bool $failSave   Throw from saveObject.
	 * @param bool $failDelete Throw from deleteObject.
	 *
	 * @return void
	 */
	private function useFailingWrites(bool $failSave, bool $failDelete): void {
		$failing = new class ($failSave, $failDelete) extends StaffFakeObjectService {
			public function __construct(private bool $failSave, private bool $failDelete) {
			}

			public function saveObject(
				array|ObjectEntity $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				if ($this->failSave === true) {
					throw new \RuntimeException('save down');
				}

				return parent::saveObject($object, $options, $_rbac, $_multitenancy);
			}

			public function deleteObject(
				ObjectDeletion|PublishedObjectDeletion $deletion,
				bool $_rbac = true,
				bool $_multitenancy = true,
				bool $_retentionSweep = false
			): bool {
				if ($this->failDelete === true) {
					throw new \RuntimeException('delete down');
				}

				return parent::deleteObject($deletion, $_rbac, $_multitenancy, $_retentionSweep);
			}
		};
		$failing->store = $this->os->store;
		$this->os = $failing;
		$logger = $this->createMock(LoggerInterface::class);
		$this->roleService = new PosRoleService(
			appConfig: $this->appConfig,
			logger: $logger,
			objectService: $this->os,
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);
		$this->service = new PosStaffService(
			appConfig: $this->appConfig,
			posRoleService: $this->roleService,
			logger: $logger,
			objectService: $this->os,
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig),
		);
	}//end useFailingWrites()

	/**
	 * Seed a staff row directly.
	 *
	 * @param string $id  The row key.
	 * @param array<string, mixed> $row Fields.
	 *
	 * @return void
	 */
	private function seedStaff(string $id, array $row): void {
		$this->os->store['sch-posStaff'][$id] = $row + [
			'displayName' => 'Seeded',
			'posRole' => $this->roleId,
			'pinHash' => password_hash('1234', PASSWORD_BCRYPT, ['cost' => 4]),
			'isActive' => true,
		];
	}//end seedStaff()

	public function testGetStaffStripsHashAndCarriesId(): void {
		$this->seedStaff('s-1', []);
		$staff = $this->service->getStaff(id: 's-1');

		$this->assertSame('Seeded', $staff['displayName']);
		$this->assertArrayNotHasKey('pinHash', $staff);
	}//end testGetStaffStripsHashAndCarriesId()

	public function testGetStaffThrowsNotFound(): void {
		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Medewerker niet gevonden.');
		$this->service->getStaff(id: 'missing');
	}//end testGetStaffThrowsNotFound()

	public function testSaveStaffRequiresAName(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Naam is verplicht.');
		$this->service->saveStaff(data: ['displayName' => '  ', 'posRole' => $this->roleId, 'pin' => '1234']);
	}//end testSaveStaffRequiresAName()

	public function testSaveStaffRequiresARole(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Rol is verplicht.');
		$this->service->saveStaff(data: ['displayName' => 'Anna', 'pin' => '1234']);
	}//end testSaveStaffRequiresARole()

	public function testSaveStaffWithAnUnknownIdCreatesAndThenNeedsAPin(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('PIN is verplicht bij het aanmaken van een medewerker.');
		$this->service->saveStaff(data: ['displayName' => 'Anna', 'posRole' => $this->roleId], id: 'gone');
	}//end testSaveStaffWithAnUnknownIdCreatesAndThenNeedsAPin()

	public function testSaveStaffWithAnUnknownIdAndAPinCreatesUnderThatId(): void {
		$saved = $this->service->saveStaff(data: ['displayName' => 'Anna', 'posRole' => $this->roleId, 'pin' => '4321'], id: 'gone');

		$this->assertSame('gone', $saved['id']);
		$this->assertSame(0, $saved['failedPinAttempts']);
		$this->assertTrue($saved['isActive']);
	}//end testSaveStaffWithAnUnknownIdAndAPinCreatesUnderThatId()

	public function testEditKeepsLockAndLastLoginFromTheStoredRow(): void {
		$this->seedStaff('s-1', [
			'userId' => 'anna',
			'isActive' => false,
			'failedPinAttempts' => 3,
			'lockedUntil' => '2099-01-01T00:00:00+00:00',
			'lastLoginAt' => '2026-01-01T00:00:00+00:00',
		]);

		$this->service->saveStaff(data: ['displayName' => 'Anna', 'posRole' => $this->roleId], id: 's-1');
		$row = $this->os->store['sch-posStaff']['s-1'];

		$this->assertSame('anna', $row['userId']);
		$this->assertFalse($row['isActive']);
		$this->assertSame(3, $row['failedPinAttempts']);
		$this->assertSame('2099-01-01T00:00:00+00:00', $row['lockedUntil']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $row['lastLoginAt']);
	}//end testEditKeepsLockAndLastLoginFromTheStoredRow()

	public function testDeleteStaffWrapsAStoreFailureAsNotFound(): void {
		$this->seedStaff('s-1', []);
		$this->useFailingWrites(failSave: false, failDelete: true);

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Medewerker kon niet worden verwijderd.');
		$this->service->deleteStaff(id: 's-1');
	}//end testDeleteStaffWrapsAStoreFailureAsNotFound()

	public function testValidatePinRejectsAMalformedPinBeforeLookingUp(): void {
		$this->expectException(OCSForbiddenException::class);
		$this->expectExceptionMessage('PIN onjuist.');
		$this->service->validatePin(staffId: 'missing', pin: '12ab');
	}//end testValidatePinRejectsAMalformedPinBeforeLookingUp()

	public function testValidatePinIgnoresAnUnparseableLock(): void {
		$this->seedStaff('s-1', ['lockedUntil' => 'not a date']);
		$session = $this->service->validatePin(staffId: 's-1', pin: '1234');

		$this->assertSame('s-1', $session['staffId']);
		$this->assertSame('', $this->os->store['sch-posStaff']['s-1']['lockedUntil']);
	}//end testValidatePinIgnoresAnUnparseableLock()

	public function testValidatePinGivesEmptyPermissionsForARoleThatIsGone(): void {
		$this->seedStaff('s-1', ['posRole' => 'deleted-role']);
		$session = $this->service->validatePin(staffId: 's-1', pin: '1234');

		$this->assertSame(
			['canVoid' => false, 'maxDiscountPercent' => 0, 'canRefund' => false, 'canNoSale' => false, 'roleId' => '', 'roleName' => ''],
			$session['permissions']
		);
	}//end testValidatePinGivesEmptyPermissionsForARoleThatIsGone()

	public function testValidatePinStillSucceedsWhenTheLoginStampFails(): void {
		$this->seedStaff('s-1', []);
		$this->useFailingWrites(failSave: true, failDelete: false);

		$session = $this->service->validatePin(staffId: 's-1', pin: '1234');
		$this->assertSame('Seeded', $session['displayName']);
	}//end testValidatePinStillSucceedsWhenTheLoginStampFails()

	public function testGetPermissionsResolvesTheRoleOrNothing(): void {
		$this->seedStaff('s-1', []);
		$this->seedStaff('s-2', ['posRole' => '']);

		$perms = $this->service->getPermissions(staffId: 's-1');
		$this->assertSame(15, $perms['maxDiscountPercent']);
		$this->assertTrue($perms['canRefund']);
		$this->assertSame('Supervisor', $perms['roleName']);
		$this->assertSame($this->roleId, $perms['roleId']);

		$this->assertSame('', $this->service->getPermissions(staffId: 's-2')['roleId']);
	}//end testGetPermissionsResolvesTheRoleOrNothing()

	public function testAuthorizeStaffReturnsTheFullRow(): void {
		$this->seedStaff('s-1', []);
		$staff = $this->service->authorizeStaff(staffId: 's-1', userId: 'admin');

		$this->assertSame('s-1', $staff['id']);
		$this->assertArrayHasKey('pinHash', $staff);
	}//end testAuthorizeStaffReturnsTheFullRow()
	public function testAFailedPinOnARowWithoutAnIdWritesNothing(): void {
		$this->seedStaff('', []);
		$before = $this->os->store['sch-posStaff'][''];

		try {
			$this->service->validatePin(staffId: '', pin: '9999');
			$this->fail('A wrong PIN must be refused.');
		} catch (OCSForbiddenException $e) {
			$this->assertSame('PIN onjuist.', $e->getMessage());
		}

		$this->assertSame($before, $this->os->store['sch-posStaff']['']);
	}//end testAFailedPinOnARowWithoutAnIdWritesNothing()
}//end class
