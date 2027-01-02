<?php

/**
 * Pipelinq EligibilityService.
 *
 * Skill-based eligibility for the appointment-booking surface (member 03 of 12).
 * Determines which Resources are qualified to perform a given Service by
 * intersecting `Service.requiredSkills` (or per-step `multiStep[*].skillRequired`)
 * with `Resource.skills`, then optionally narrows the result with member-02
 * availability so unqualified, unavailable resources never surface.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\Contracts\EligibilityServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterId;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Util\RowIdOf;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Resolve which Resources are eligible to perform a Service.
 *
 * Skill-routing source of truth (ADR-012): the booking domain MUST NOT
 * reimplement skill logic. The single matching primitive lives in this
 * service's {@see matchesSkillRequirements()} helper — every booking-domain
 * caller funnels through it so eligibility semantics stay aligned with
 * skill-routing. When the upstream `SkillMatchService` ships as a distinct
 * class (member 11 admin UI swaps the seam), this helper becomes a thin
 * delegate.
 *
 * The service is read-only: it loads `Service` + `Resource` entities via
 * OpenRegister and returns the qualified subset. Intersection with
 * availability is opt-in (`getEligibleResourcesForSlot()`).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Cohesive eligibility matching logic; splitting would fragment a single primitive.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
class EligibilityService implements EligibilityServiceInterface {
	use NullablePayloadToArray;
	use RowIdOf;
	use ConfiguredRegisterId;
	use InjectedObjectService;

	/**
	 * App-config key for the Service schema id/slug.
	 *
	 * @var string
	 */
	public const SERVICE_SCHEMA_KEY = 'service_schema';

	/**
	 * App-config key for the Resource schema id/slug.
	 *
	 * @var string
	 */
	public const RESOURCE_SCHEMA_KEY = 'resource_schema';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param AvailabilityService $availabilityService The availability seam (member 02).
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private AvailabilityService $availabilityService,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Return Resources qualified to perform the given Service.
	 *
	 * Loads the Service, reads `requiredSkills`, then filters the Resource
	 * collection so only resources whose `skills` cover every required skill
	 * are returned. Resources with no skills are eligible only when the Service
	 * requires no skills (the empty-set rule, REQ-APT-004 scenario 2).
	 *
	 * @param string $serviceId Service UUID/slug. Empty string returns an empty list.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function getEligibleResources(string $serviceId): array {
		if ($serviceId === '') {
			return [];
		}

		$service = $this->loadService(serviceId: $serviceId);
		if ($service === null) {
			return [];
		}

		return $this->eligibleAmong(service: $service, resources: $this->loadResources());
	}//end getEligibleResources()

	/**
	 * Return the Resources that MATCH a Service: the skill-eligible resources
	 * (the booking path's rule, REQ-APT-004) that are also active and bookable
	 * and of a resource type the Service asks for.
	 *
	 * The skill match is exactly {@see getEligibleResources()}; this adds the
	 * three filters REQ-SRG-002 names on top of it, so the list and the service
	 * page count the resources that could really be booked, not every skilled
	 * one. A Service that names no `requiredResourceTypes` accepts any type.
	 *
	 * @param string $serviceId Service UUID/slug. Empty returns an empty list.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-each-service-shows-the-resources-that-match-it-req-srg-002
	 */
	#[Override]
	public function getMatchingResources(string $serviceId): array {
		if ($serviceId === '') {
			return [];
		}

		$service = $this->loadService(serviceId: $serviceId);
		if ($service === null) {
			return [];
		}

		return $this->matchingAmong(service: $service, resources: $this->loadResources());
	}//end getMatchingResources()

	/**
	 * The resources among `$resources` whose skills cover the Service's required skills.
	 *
	 * @param array<string, mixed>             $service   The Service entity.
	 * @param array<int, array<string, mixed>> $resources The resources to choose from.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	private function eligibleAmong(array $service, array $resources): array {
		$required = $this->normaliseSkillList(value: ($service['requiredSkills'] ?? []));

		$eligible = [];
		foreach ($resources as $resource) {
			if ($this->matchesSkillRequirements(resource: $resource, requiredSkills: $required) === true) {
				$eligible[] = $resource;
			}
		}

		return $eligible;
	}//end eligibleAmong()

	/**
	 * The resources among `$resources` that match the Service: skill-eligible,
	 * active and bookable, and of a type the Service asks for.
	 *
	 * @param array<string, mixed>             $service   The Service entity.
	 * @param array<int, array<string, mixed>> $resources The resources to choose from.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-each-service-shows-the-resources-that-match-it-req-srg-002
	 */
	private function matchingAmong(array $service, array $resources): array {
		$types = $this->normaliseSkillList(value: ($service['requiredResourceTypes'] ?? []));

		$matching = [];
		foreach ($this->eligibleAmong(service: $service, resources: $resources) as $resource) {
			if ($this->isActiveBookable(resource: $resource) === false) {
				continue;
			}

			if ($types !== [] && in_array((string)($resource['type'] ?? ''), $types, true) === false) {
				continue;
			}

			$matching[] = $resource;
		}

		return $matching;
	}//end matchingAmong()

	/**
	 * The number of Resources that match a Service.
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-each-service-shows-the-resources-that-match-it-req-srg-002
	 */
	public function countMatchingResources(string $serviceId): int {
		return count($this->getMatchingResources(serviceId: $serviceId));
	}//end countMatchingResources()

	/**
	 * The matching-resource count per Service, for the services list. An empty
	 * `$serviceIds` counts every Service on the configured register/schema.
	 *
	 * @param array<int, string> $serviceIds The services to count, or [] for all.
	 *
	 * @return array<string, int> Service id to matching-resource count.
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-each-service-shows-the-resources-that-match-it-req-srg-002
	 */
	#[Override]
	public function matchingResourceCounts(array $serviceIds = []): array {
		// One resource read for the whole list; with no ids, the listed service
		// rows are counted as read instead of loading each service again.
		$resources = $this->loadResources();
		if ($serviceIds === []) {
			return $this->countsForEveryService(resources: $resources);
		}

		$counts = [];
		foreach ($serviceIds as $serviceId) {
			$id = (string)$serviceId;
			if ($id === '' || array_key_exists($id, $counts) === true) {
				continue;
			}

			$service = $this->loadService(serviceId: $id);
			$counts[$id] = 0;
			if ($service !== null) {
				$counts[$id] = count($this->matchingAmong(service: $service, resources: $resources));
			}
		}

		return $counts;
	}//end matchingResourceCounts()

	/**
	 * Whether a Resource is active and bookable. A missing `status` is the
	 * schema default `active`; a missing `bookable` is bookable, and only an
	 * explicit `false` hides it (as the booking availability search reads it).
	 *
	 * @param array<string, mixed> $resource The resource row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/specs/appointment-booking/spec.md#requirement-each-service-shows-the-resources-that-match-it-req-srg-002
	 */
	private function isActiveBookable(array $resource): bool {
		$status = (string)($resource['status'] ?? 'active');
		if ($status !== 'active') {
			return false;
		}

		return ($resource['bookable'] ?? true) !== false;
	}//end isActiveBookable()

	/**
	 * The matching-resource count of every Service on the configured register/schema.
	 *
	 * @param array<int, array<string, mixed>> $resources Every resource.
	 *
	 * @return array<string, int> Service id to matching-resource count.
	 */
	private function countsForEveryService(array $resources): array {
		$rows = $this->listRows(schemaKey: self::SERVICE_SCHEMA_KEY, failure: 'Pipelinq: service list failed for eligibility counts');

		$counts = [];
		foreach ($rows as $row) {
			$service = $this->toArray(object: $row);
			if ($service === null) {
				continue;
			}

			$id = $this->serviceIdOf(service: $service);
			if ($id !== '' && array_key_exists($id, $counts) === false) {
				$counts[$id] = count($this->matchingAmong(service: $service, resources: $resources));
			}
		}

		return $counts;
	}//end countsForEveryService()

	/**
	 * Every row of a schema on the configured register ([] when unconfigured or unreadable).
	 *
	 * @param string $schemaKey The app-config key of the schema.
	 * @param string $failure   The warning logged when the read fails.
	 *
	 * @return iterable<mixed>
	 */
	private function listRows(string $schemaKey, string $failure): iterable {
		$register = $this->registerId();
		$schema = $this->schemaId(key: $schemaKey);
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$rows = $this->getObjectService()->findAll(
				config: ['filters' => ['register' => $register, 'schema' => $schema]]
			);
		} catch (\Throwable $e) {
			$this->logger->warning($failure);
			return [];
		}

		return ($rows ?? []);
	}//end listRows()

	/**
	 * A Service's id: its @self id, else its own id.
	 *
	 * @param array<string, mixed> $service The Service entity.
	 *
	 * @return string
	 */
	private function serviceIdOf(array $service): string {
		$self = [];
		if (is_array($service['@self'] ?? null) === true) {
			$self = $service['@self'];
		}

		return (string)($self['id'] ?? ($service['id'] ?? ''));
	}//end serviceIdOf()

	/**
	 * Return per-step eligibility for a multi-step Service.
	 *
	 * For each step in `Service.multiStep`, produce an entry containing the
	 * step's `durationMinutes`, the `allowGap` flag, and the list of qualified
	 * Resources (empty for gap steps — gap steps require no resource). When
	 * the Service has no `multiStep`, a single synthetic step is returned with
	 * the full Service `requiredSkills`.
	 *
	 * @param string $serviceId Service UUID/slug. Empty string returns an empty list.
	 *
	 * @return array<int, array{stepIndex: int, durationMinutes: int,
	 *     skillRequired: string, allowGap: bool,
	 *     eligibleResources: array<int, array<string, mixed>>}>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function getEligibleResourcesPerStep(string $serviceId): array {
		if ($serviceId === '') {
			return [];
		}

		$service = $this->loadService(serviceId: $serviceId);
		if ($service === null) {
			return [];
		}

		$resources = $this->loadResources();
		$steps = $this->stepsOf(service: $service);

		$out = [];
		foreach ($steps as $index => $step) {
			$out[] = [
				'stepIndex' => $index,
				'durationMinutes' => $step['durationMinutes'],
				'skillRequired' => $step['skillRequired'],
				'allowGap' => $step['allowGap'],
				'eligibleResources' => $this->eligibleForStep(step: $step, resources: $resources),
			];
		}

		return $out;
	}//end getEligibleResourcesPerStep()

	/**
	 * A Service's normalised steps.
	 *
	 * Empty `multiStep` produces a single synthetic step using the Service's
	 * top-level `requiredSkills` (joined into one synthetic step that requires
	 * the full skill set; we collapse to one skill key for the step view by
	 * stringifying the first required skill — callers that need the full set
	 * should call {@see getEligibleResources()} instead) and its duration.
	 *
	 * @param array<string, mixed> $service The Service entity.
	 *
	 * @return array<int, array{durationMinutes: int, skillRequired: string, resourceType: string, allowGap: bool}>
	 */
	private function stepsOf(array $service): array {
		$multiStep = ($service['multiStep'] ?? []);
		$fallbackSkills = $this->normaliseSkillList(value: ($service['requiredSkills'] ?? []));
		$fallbackDuration = (int)($service['durationMinutes'] ?? 0);
		if (is_array($multiStep) === true && $multiStep !== []) {
			return $this->normaliseStepList(multiStep: $multiStep);
		}

		$skill = '';
		if ($fallbackSkills !== []) {
			$skill = (string)$fallbackSkills[0];
		}

		return [
			[
				'durationMinutes' => max(0, $fallbackDuration),
				'skillRequired' => $skill,
				'resourceType' => '',
				'allowGap' => false,
			],
		];
	}//end stepsOf()

	/**
	 * The resources qualified for a step (none for a gap step).
	 *
	 * @param array<string, mixed>             $step      The normalised step.
	 * @param array<int, array<string, mixed>> $resources Every resource.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function eligibleForStep(array $step, array $resources): array {
		$required = [];
		if ($step['skillRequired'] !== '') {
			$required = [$step['skillRequired']];
		}

		$eligibleForStep = [];
		if ($step['allowGap'] === false) {
			foreach ($resources as $resource) {
				if ($this->matchesSkillRequirements(resource: $resource, requiredSkills: $required) === true) {
					$eligibleForStep[] = $resource;
				}
			}
		}

		return $eligibleForStep;
	}//end eligibleForStep()

	/**
	 * Return Resources eligible AND available for a Service on a given date/duration.
	 *
	 * Composes {@see getEligibleResources()} with member-02 availability so the
	 * caller (member 04 BookingService, member 06 portal) receives only the
	 * subset that can actually be booked. A resource with zero free slots is
	 * excluded even when skill-qualified.
	 *
	 * @param string $serviceId Service UUID/slug.
	 * @param string $date ISO date `YYYY-MM-DD`.
	 * @param int $durationMinutes Service duration in minutes.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function getEligibleResourcesForSlot(string $serviceId, string $date, int $durationMinutes): array {
		if ($serviceId === '' || $date === '' || $durationMinutes <= 0) {
			return [];
		}

		$eligible = $this->getEligibleResources(serviceId: $serviceId);
		if ($eligible === []) {
			return [];
		}

		return $this->withFreeSlots(eligible: $eligible, slot: ['date' => $date, 'durationMinutes' => $durationMinutes]);
	}//end getEligibleResourcesForSlot()

	/**
	 * The resources that have at least one free slot on a date.
	 *
	 * @param array<int, array<string, mixed>>       $eligible The skill-qualified resources.
	 * @param array{date: string, durationMinutes: int} $slot     ISO date `YYYY-MM-DD` and service duration in minutes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withFreeSlots(array $eligible, array $slot): array {
		$withSlots = [];
		foreach ($eligible as $resource) {
			$resourceId = $this->idOf(object: $resource);
			if ($resourceId === '') {
				continue;
			}

			$slots = $this->availabilityService->computeAvailability(
				resourceId: $resourceId,
				date: $slot['date'],
				serviceDurationMinutes: $slot['durationMinutes']
			);
			if ($slots === []) {
				continue;
			}

			$withSlots[] = $resource;
		}

		return $withSlots;
	}//end withFreeSlots()

	/**
	 * Skill-match primitive — the booking domain's single ADR-012 seam.
	 *
	 * Empty `$requiredSkills` is satisfied by every Resource, INCLUDING a
	 * resource with no `skills` array. Non-empty `$requiredSkills` is
	 * satisfied only when the resource's `skills` covers EVERY required skill
	 * (subset-of semantics).
	 *
	 * Public so member 04 (BookingService) can reuse the primitive without
	 * re-entering the OR lookup path.
	 *
	 * @param array<string, mixed> $resource The resource entity.
	 * @param array<int, string> $requiredSkills Required skill slugs.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function matchesSkillRequirements(array $resource, array $requiredSkills): bool {
		if ($requiredSkills === []) {
			return true;
		}

		$resourceSkills = $this->normaliseSkillList(value: ($resource['skills'] ?? []));
		if ($resourceSkills === []) {
			return false;
		}

		foreach ($requiredSkills as $skill) {
			if (in_array($skill, $resourceSkills, true) === false) {
				return false;
			}
		}

		return true;
	}//end matchesSkillRequirements()

	/**
	 * Load a Service entity by id/slug.
	 *
	 * @param string $serviceId Service UUID/slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadService(string $serviceId): ?array {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::SERVICE_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$result = $this->getObjectService()->find(
				id: $serviceId,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq: service load failed for eligibility',
				['service' => $serviceId]
			);
			return null;
		}

		return $this->toArray(object: $result);
	}//end loadService()

	/**
	 * Load every Resource entity for the configured register/schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadResources(): array {
		$rows = $this->listRows(schemaKey: self::RESOURCE_SCHEMA_KEY, failure: 'Pipelinq: resource list failed for eligibility');

		$out = [];
		foreach ($rows as $row) {
			$resource = $this->toArray(object: $row);
			if ($resource !== null) {
				$out[] = $resource;
			}
		}

		return $out;
	}//end loadResources()

	/**
	 * Normalise each array entry of a multiStep list; other entries are dropped.
	 *
	 * @param array<mixed> $multiStep The raw `multiStep` list.
	 *
	 * @return array<int, array{durationMinutes: int, skillRequired: string, resourceType: string, allowGap: bool}>
	 */
	private function normaliseStepList(array $multiStep): array {
		$out = [];
		foreach ($multiStep as $step) {
			if (is_array($step) === false) {
				continue;
			}

			$out[] = $this->normaliseStep(step: $step);
		}

		return $out;
	}//end normaliseStepList()

	/**
	 * Normalise one multiStep entry.
	 *
	 * @param array<string, mixed> $step The raw step.
	 *
	 * @return array{durationMinutes: int, skillRequired: string, resourceType: string, allowGap: bool}
	 */
	private function normaliseStep(array $step): array {
		return [
			'durationMinutes' => max(0, (int)($step['durationMinutes'] ?? 0)),
			'skillRequired' => (string)($step['skillRequired'] ?? ''),
			'resourceType' => (string)($step['resourceType'] ?? ''),
			'allowGap' => (bool)($step['allowGap'] ?? false),
		];
	}//end normaliseStep()

	/**
	 * Coerce a raw `skills` / `requiredSkills` value into a list of strings.
	 *
	 * Non-array values and non-scalar entries are silently dropped.
	 *
	 * @param mixed $value Raw value (expected: list<string>).
	 *
	 * @return array<int, string>
	 */
	private function normaliseSkillList(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$out = [];
		foreach ($value as $entry) {
			if (is_string($entry) === false) {
				continue;
			}

			$trimmed = trim($entry);
			if ($trimmed === '') {
				continue;
			}

			$out[] = $trimmed;
		}

		return $out;
	}//end normaliseSkillList()
}//end class
