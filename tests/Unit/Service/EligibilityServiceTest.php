<?php

/**
 * Unit tests for EligibilityService — skill-match, gap steps, availability intersection.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/appointment-booking-03-skill-routing-eligibility/specs/appointment-booking/spec.md#req-apt-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\EligibilityService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for EligibilityService.
 *
 * Mocks `ObjectService` (the OR data path) and uses a real
 * {@see AvailabilityService} instance fed through the same mock so the
 * availability-intersection test exercises the genuine composition path.
 */
class EligibilityServiceTest extends TestCase {

	/**
	 * Service requiring `color-certified`.
	 *
	 * @var array<string, mixed>
	 */
	private const SERVICE_COLOR_REQUIRED = [
		'@self' => ['id' => 'svc-color'],
		'name' => 'Color treatment',
		'durationMinutes' => 60,
		'requiredSkills' => ['color-certified'],
		'multiStep' => [],
	];

	/**
	 * Service with no skill requirements.
	 *
	 * @var array<string, mixed>
	 */
	private const SERVICE_NO_SKILL = [
		'@self' => ['id' => 'svc-trim'],
		'name' => 'Trim',
		'durationMinutes' => 15,
		'requiredSkills' => [],
		'multiStep' => [],
	];

	/**
	 * Multi-step service: color (skill) -> gap (no resource) -> cut (any).
	 *
	 * @var array<string, mixed>
	 */
	private const SERVICE_MULTISTEP = [
		'@self' => ['id' => 'svc-color-cut'],
		'name' => 'Color + cut',
		'durationMinutes' => 120,
		'requiredSkills' => [],
		'multiStep' => [
			['durationMinutes' => 30, 'skillRequired' => 'color-certified', 'resourceType' => 'staff', 'allowGap' => false],
			['durationMinutes' => 60, 'skillRequired' => '',                'resourceType' => '',      'allowGap' => true],
			['durationMinutes' => 30, 'skillRequired' => '',                'resourceType' => 'staff', 'allowGap' => false],
		],
	];

	/**
	 * Certified stylist Sarah.
	 *
	 * @var array<string, mixed>
	 */
	private const RESOURCE_SARAH = [
		'@self' => ['id' => 'res-sarah'],
		'name' => 'Sarah',
		'type' => 'staff',
		'skills' => ['color-certified', 'cut'],
		'workingHours' => [
			['day' => 'monday', 'openTime' => '09:00', 'closeTime' => '17:30'],
		],
		'vacations' => [],
	];

	/**
	 * Certified stylist Mia.
	 *
	 * @var array<string, mixed>
	 */
	private const RESOURCE_MIA = [
		'@self' => ['id' => 'res-mia'],
		'name' => 'Mia',
		'type' => 'staff',
		'skills' => ['color-certified'],
		'workingHours' => [
			['day' => 'monday', 'openTime' => '09:00', 'closeTime' => '17:30'],
		],
		'vacations' => [],
	];

	/**
	 * Uncertified junior stylist Tom — no skills.
	 *
	 * @var array<string, mixed>
	 */
	private const RESOURCE_TOM = [
		'@self' => ['id' => 'res-tom'],
		'name' => 'Tom',
		'type' => 'staff',
		'skills' => [],
		'workingHours' => [
			['day' => 'monday', 'openTime' => '09:00', 'closeTime' => '17:30'],
		],
		'vacations' => [],
	];

	/**
	 * Build an EligibilityService backed by a configurable ObjectService mock.
	 *
	 * Both the service-under-test AND the wired AvailabilityService share the
	 * same mock so the availability-intersection test exercises the genuine
	 * composition path.
	 *
	 * @param ObjectServiceInterface $objectService The mock.
	 *
	 * @return EligibilityService
	 */
	private function buildService(ObjectServiceInterface $objectService): EligibilityService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: static function (string $app, string $key, string $default = ''): string {
				$values = [
					'register' => 'pipelinq',
					'resource_schema' => 'appointmentResource',
					'booking_schema' => 'appointmentBooking',
					'service_schema' => 'appointmentService',
					'availability_cache_schema' => 'availability-cache',
				];
				return ($values[$key] ?? $default);
			}
		);

		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$availability = new AvailabilityService(
			appConfig: $appConfig,
			cacheFactory: $cacheFactory,
			logger: $logger,
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);

		return new EligibilityService(
			appConfig: $appConfig,
			availabilityService: $availability,
			logger: $logger,
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
	}//end buildService()

	/**
	 * Stub the ObjectService::find call to return the right entity per id.
	 *
	 * Uses `mixed ...$args` so the closure tolerates the real OR signature
	 * (which has 7 params: id, _extend, files, register, schema, _rbac,
	 * _multitenancy) AND the unit-test stub signature (id, register, schema).
	 * In both cases args[0] is the id and the schema is in either args[2]
	 * (stub) or args[4] (real OR).
	 *
	 * @param ObjectServiceInterface $mock The mock to wire.
	 * @param array<string, array<string, mixed>> $bySchema Per-schema id->entity map.
	 *
	 * @return void
	 */
	private function wireFind(ObjectServiceInterface $mock, array $bySchema): void {
		$mock->method('find')->willReturnCallback(
			callback: static function (mixed ...$args) use ($bySchema): ?ObjectEntityInterface {
				$args = LegacyObjectArgs::positional(method: 'find', args: $args);
				$id = (string)($args[0] ?? '');
				$schema = '';
				if (isset($args[4]) === true && is_string($args[4]) === true) {
					// Real OR signature: register at args[3], schema at args[4].
					$schema = (string)$args[4];
				} elseif (isset($args[2]) === true && is_string($args[2]) === true) {
					// Pipelinq stub signature: register at args[1], schema at args[2].
					$schema = (string)$args[2];
				}

				$bucket = ($bySchema[$schema] ?? []);
				$row = ($bucket[$id] ?? null);
				if (is_array($row) === false) {
					return null;
				}

				return self::entity($row);
			}
		);
	}//end wireFind()

	/**
	 * Wrap a fixture row as the ObjectEntity OpenRegister actually returns.
	 *
	 * Since ADR-084 `find()` is declared `?ObjectEntityInterface`, not the bare
	 * array these fixtures are written as.
	 *
	 * @param array<string, mixed> $row The fixture row.
	 *
	 * @return ObjectEntity The row as an entity.
	 */
	private static function entity(array $row): ObjectEntity {
		$self = ($row['@self'] ?? []);
		$id = '';
		if (is_array($self) === true && isset($self['id']) === true) {
			$id = (string)$self['id'];
		} elseif (isset($row['id']) === true) {
			$id = (string)$row['id'];
		}

		$entity = new ObjectEntity();
		$entity->setUuid($id);
		$entity->setObject($row);

		return $entity;
	}//end entity()

	/**
	 * Stub the ObjectService::findAll call to return the right collection per schema.
	 *
	 * Uses `mixed ...$args` for the same reason as {@see wireFind()}; the
	 * first positional arg is the `$config` array in every signature.
	 *
	 * @param ObjectServiceInterface $mock The mock to wire.
	 * @param array<string, array<int, array<string, mixed>>> $bySchema Per-schema row list.
	 *
	 * @return void
	 */
	private function wireFindAll(ObjectServiceInterface $mock, array $bySchema): void {
		$mock->method('findAll')->willReturnCallback(
			callback: static function (mixed ...$args) use ($bySchema): array {
				$config = ($args[0] ?? []);
				if (is_array($config) === false) {
					return [];
				}

				$filters = ($config['filters'] ?? []);
				$schema = (string)($filters['schema'] ?? '');
				$rows = ($bySchema[$schema] ?? []);

				if (isset($filters['resourceId']) === true) {
					$needle = (string)$filters['resourceId'];
					$matched = [];
					foreach ($rows as $row) {
						$self = (is_array($row['@self'] ?? null) === true) ? $row['@self'] : [];
						$id = (string)($self['id'] ?? ($row['resourceId'] ?? ''));
						if ($id === $needle || ($row['resourceId'] ?? '') === $needle) {
							$matched[] = $row;
						}
					}

					return $matched;
				}

				return $rows;
			}
		);
	}//end wireFindAll()

	/**
	 * REQ-APT-004 scenario 1: only certified stylists are eligible.
	 *
	 * @return void
	 */
	public function testEligibleResourcesExcludesUncertifiedForSkillRequiredService(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc-color' => self::SERVICE_COLOR_REQUIRED]]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [self::RESOURCE_SARAH, self::RESOURCE_MIA, self::RESOURCE_TOM]]);

		$service = $this->buildService(objectService: $mock);
		$eligible = $service->getEligibleResources(serviceId: 'svc-color');

		$names = array_map(static fn (array $r): string => (string)$r['name'], $eligible);

		$this->assertContains(needle: 'Sarah', haystack: $names);
		$this->assertContains(needle: 'Mia', haystack: $names);
		$this->assertNotContains(needle: 'Tom', haystack: $names, message: 'Tom has no skills so cannot do color');
		$this->assertCount(expectedCount: 2, haystack: $eligible);

	}//end testEligibleResourcesExcludesUncertifiedForSkillRequiredService()

	/**
	 * REQ-APT-004 scenario 2: a resource with no skills is eligible for a
	 * service that requires no skills.
	 *
	 * @return void
	 */
	public function testResourceWithNoSkillsIsEligibleForNoSkillService(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc-trim' => self::SERVICE_NO_SKILL]]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [self::RESOURCE_TOM]]);

		$service = $this->buildService(objectService: $mock);
		$eligible = $service->getEligibleResources(serviceId: 'svc-trim');

		$this->assertCount(expectedCount: 1, haystack: $eligible);
		$this->assertSame(expected: 'Tom', actual: (string)$eligible[0]['name']);

	}//end testResourceWithNoSkillsIsEligibleForNoSkillService()

	/**
	 * REQ-APT-004 scenario 3: multi-step services apply step-specific skill
	 * filters; gap steps require no resource; any-stylist steps accept all.
	 *
	 * @return void
	 */
	public function testMultiStepServiceAppliesStepSpecificSkillFilters(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc-color-cut' => self::SERVICE_MULTISTEP]]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [self::RESOURCE_SARAH, self::RESOURCE_MIA, self::RESOURCE_TOM]]);

		$service = $this->buildService(objectService: $mock);
		$steps = $service->getEligibleResourcesPerStep(serviceId: 'svc-color-cut');

		$this->assertCount(expectedCount: 3, haystack: $steps);

		// Step 1: color-certified — only Sarah + Mia.
		$this->assertSame(expected: 'color-certified', actual: $steps[0]['skillRequired']);
		$this->assertFalse(condition: $steps[0]['allowGap']);
		$names0 = array_map(static fn (array $r): string => (string)$r['name'], $steps[0]['eligibleResources']);
		$this->assertContains(needle: 'Sarah', haystack: $names0);
		$this->assertContains(needle: 'Mia', haystack: $names0);
		$this->assertNotContains(needle: 'Tom', haystack: $names0);

		// Step 2: gap step — no resource required.
		$this->assertTrue(condition: $steps[1]['allowGap']);
		$this->assertSame(expected: [], actual: $steps[1]['eligibleResources']);

		// Step 3: any stylist — all 3.
		$this->assertSame(expected: '', actual: $steps[2]['skillRequired']);
		$this->assertFalse(condition: $steps[2]['allowGap']);
		$this->assertCount(expectedCount: 3, haystack: $steps[2]['eligibleResources']);

	}//end testMultiStepServiceAppliesStepSpecificSkillFilters()

	/**
	 * Empty-set rule: a resource with no skills is excluded when a service
	 * requires any skill, and the matchesSkillRequirements primitive returns
	 * false directly. This guards the ADR-012 single-seam invariant.
	 *
	 * @return void
	 */
	public function testMatchesSkillRequirementsAppliesSubsetSemantics(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service = $this->buildService(objectService: $mock);

		$this->assertTrue(condition: $service->matchesSkillRequirements(resource: ['skills' => []], requiredSkills: []));
		$this->assertTrue(condition: $service->matchesSkillRequirements(resource: ['skills' => ['a']], requiredSkills: []));
		$this->assertTrue(condition: $service->matchesSkillRequirements(resource: ['skills' => ['a', 'b']], requiredSkills: ['a']));
		$this->assertTrue(condition: $service->matchesSkillRequirements(resource: ['skills' => ['a', 'b']], requiredSkills: ['a', 'b']));

		$this->assertFalse(condition: $service->matchesSkillRequirements(resource: ['skills' => []], requiredSkills: ['a']));
		$this->assertFalse(condition: $service->matchesSkillRequirements(resource: ['skills' => ['b']], requiredSkills: ['a']));
		$this->assertFalse(condition: $service->matchesSkillRequirements(resource: ['skills' => ['a']], requiredSkills: ['a', 'b']));

	}//end testMatchesSkillRequirementsAppliesSubsetSemantics()

	/**
	 * Section 1 task 5: eligibility is intersected with availability so an
	 * eligible-but-unavailable resource (e.g. wrong weekday) is excluded.
	 *
	 * Sarah works Monday only; Mia works Monday only. Querying for a Sunday
	 * (2026-06-07) should return zero qualified resources even though both
	 * are skill-eligible.
	 *
	 * @return void
	 */
	public function testEligibleResourcesForSlotExcludesUnavailableResources(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(
			mock: $mock,
			bySchema: [
				'appointmentService' => ['svc-color' => self::SERVICE_COLOR_REQUIRED],
				'appointmentResource' => [
					'res-sarah' => self::RESOURCE_SARAH,
					'res-mia' => self::RESOURCE_MIA,
				],
			]
		);
		$this->wireFindAll(
			mock: $mock,
			bySchema: [
				'appointmentResource' => [self::RESOURCE_SARAH, self::RESOURCE_MIA],
				'appointmentBooking' => [],
			]
		);

		$service = $this->buildService(objectService: $mock);

		// 2026-06-07 is a Sunday — neither stylist works.
		$sunday = $service->getEligibleResourcesForSlot(serviceId: 'svc-color', date: '2026-06-07', durationMinutes: 60);
		$this->assertSame(expected: [], actual: $sunday);

		// 2026-06-01 is a Monday — both work, both skill-qualified.
		$monday = $service->getEligibleResourcesForSlot(serviceId: 'svc-color', date: '2026-06-01', durationMinutes: 60);
		$this->assertCount(expectedCount: 2, haystack: $monday);

	}//end testEligibleResourcesForSlotExcludesUnavailableResources()

	/**
	 * Empty serviceId / unknown service yields an empty list — defensive guard.
	 *
	 * @return void
	 */
	public function testEmptyAndUnknownServiceIdReturnsEmptyList(): void {
		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => []]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [self::RESOURCE_SARAH]]);

		$service = $this->buildService(objectService: $mock);

		$this->assertSame(expected: [], actual: $service->getEligibleResources(serviceId: ''));
		$this->assertSame(expected: [], actual: $service->getEligibleResources(serviceId: 'svc-missing'));
		$this->assertSame(expected: [], actual: $service->getEligibleResourcesPerStep(serviceId: ''));
		$this->assertSame(expected: [], actual: $service->getEligibleResourcesForSlot(serviceId: '', date: '2026-06-01', durationMinutes: 30));

	}//end testEmptyAndUnknownServiceIdReturnsEmptyList()

	/**
	 * A resource of the right type and skill matches; one on another type, and
	 * one without the required skill, do not (REQ-SRG-002).
	 *
	 * @return void
	 */
	public function testMatchingResourcesExcludesWrongTypeAndMissingSkill(): void {
		$serviceRoomSkill = [
			'@self' => ['id' => 'svc-passport'],
			'name' => 'Passport',
			'requiredSkills' => ['civil-affairs'],
			'requiredResourceTypes' => ['staff'],
			'multiStep' => [],
		];
		$deskStaff = ['@self' => ['id' => 'r-staff'], 'name' => 'Desk clerk', 'type' => 'staff', 'skills' => ['civil-affairs']];
		$roomWithSkill = ['@self' => ['id' => 'r-room'], 'name' => 'Room 1', 'type' => 'room', 'skills' => ['civil-affairs']];
		$staffNoSkill = ['@self' => ['id' => 'r-nostaff'], 'name' => 'Trainee', 'type' => 'staff', 'skills' => []];

		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc-passport' => $serviceRoomSkill]]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [$deskStaff, $roomWithSkill, $staffNoSkill]]);
		$service = $this->buildService(objectService: $mock);

		$names = array_map(static fn (array $r): string => (string)$r['name'], $service->getMatchingResources(serviceId: 'svc-passport'));

		$this->assertSame(expected: ['Desk clerk'], actual: $names);
		$this->assertSame(expected: 1, actual: $service->countMatchingResources(serviceId: 'svc-passport'));
	}//end testMatchingResourcesExcludesWrongTypeAndMissingSkill()

	/**
	 * An inactive resource and a non-bookable resource are not counted, even
	 * when they carry the required skill and type (REQ-SRG-002).
	 *
	 * @return void
	 */
	public function testMatchingResourcesExcludesInactiveAndNonBookable(): void {
		$service = [
			'@self' => ['id' => 'svc'],
			'name' => 'Service',
			'requiredSkills' => [],
			'requiredResourceTypes' => [],
			'multiStep' => [],
		];
		$active = ['@self' => ['id' => 'r-ok'], 'name' => 'Active', 'type' => 'staff', 'skills' => [], 'status' => 'active', 'bookable' => true];
		$inactive = ['@self' => ['id' => 'r-off'], 'name' => 'Inactive', 'type' => 'staff', 'skills' => [], 'status' => 'inactive', 'bookable' => true];
		$archived = ['@self' => ['id' => 'r-arch'], 'name' => 'Archived', 'type' => 'staff', 'skills' => [], 'status' => 'archived'];
		$notBookable = ['@self' => ['id' => 'r-nb'], 'name' => 'Hidden', 'type' => 'staff', 'skills' => [], 'status' => 'active', 'bookable' => false];
		$defaults = ['@self' => ['id' => 'r-def'], 'name' => 'Defaults', 'type' => 'staff', 'skills' => []];

		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc' => $service]]);
		$this->wireFindAll(mock: $mock, bySchema: ['appointmentResource' => [$active, $inactive, $archived, $notBookable, $defaults]]);
		$svc = $this->buildService(objectService: $mock);

		$names = array_map(static fn (array $r): string => (string)$r['name'], $svc->getMatchingResources(serviceId: 'svc'));

		// A missing status defaults to active and a missing bookable to bookable.
		$this->assertSame(expected: ['Active', 'Defaults'], actual: $names);
	}//end testMatchingResourcesExcludesInactiveAndNonBookable()

	/**
	 * The per-service count covers every service when asked for none, and only
	 * the named services when asked for some (REQ-SRG-002, the list page).
	 *
	 * @return void
	 */
	public function testMatchingResourceCountsPerService(): void {
		$svcA = ['@self' => ['id' => 'svc-a'], 'name' => 'A', 'requiredSkills' => ['x'], 'requiredResourceTypes' => [], 'multiStep' => []];
		$svcB = ['@self' => ['id' => 'svc-b'], 'name' => 'B', 'requiredSkills' => ['y'], 'requiredResourceTypes' => [], 'multiStep' => []];
		$hasX = ['@self' => ['id' => 'r1'], 'name' => 'HasX', 'type' => 'staff', 'skills' => ['x', 'y']];
		$hasYOnly = ['@self' => ['id' => 'r2'], 'name' => 'HasY', 'type' => 'staff', 'skills' => ['y']];

		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->wireFind(mock: $mock, bySchema: ['appointmentService' => ['svc-a' => $svcA, 'svc-b' => $svcB]]);
		$this->wireFindAll(mock: $mock, bySchema: [
			'appointmentService' => [$svcA, $svcB],
			'appointmentResource' => [$hasX, $hasYOnly],
		]);
		$service = $this->buildService(objectService: $mock);

		$this->assertSame(expected: ['svc-a' => 1, 'svc-b' => 2], actual: $service->matchingResourceCounts());
		$this->assertSame(expected: ['svc-a' => 1], actual: $service->matchingResourceCounts(serviceIds: ['svc-a', 'svc-a']));
	}//end testMatchingResourceCountsPerService()

	/**
	 * Counting every service reads the services and the resources once each and
	 * loads no service again, however many services there are (the services list
	 * took 0.25 s for 12 services: two finds and a resource list per service).
	 *
	 * @return void
	 */
	public function testMatchingResourceCountsForEveryServiceReadEachListOnce(): void {
		$svcA = ['@self' => ['id' => 'svc-a'], 'name' => 'A', 'requiredSkills' => ['x'], 'requiredResourceTypes' => ['staff'], 'multiStep' => []];
		$svcB = ['@self' => ['id' => 'svc-b'], 'name' => 'B', 'requiredSkills' => [], 'requiredResourceTypes' => ['room'], 'multiStep' => []];
		$hasX = ['@self' => ['id' => 'r1'], 'name' => 'HasX', 'type' => 'staff', 'skills' => ['x']];
		$room = ['@self' => ['id' => 'r2'], 'name' => 'Room', 'type' => 'room', 'skills' => []];

		$mock = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$mock->expects($this->never())->method('find');
		$read = [];
		$mock->method('findAll')->willReturnCallback(
			callback: static function (array $config = []) use (&$read, $svcA, $svcB, $hasX, $room): array {
				$schema = (string)($config['filters']['schema'] ?? '');
				$read[] = $schema;
				$rows = ['appointmentService' => [$svcA, $svcB], 'appointmentResource' => [$hasX, $room]];
				return array_map(static fn (array $row) => self::entity(row: $row), ($rows[$schema] ?? []));
			}
		);
		$service = $this->buildService(objectService: $mock);

		$this->assertSame(expected: ['svc-a' => 1, 'svc-b' => 1], actual: $service->matchingResourceCounts());
		sort($read);
		$this->assertSame(expected: ['appointmentResource', 'appointmentService'], actual: $read);
	}//end testMatchingResourceCountsForEveryServiceReadEachListOnce()
}//end class
