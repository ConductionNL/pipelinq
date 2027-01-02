<?php

/**
 * Pipelinq KccWerkplekService.
 *
 * Server-side aggregation of the KCC agent workspace state — the assigned
 * requests, open tasks and the current agent's profile — into
 * a single payload so the unified workspace UI does not have to perform
 * N+1 client-side queries on every page load (REQ-KWP-010 / REQ-KWP-020 /
 * REQ-KWP-050).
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
 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\KccWerkplekServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterId;
use OCA\Pipelinq\Util\SerialisedPayload;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * KCC Werkplek workspace state aggregator.
 *
 * Returns a single merged payload for the workspace page (assigned requests,
 * open tasks, agent profile) and applies idempotent availability
 * toggles to the user's `agentProfile`.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregator fans out over several
 *   independent OR read facades; each branch is guard-heavy but flat.
 *
 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
 */
class KccWerkplekService implements KccWerkplekServiceInterface {
	use SerialisedPayload;
	use ConfiguredRegisterId;

	/**
	 * Request statuses considered "open" for the inbox (REQ-KWP-020).
	 *
	 * @var array<int, string>
	 */
	private const OPEN_REQUEST_STATUSES = ['new', 'in_progress'];

	/**
	 * Task statuses considered "open" for the inbox (REQ-KWP-020).
	 *
	 * @var array<int, string>
	 */
	private const OPEN_TASK_STATUSES = ['open', 'in_progress'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container — used to resolve the
	 *                                      OpenRegister `ObjectService` lazily.
	 * @param IAppConfig $appConfig App config — used to read the
	 *                              register slug and schema slugs.
	 * @param LoggerInterface $logger Logger.
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket`
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *                                     supertype — the workspace inbox reads
	 *                                     `ticket` + `ticketType=request` instead
	 *                                     of the retired `request` schema.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private TicketServiceInterface $ticketService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface The OpenRegister object service.
	 *
	 * @throws RuntimeException If the OpenRegister app is not installed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Availability established before the reach (ADR-083). The container
		// lookup below names OpenRegister only as a string, so without this the
		// dependency is declared nowhere a reader or a gate can see it — and a
		// missing app is indistinguishable from a container that failed for
		// some other reason. See pipelinq#1160: the ADR's preferred shape is a
		// typed constructor property, which is a larger change than this one.
		if (class_exists('\OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException('The OpenRegister app is not installed');
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (\Throwable $e) {
			throw new RuntimeException(
				'OpenRegister ObjectService is not available',
				0,
				$e
			);
		}
	}//end getObjectService()

	/**
	 * Read a schema slug from the app config, falling back to a static key.
	 *
	 * @param string $schemaKey App config key (e.g. `task_schema`).
	 *
	 * @return string Resolved schema slug, or empty string when missing.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	private function getSchema(string $schemaKey): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
	}//end getSchema()

	/**
	 * Normalise an OpenRegister entity (object or array) to a plain array.
	 *
	 * @param mixed $object The object or array returned by ObjectService.
	 *
	 * @return array<string, mixed> Plain associative array.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	private function toArray(mixed $object): array {
		$serialised = $this->serialisedPayload(value: $object);
		if ($serialised === null && is_object($object) === true) {
			return (array)$object;
		}

		return ($serialised ?? []);
	}//end toArray()

	/**
	 * Find all objects of a given schema, swallowing OR outages so a partial
	 * workspace still renders (REQ-KWP-010 - the page must remain usable).
	 *
	 * @param string $schemaKey App config key (e.g. `task_schema`).
	 *
	 * @return array<int, array<string, mixed>> Plain object arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	private function findAllSafe(string $schemaKey): array {
		return $this->findSafe(schemaKey: $schemaKey, filters: [], failure: '[KccWerkplekService] findAll failed');
	}//end findAllSafe()

	/**
	 * Find objects of a schema matching the given equality / IN filters, pushing
	 * the filter down into OpenRegister (REQ-KWP-020 — the inbox is the user's
	 * assigned-and-open subset, not the whole register).
	 *
	 * The register + schema are always injected; the caller's `$filters` are the
	 * field criteria (a scalar value is `eq`, an array value is `IN`). Swallows
	 * OR outages so a partial workspace still renders, mirroring findAllSafe().
	 *
	 * @param string $schemaKey App config key (e.g. `task_schema`).
	 * @param array<string, mixed> $filters Field criteria (eq / IN).
	 *
	 * @return array<int, array<string, mixed>> Plain object arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-query-pushdown-batch-3/tasks.md#task-2.2
	 */
	private function findFilteredSafe(string $schemaKey, array $filters): array {
		return $this->findSafe(schemaKey: $schemaKey, filters: $filters, failure: '[KccWerkplekService] filtered findAll failed');
	}//end findFilteredSafe()

	/**
	 * Find objects of a schema matching the filters, logging an unconfigured
	 * schema or a failed read and answering [] for either.
	 *
	 * @param string               $schemaKey App config key (e.g. `task_schema`).
	 * @param array<string, mixed> $filters   Field criteria (eq / IN).
	 * @param string               $failure   Warning logged when the read fails.
	 *
	 * @return array<int, array<string, mixed>> Plain object arrays.
	 */
	private function findSafe(string $schemaKey, array $filters, string $failure): array {
		$register = $this->registerId();
		$schema = $this->getSchema(schemaKey: $schemaKey);
		if ($register === '' || $schema === '') {
			$this->logger->info(
				message: '[KccWerkplekService] register or schema not configured',
				context: ['schemaKey' => $schemaKey]
			);
			return [];
		}

		$results = $this->readSafe(
			filters: array_merge(['register' => $register, 'schema' => $schema], $filters),
			log: ['schemaKey' => $schemaKey, 'failure' => $failure]
		);

		return array_values(array_map(fn ($result) => $this->toArray(object: $result), $results));
	}//end findSafe()

	/**
	 * Run one OpenRegister findAll, logging $failure and answering [] when it throws.
	 *
	 * @param array<string, mixed>                    $filters The complete filter set.
	 * @param array{schemaKey: string, failure: string} $log     The app config key, for the log context, and the
	 *                                                         warning logged when the read fails.
	 *
	 * @return array<int, mixed> The raw results.
	 */
	private function readSafe(array $filters, array $log): array {
		try {
			return $this->getObjectService()->findAll(config: ['filters' => $filters]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: $log['failure'],
				context: ['schemaKey' => $log['schemaKey'], 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end readSafe()

	/**
	 * Find tickets of one subtype matching the given equality / IN filters.
	 *
	 * The `request` subtype of the unified `ticket` schema replaces the retired
	 * `request` schema (unify-ticket-supertype); resolution goes through
	 * {@see TicketService} so register/schema/discriminator stay in one place.
	 * TicketService::findByType already degrades to `[]` on an unprovisioned
	 * install or an OR outage, mirroring findFilteredSafe()'s fail-soft contract
	 * so a partial workspace still renders.
	 *
	 * @param string $ticketType One of the TicketServiceInterface::TYPE_* constants.
	 * @param array<string, mixed> $filters Field criteria (eq / IN).
	 *
	 * @return array<int, array<string, mixed>> Plain object arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-query-pushdown-batch-3/tasks.md#task-2.2
	 */
	private function findTicketsSafe(string $ticketType, array $filters): array {
		if ($this->ticketService->isConfigured() === false) {
			$this->logger->info(
				message: '[KccWerkplekService] register or ticket schema not configured',
				context: ['ticketType' => $ticketType]
			);
			return [];
		}

		$out = [];
		foreach ($this->ticketService->findByType($ticketType, $filters) as $result) {
			$out[] = $this->toArray(object: $result);
		}

		return $out;
	}//end findTicketsSafe()

	/**
	 * Build the aggregated workspace state payload for one agent.
	 *
	 * Returns the agent profile (with sensible defaults if none exists),
	 * the assigned-and-open requests and the open tasks assigned to the user.
	 *
	 * @param string $userId Nextcloud user UID of the agent.
	 *
	 * @return array{agentProfile: array<string, mixed>, assignedRequests: array<int, array<string, mixed>>,
	 *               openTasks: array<int, array<string, mixed>>} Workspace state.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Sequential guard clauses assembling one payload; extraction adds no clarity.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	#[Override]
	public function getWorkspaceState(string $userId): array {
		// Push the assigned-and-open inbox subset down into OpenRegister instead
		// of hydrating every request/task. The prior PHP path compared
		// `(string)($row[assignee] ?? '') === $userId` — and `$userId` is the
		// authenticated UID (never empty), so a missing assignee never matched;
		// an `eq` filter on `assignee` reproduces this exactly. The matching
		// subset keeps OpenRegister's natural order (the prior loop applied no
		// sort), so the lists are unchanged.
		$assignedRequests = $this->findTicketsSafe(
			ticketType: TicketServiceInterface::TYPE_REQUEST,
			filters: ['assignee' => $userId, 'status' => self::OPEN_REQUEST_STATUSES]
		);

		$openTasks = $this->findFilteredSafe(
			schemaKey: 'task_schema',
			filters: ['assigneeUserId' => $userId, 'status' => self::OPEN_TASK_STATUSES]
		);

		$agentProfile = $this->agentProfileFor(
			userId: $userId,
			candidates: $this->findAllSafe(schemaKey: 'agentProfile_schema')
		);

		return [
			'agentProfile' => $agentProfile,
			'assignedRequests' => $assignedRequests,
			'openTasks' => $openTasks,
		];
	}//end getWorkspaceState()

	/**
	 * The agent profile of one user out of all profiles; sensible defaults when none exists.
	 *
	 * @param string                           $userId     Nextcloud user UID of the agent.
	 * @param array<int, array<string, mixed>> $candidates All agent profile objects.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private function agentProfileFor(string $userId, array $candidates): array {
		foreach ($candidates as $candidate) {
			if ((string)($candidate['userId'] ?? '') === $userId) {
				return self::profileOf(candidate: $candidate, userId: $userId);
			}
		}

		return [
			'userId' => $userId,
			'isAvailable' => false,
			'maxConcurrent' => 0,
			'skills' => [],
		];
	}//end agentProfileFor()

	/**
	 * One stored agent profile, as the workspace reads it.
	 *
	 * @param array<string, mixed> $candidate The agent profile object.
	 * @param string               $userId    Nextcloud user UID of the agent.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private static function profileOf(array $candidate, string $userId): array {
		return [
			'id' => (string)($candidate['id'] ?? ($candidate['@self']['id'] ?? '')),
			'userId' => $userId,
			'isAvailable' => (bool)($candidate['isAvailable'] ?? false),
			'maxConcurrent' => (int)($candidate['maxConcurrent'] ?? 0),
			'skills' => (array)($candidate['skills'] ?? []),
		];
	}//end profileOf()

	/**
	 * Set the availability flag on the calling agent's profile.
	 *
	 * Idempotent: if no profile exists for `$userId` one is created with
	 * `userId` and `isAvailable` set. The caller's user ID is the only
	 * trusted identity — never accept a user ID from the request body.
	 *
	 * @param string $userId Nextcloud user UID of the agent.
	 * @param bool $available Desired availability flag.
	 *
	 * @return array{userId: string, isAvailable: bool} The updated profile shape.
	 *
	 * @throws RuntimeException When OR is unavailable or the save fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-kcc-werkplek/tasks.md#task-2
	 */
	#[Override]
	public function setAvailability(string $userId, bool $available): array {
		[$register, $schema] = $this->agentProfileScope();
		$objectService = $this->getObjectService();

		// Try to find an existing profile for this user.
		$existingData = $this->findAgentProfile(objectService: $objectService, register: $register, schema: $schema, userId: $userId);
		$payload = $this->availabilityPayload(existingData: $existingData, userId: $userId, available: $available);

		try {
			$saveId = $this->profileSaveId(existingData: $existingData);
			$objectService->saveObject(
				$payload,
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $saveId)
			);
		} catch (\Throwable $e) {
			throw $this->availabilitySaveFailed(e: $e);
		}

		return ['userId' => $userId, 'isAvailable' => $available];
	}//end setAvailability()

	/**
	 * The register and agentProfile schema, or an exception when either is missing.
	 *
	 * @return array{0: string, 1: string} The register and schema ids.
	 *
	 * @throws RuntimeException When the agentProfile schema is not configured.
	 */
	private function agentProfileScope(): array {
		$register = $this->registerId();
		$schema = $this->getSchema(schemaKey: 'agentProfile_schema');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('agentProfile schema is not configured');
		}

		return [$register, $schema];
	}//end agentProfileScope()

	/**
	 * The stored profile of one agent, or an empty array when none is found or the lookup fails.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService The object service.
	 * @param string                                             $register      The register id.
	 * @param string                                             $schema        The agentProfile schema id.
	 * @param string                                             $userId        Nextcloud user UID of the agent.
	 *
	 * @return array<string, mixed>
	 */
	private function findAgentProfile(
		\OCA\OpenRegister\Contract\ObjectServiceInterface $objectService,
		string $register,
		string $schema,
		string $userId,
	): array {
		try {
			$results = $objectService->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema]]);
			return $this->matchingProfile(results: $results, userId: $userId);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[KccWerkplekService] setAvailability lookup failed', context: ['error' => $e->getMessage()]);
		}

		return [];
	}//end findAgentProfile()

	/**
	 * The first profile of one agent among the found rows, or an empty array.
	 *
	 * @param iterable<mixed> $results The found profile rows.
	 * @param string          $userId  Nextcloud user UID of the agent.
	 *
	 * @return array<string, mixed>
	 */
	private function matchingProfile(iterable $results, string $userId): array {
		foreach ($results as $result) {
			$arr = $this->toArray(object: $result);
			if ((string)($arr['userId'] ?? '') === $userId) {
				return $arr;
			}
		}

		return [];
	}//end matchingProfile()

	/**
	 * Merge the existing profile with the new flag, preserving skills, maxConcurrent etc.
	 *
	 * @param array<string, mixed> $existingData The stored profile, or an empty array.
	 * @param string               $userId       Nextcloud user UID of the agent.
	 * @param bool                 $available    Desired availability flag.
	 *
	 * @return array<string, mixed> The profile to save.
	 */
	private function availabilityPayload(array $existingData, string $userId, bool $available): array {
		$payload = array_filter(
			$existingData,
			static fn (string $k): bool => $k !== '@self' && $k !== 'id',
			ARRAY_FILTER_USE_KEY
		);
		$payload['userId'] = $userId;
		$payload['isAvailable'] = $available;
		if (isset($payload['maxConcurrent']) === false) {
			$payload['maxConcurrent'] = 1;
		}

		return $payload;
	}//end availabilityPayload()

	/**
	 * The uuid to save the profile under, or null to create a new one.
	 *
	 * @param array<string, mixed> $existingData The stored profile, or an empty array.
	 *
	 * @return string|null
	 */
	private function profileSaveId(array $existingData): string|null {
		$existingId = (string)($existingData['@self']['id'] ?? $existingData['id'] ?? '');
		$saveId = null;
		if ($existingId !== '') {
			$saveId = $existingId;
		}

		return $saveId;
	}//end profileSaveId()

	/**
	 * Log a failed profile save and wrap it for the caller.
	 *
	 * @param \Throwable $e The save failure.
	 *
	 * @return RuntimeException The exception to throw.
	 */
	private function availabilitySaveFailed(\Throwable $e): RuntimeException {
		$this->logger->error(message: '[KccWerkplekService] saveObject failed', context: ['error' => $e->getMessage()]);
		return new RuntimeException('Failed to update agent availability', 0, $e);
	}//end availabilitySaveFailed()
}//end class
