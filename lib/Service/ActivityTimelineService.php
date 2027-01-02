<?php

/**
 * Pipelinq ActivityTimelineService.
 *
 * Service that aggregates CRM activity instances (contactmomenten, tasks,
 * emailLinks, calendarLinks, notes, WhatsApp/SMS messages) for an entity into
 * a unified timeline, and
 * provides worklog read/create operations stored as contactmomenten with
 * channel='worklog'.
 *
 * Since unify-ticket-supertype the contactmoment source is not a schema of its
 * own: contactmomenten (and therefore worklogs) are rows of the unified `ticket`
 * schema carrying `ticketType=contactmoment`, resolved through TicketService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-05-11-activity-timeline/tasks.md#task-1
 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-support-manual-entries
 * @spec openspec/specs/activity-timeline/spec.md#requirement-every-entity-must-have-a-timeline-view
 * @spec openspec/specs/activity-timeline/spec.md#requirement-activity-events-must-cover-all-entity-types
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ActivityTimelineServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Support\NonEmptyString;
use OCP\IAppConfig;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Aggregates CRM activity data from multiple OpenRegister schemas.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 *
 * @spec openspec/changes/archive/2026-05-11-activity-timeline/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class ActivityTimelineService implements ActivityTimelineServiceInterface {
	use NonEmptyString;

	/**
	 * Maximum allowed page size for list endpoints.
	 */
	private const MAX_LIMIT = 100;

	/**
	 * Default page size for list endpoints.
	 */
	private const DEFAULT_LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config service.
	 * @param IUserSession $userSession The current user session.
	 * @param LoggerInterface $logger The logger.
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket` supertype —
	 *                                     contactmomenten (incl. worklogs) are tickets with
	 *                                     `ticketType=contactmoment`, not their own schema.
	 * @param ActivityTimelineReader $reader Reads the raw rows of every source.
	 * @param ActivityItemNormalizer $itemNormalizer Turns a source row into an activity item.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private TicketServiceInterface $ticketService,
		private readonly ActivityTimelineReader $reader,
		private readonly ActivityItemNormalizer $itemNormalizer,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Read the configured register and schema IDs.
	 *
	 * `contactmoment` is not a schema of its own: since unify-ticket-supertype
	 * it is `ticket` narrowed by `ticketType`, resolved via TicketService.
	 *
	 * Fails closed: '' means the source MUST NOT be queried — ObjectService
	 * skips setRegister()/setSchema() on '', leaving the request's leftover
	 * context. `register` is logged when unset; optional schema ids are not,
	 * as collectActivities() drops them (a supported degraded mode).
	 *
	 * @return array<string,string> Map of source-key => value.
	 */
	private function getConfig(): array {
		$register = $this->registerResolver->resolve();
		$task = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');
		$emailLink = $this->appConfig->getValueString(AppIdentity::APP_ID, 'emailLink_schema', '');
		$calendarLink = $this->appConfig->getValueString(AppIdentity::APP_ID, 'calendarLink_schema', '');
		if ($register === '') {
			$this->logger->warning('Pipelinq: "register" is not configured; the activity timeline is refused, not run unscoped');
		}

		return [
			'register' => $register,
			'interaction' => $this->ticketService->getSchemaId(),
			'task' => $task,
			'emailLink' => $emailLink,
			'calendarLink' => $calendarLink,
		];
	}//end getConfig()

	/**
	 * Build the merged, sorted, paginated activity timeline for an entity.
	 *
	 * @param string $entityType The entity type (client|request|lead|contact).
	 * @param string $entityId The entity UUID.
	 * @param array<string,mixed> $params Request parameters: from, to, types[], _page, _limit.
	 *
	 * @return array{items: array<int,array<string,mixed>>, total: int, page: int, pages: int}
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-every-entity-must-have-a-timeline-view
	 */
	#[Override]
	public function getTimeline(string $entityType, string $entityId, array $params): array {
		return $this->timeline(entity: new TimelineEntity(entityType: $entityType, entityId: $entityId), params: $params);
	}//end getTimeline()

	/**
	 * Build the merged, sorted, paginated activity timeline for an entity.
	 *
	 * @param TimelineEntity      $entity The entity.
	 * @param array<string,mixed> $params Request parameters: from, to, types[], _page, _limit.
	 *
	 * @return array{items: array<int,array<string,mixed>>, total: int, page: int, pages: int}
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-every-entity-must-have-a-timeline-view
	 */
	public function timeline(TimelineEntity $entity, array $params): array {
		$pageRequest = $this->pageRequest(params: $params);

		// If no register is configured, return an empty timeline (do not raise).
		$config = $this->getConfig();
		if ($config['register'] === '') {
			return $this->emptyResult(page: $pageRequest->page);
		}

		$run = new TimelineRun(entity: $entity, filter: $this->timelineFilter(params: $params));
		$merged = $this->collectActivities(run: $run, config: $config);

		// Sort by date descending (newest first).
		usort(
			$merged,
			static function (array $left, array $right): int {
				return strcmp((string)($right['date'] ?? ''), (string)($left['date'] ?? ''));
			}
		);

		return (new TimelinePages())->timelinePage(merged: $merged, pageRequest: $pageRequest);
	}//end timeline()

	/**
	 * The page and the clamped page size a request asks for.
	 *
	 * @param array<string,mixed> $params Request parameters: _page, _limit.
	 *
	 * @return PageRequest The page request.
	 */
	private function pageRequest(array $params): PageRequest {
		return new PageRequest(
			page: max(1, (int)($params['_page'] ?? 1)),
			limit: $this->normaliseLimit(rawLimit: ($params['_limit'] ?? null))
		);
	}//end pageRequest()

	/**
	 * The types and date bounds a request narrows the timeline to.
	 *
	 * @param array<string,mixed> $params Request parameters: types[], from, to.
	 *
	 * @return TimelineFilter The filter.
	 */
	private function timelineFilter(array $params): TimelineFilter {
		$types = $this->normaliseTypes(rawTypes: ($params['types'] ?? null));
		[$from, $to] = $this->extractDateBounds(params: $params);

		return new TimelineFilter(types: $types, bounds: new DateBounds(from: $from, to: $to));
	}//end timelineFilter()

	/**
	 * Clamp a raw limit param into the [1, MAX_LIMIT] range.
	 *
	 * @param mixed $rawLimit The raw `_limit` request param.
	 *
	 * @return int The clamped page size.
	 */
	private function normaliseLimit(mixed $rawLimit): int {
		$limit = (int)($rawLimit ?? self::DEFAULT_LIMIT);
		if ($limit <= 0) {
			$limit = self::DEFAULT_LIMIT;
		}

		if ($limit > self::MAX_LIMIT) {
			$limit = self::MAX_LIMIT;
		}

		return $limit;
	}//end normaliseLimit()

	/**
	 * Query every configured schema and the extra sources, and merge the
	 * normalized activities for an entity.
	 *
	 * @param TimelineRun         $run    The entity and the filter.
	 * @param array<string,mixed> $config The resolved register/schema config.
	 *
	 * @return array<int,array<string,mixed>> The merged, unsorted activities.
	 */
	private function collectActivities(TimelineRun $run, array $config): array {
		$merged = $this->schemaActivities(run: $run, config: $config);

		return $this->withoutDuplicateEvents(
			activities: array_merge($merged, $this->extraSourceActivities(run: $run, registerId: $config['register']))
		);
	}//end collectActivities()

	/**
	 * Drop calendar items whose event UID another item already shows.
	 *
	 * The calendar leaf's item wins: it is read live, the others may be stale
	 * copies. Items without a UID are never dropped.
	 *
	 * @param array<int,array<string,mixed>> $activities The merged items.
	 *
	 * @return array<int,array<string,mixed>> The items, each event once.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-leaf-linked-events-appear-on-the-record-timeline
	 */
	public function withoutDuplicateEvents(array $activities): array {
		$leafUids = $this->calendarLeafUids(activities: $activities);
		return $this->keepEachEventOnce(activities: $activities, leafUids: $leafUids);
	}//end withoutDuplicateEvents()

	/**
	 * The UIDs the calendar leaf delivered, as a set.
	 *
	 * @param array<int,array<string,mixed>> $activities The merged items.
	 *
	 * @return array<string, true>
	 */
	private function calendarLeafUids(array $activities): array {
		$leafUids = [];
		foreach ($activities as $activity) {
			if (($activity['metadata']['source'] ?? null) === 'calendar-leaf') {
				$leafUids[(string)$activity['metadata']['uid']] = true;
			}
		}

		return $leafUids;
	}//end calendarLeafUids()

	/**
	 * Keep every non-event item, and each calendar event once, the leaf's copy first.
	 *
	 * @param array<int,array<string,mixed>> $activities The merged items.
	 * @param array<string, true>            $leafUids   The UIDs the calendar leaf delivered.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function keepEachEventOnce(array $activities, array $leafUids): array {
		$seen = [];
		$kept = [];
		foreach ($activities as $activity) {
			$uid = (string)($activity['metadata']['uid'] ?? '');
			if ($uid === '' || ($activity['type'] ?? '') !== 'calendar') {
				$kept[] = $activity;
				continue;
			}

			if ($this->isShadowedEvent(activity: $activity, known: ['uid' => $uid, 'seen' => $seen, 'leafUids' => $leafUids]) === true) {
				continue;
			}

			$seen[$uid] = true;
			$kept[] = $activity;
		}

		return $kept;
	}//end keepEachEventOnce()

	/**
	 * Whether a calendar event was kept already, or is a stale copy of one the leaf delivered.
	 *
	 * @param array<string,mixed> $activity The item.
	 * @param array{uid: string, seen: array<string, true>, leafUids: array<string, true>} $known Its event UID, the UIDs kept so far
	 *        and the UIDs the calendar leaf delivered.
	 *
	 * @return bool
	 */
	private function isShadowedEvent(array $activity, array $known): bool {
		$uid = $known['uid'];
		$fromLeaf = (($activity['metadata']['source'] ?? null) === 'calendar-leaf');
		return (isset($known['seen'][$uid]) === true || ($fromLeaf === false && isset($known['leafUids'][$uid]) === true));
	}//end isShadowedEvent()

	/**
	 * The activities of every configured schema the filter includes.
	 *
	 * @param TimelineRun         $run    The entity and the filter.
	 * @param array<string,mixed> $config The resolved register/schema config.
	 *
	 * @return array<int,array<string,mixed>> The normalized activities, in source order.
	 */
	private function schemaActivities(TimelineRun $run, array $config): array {
		$merged = [];
		$perSchemaFilters = $this->resolveEntityQueryParams(entityType: $run->entity->entityType, entityId: $run->entity->entityId);
		foreach ($perSchemaFilters as $sourceType => $sourceFilter) {
			// Skip filtered-out types (only if the user explicitly limited types) and unconfigured schemas.
			if ($this->includesSource(run: $run, sourceType: $sourceType) === false || ($config[$sourceType] ?? '') === '') {
				continue;
			}

			$objects = $this->reader->query(registerId: $config['register'], schemaId: $config[$sourceType], filters: $sourceFilter);
			$source = new TimelineSource(sourceType: $sourceType, objects: $objects);
			$merged = array_merge($merged, $this->normalizeSourceObjects(source: $source, run: $run));
		}

		return $merged;
	}//end schemaActivities()

	/**
	 * The activities of the notes, messages, bookings and linked emails the
	 * filter includes; each source is read only when it is included.
	 *
	 * @param TimelineRun $run        The entity and the filter.
	 * @param string      $registerId The configured register.
	 *
	 * @return array<int,array<string,mixed>> The normalized activities, in source order.
	 */
	private function extraSourceActivities(TimelineRun $run, string $registerId): array {
		$merged = [];
		foreach ($this->extraSources(run: $run, registerId: $registerId) as $sourceType => $read) {
			if ($this->includesSource(run: $run, sourceType: $sourceType) === true) {
				$source = new TimelineSource(sourceType: $sourceType, objects: $read());
				$merged = array_merge($merged, $this->normalizeSourceObjects(source: $source, run: $run));
			}
		}

		return $merged;
	}//end extraSourceActivities()

	/**
	 * The readers of the sources that are not a configured schema.
	 *
	 * @param TimelineRun $run        The entity and the filter.
	 * @param string      $registerId The configured register.
	 *
	 * @return array<string,callable(): array<mixed>> Source type => reader.
	 */
	private function extraSources(TimelineRun $run, string $registerId): array {
		$entityType = $run->entity->entityType;
		$entityId = $run->entity->entityId;
		return [
			'note' => fn (): array => $this->reader->notes(entityId: $entityId),
			'message' => fn (): array => $this->reader->messages(entityType: $entityType, entityId: $entityId, registerId: $registerId),
			'booking' => fn (): array => $this->reader->bookings(entityType: $entityType, entityId: $entityId, registerId: $registerId),
			'linkedEmail' => fn (): array => $this->reader->linkedEmails(entityId: $entityId),
			'leafEvent' => fn (): array => $this->reader->linkedEvents(entityId: $entityId),
		];
	}//end extraSources()

	/**
	 * Whether the filter includes a source: always without a types filter.
	 *
	 * @param TimelineRun $run        The entity and the filter.
	 * @param string      $sourceType The source type.
	 *
	 * @return bool True when the source's activity type is shown.
	 */
	private function includesSource(TimelineRun $run, string $sourceType): bool {
		return $run->filter->types === null
			|| in_array($this->sourceToActivityType(sourceType: $sourceType), $run->filter->types, true) === true;
	}//end includesSource()

	/**
	 * Extract the optional from/to date bounds from request params.
	 *
	 * @param array<string,mixed> $params Request params.
	 *
	 * @return array{0: string|null, 1: string|null} The [from, to] bounds.
	 */
	private function extractDateBounds(array $params): array {
		$from = null;
		if (isset($params['from']) === true && $params['from'] !== '') {
			$from = (string)$params['from'];
		}

		$to = null;
		if (isset($params['to']) === true && $params['to'] !== '') {
			$to = (string)$params['to'];
		}

		return [$from, $to];
	}//end extractDateBounds()

	/**
	 * Normalize one source's objects into activities, applying the date filter.
	 *
	 * @param TimelineSource $source The source type and its raw objects.
	 * @param TimelineRun    $run    The entity and the filter.
	 *
	 * @return array<int,array<string,mixed>> The normalized, in-range activities.
	 */
	private function normalizeSourceObjects(TimelineSource $source, TimelineRun $run): array {
		$activities = [];
		foreach ($source->objects as $object) {
			$normalized = $this->normalizeActivity(
				object: $object,
				origin: ['sourceType' => $source->sourceType, 'entityType' => $run->entity->entityType, 'entityId' => $run->entity->entityId]
			);
			if ($normalized !== null && $this->withinDateRange(date: $normalized['date'], bounds: $run->filter->bounds) === true) {
				$activities[] = $normalized;
			}
		}

		return $activities;
	}//end normalizeSourceObjects()

	/**
	 * Map an internal source-type (matching schema config key) onto the public activity type label.
	 *
	 * @param string $sourceType The source type as used in resolveEntityQueryParams keys.
	 *
	 * @return string The public activity type label.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-2
	 */
	private function sourceToActivityType(string $sourceType): string {
		return match ($sourceType) {
			'interaction' => 'interaction',
			'task' => 'task',
			'emailLink', 'linkedEmail' => 'email',
			'calendarLink', 'booking', 'leafEvent' => 'calendar',
			default => $sourceType,
		};
	}//end sourceToActivityType()

	/**
	 * Normalise the user-supplied types parameter into a list of accepted activity types,
	 * or null if no filter was supplied.
	 *
	 * @param mixed $rawTypes The raw `types` parameter (array, comma-separated string, or null).
	 *
	 * @return array<int,string>|null A list of activity types, or null if no filter applied.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-1
	 */
	private function normaliseTypes(mixed $rawTypes): ?array {
		if ($rawTypes === null || $rawTypes === '' || $rawTypes === []) {
			return null;
		}

		$result = $this->acceptedTypes(rawTypes: $rawTypes);
		if ($result === []) {
			return null;
		}

		return array_values(array_unique($result));
	}//end normaliseTypes()

	/**
	 * The accepted activity types a non-empty `types` parameter names, lower-cased, unknown ones dropped.
	 *
	 * @param mixed $rawTypes An array of types or a comma-separated string.
	 *
	 * @return array<int,string> The accepted types, possibly with repeats.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-1
	 */
	private function acceptedTypes(mixed $rawTypes): array {
		if (is_array($rawTypes) === false) {
			$rawTypes = explode(',', (string)$rawTypes);
		}

		$allowed = ['interaction', 'task', 'email', 'calendar', 'worklog', 'note', 'message'];
		$result = [];
		foreach ($rawTypes as $type) {
			$type = strtolower(trim((string)$type));
			if (in_array($type, $allowed, true) === true) {
				$result[] = $type;
			}
		}

		return $result;
	}//end acceptedTypes()

	/**
	 * Apply optional date range filtering to a normalised item.
	 *
	 * @param string|null $date   The item's date in ISO 8601 form (or null).
	 * @param DateBounds  $bounds Optional inclusive start and end dates.
	 *
	 * @return bool True if the date falls inside the requested range.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-4
	 */
	private function withinDateRange(?string $date, DateBounds $bounds): bool {
		if ($bounds->from === null && $bounds->to === null) {
			return true;
		}

		// Items without a readable date are filtered out when any date range is given.
		$itemTs = self::timestampOf(date: $date);
		if ($itemTs === null) {
			return false;
		}

		return $this->isAfterFrom(itemTs: $itemTs, from: $bounds->from)
			&& $this->isBeforeTo(itemTs: $itemTs, to: $bounds->to);
	}//end withinDateRange()

	/**
	 * The Unix timestamp of a date string, or null when it is empty or unreadable.
	 *
	 * @param string|null $date The item's date.
	 *
	 * @return int|null The timestamp, or null.
	 */
	private static function timestampOf(?string $date): ?int {
		if ($date === null || $date === '') {
			return null;
		}

		$timestamp = strtotime($date);
		if ($timestamp === false) {
			return null;
		}

		return $timestamp;
	}//end timestampOf()

	/**
	 * Whether an item timestamp is at or after the (optional) lower bound.
	 *
	 * @param int $itemTs The item's unix timestamp.
	 * @param string|null $from The lower bound date or null.
	 *
	 * @return bool True when no lower bound applies or the item is in range.
	 */
	private function isAfterFrom(int $itemTs, ?string $from): bool {
		if ($from === null) {
			return true;
		}

		$fromTs = strtotime($from);
		return $fromTs === false || $itemTs >= $fromTs;
	}//end isAfterFrom()

	/**
	 * Whether an item timestamp is at or before the (optional) inclusive upper bound.
	 *
	 * A bare date (length 10) is treated as end-of-day so the upper bound is inclusive.
	 *
	 * @param int $itemTs The item's unix timestamp.
	 * @param string|null $to The upper bound date or null.
	 *
	 * @return bool True when no upper bound applies or the item is in range.
	 */
	private function isBeforeTo(int $itemTs, ?string $to): bool {
		if ($to === null) {
			return true;
		}

		// To-date is inclusive: treat as end-of-day if it's a bare date.
		$toString = $to;
		if (strlen($to) === 10) {
			$toString = $to . 'T23:59:59';
		}

		$toTs = strtotime($toString);
		return $toTs === false || $itemTs <= $toTs;
	}//end isBeforeTo()

	/**
	 * Build per-source filter arrays for an entity-type/id pair.
	 *
	 * The `contactmoment` source reads the unified `ticket` schema, so its filter
	 * always carries the `ticketType` discriminator, and the back-reference to a
	 * request is the ticket field `parentTicket` (formerly contactmoment.request).
	 *
	 * @param string $entityType The entity type (client|request|lead|contact).
	 * @param string $entityId The entity UUID.
	 *
	 * @return array<string,array<string,mixed>> Map of source-type => filter array.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-every-entity-must-have-a-timeline-view
	 */
	public function resolveEntityQueryParams(string $entityType, string $entityId): array {
		$links = [
			'emailLink' => ['linkedEntityType' => $entityType, 'linkedEntityId' => $entityId],
			'calendarLink' => ['linkedEntityType' => $entityType, 'linkedEntityId' => $entityId],
		];

		return match ($entityType) {
			'client' => [
				'interaction' => [
					'ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT,
					'client' => $entityId,
				],
				'task' => ['clientId' => $entityId],
			] + $links,
			'request' => [
				'interaction' => [
					'ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT,
					'parentTicket' => $entityId,
				],
				'task' => ['requestId' => $entityId],
			] + $links,
			'lead', 'contact' => $links,
			default => [],
		};// End match.
	}//end resolveEntityQueryParams()

	/**
	 * Normalise a raw object array into the unified activity item shape.
	 *
	 * Every item carries `userName`, its author's display name (the user id
	 * when the user is unknown).
	 *
	 * @param array<string,mixed> $object The raw object array from OpenRegister.
	 * @param array{sourceType: string, entityType: string, entityId: string} $origin The internal source-type key
	 *        (interaction|task|emailLink|calendarLink|note|message) and the originating entityType and entityId for back-reference.
	 *
	 * @return array<string,mixed>|null The normalised item, or null if it should be skipped.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-activity-events-must-cover-all-entity-types
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-names-authors-by-display-name
	 */
	public function normalizeActivity(array $object, array $origin): ?array {
		return $this->itemNormalizer->normalize(
			source: ['type' => $origin['sourceType'], 'object' => $object],
			origin: new ActivityOrigin(entityType: $origin['entityType'], entityId: $origin['entityId'])
		);
	}//end normalizeActivity()

	/**
	 * Create a worklog entry as a contactmoment ticket with channel='worklog'.
	 *
	 * Written to the unified `ticket` schema with `ticketType=contactmoment`
	 * (unify-ticket-supertype) using the ticket field names: description
	 * (was summary), occurredAt (was contactedAt), assignee (was agent) and
	 * parentTicket (was request).
	 *
	 * The acting agent is derived from the current IUserSession and MUST NOT be
	 * supplied via request payload.
	 *
	 * @param string $entityType The entity type (client|request).
	 * @param string $entityId The entity UUID.
	 * @param array<string,mixed> $data The worklog data (duration, description, date).
	 *
	 * @return array<string,mixed> The normalised created worklog item.
	 *
	 * @throws \RuntimeException If configuration or services are missing.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-support-manual-entries
	 */
	#[Override]
	public function createWorklog(string $entityType, string $entityId, array $data): array {
		$config = $this->getConfig();
		if ($config['register'] === '' || $config['interaction'] === '') {
			throw new RuntimeException('Contactmoment register or schema not configured.');
		}

		$origin = [$entityType, $entityId];
		$payload = $this->linkedWorklog(payload: $this->worklogPayload(data: $data), origin: $origin);

		return $this->worklogItem(saved: $this->ticketService->save(TicketServiceInterface::TYPE_CONTACTMOMENT, $payload), origin: $origin);
	}//end createWorklog()

	/**
	 * The saved worklog as a timeline item of the entity it was logged on.
	 *
	 * @param mixed                       $saved  The saved contactmoment.
	 * @param array{0: string, 1: string} $origin The entity type (client|request) and UUID.
	 *
	 * @return array<string,mixed> The normalised item, or none.
	 */
	private function worklogItem(mixed $saved, array $origin): array {
		$normalized = $this->normalizeActivity(
			object: $this->extractObjectArray(saved: $saved),
			origin: ['sourceType' => 'interaction', 'entityType' => $origin[0], 'entityId' => $origin[1]]
		);

		return $normalized ?? [];
	}//end worklogItem()

	/**
	 * The worklog payload linked to its client, or to its parent request.
	 *
	 * @param array<string,mixed>         $payload The worklog payload.
	 * @param array{0: string, 1: string} $origin  The entity type (client|request) and UUID.
	 *
	 * @return array<string,mixed> The linked payload.
	 */
	private function linkedWorklog(array $payload, array $origin): array {
		[$entityType, $entityId] = $origin;
		if ($entityType === 'client') {
			$payload['client'] = $entityId;
		} elseif ($entityType === 'request') {
			$payload['parentTicket'] = $entityId;
		}

		return $payload;
	}//end linkedWorklog()

	/**
	 * The contact moment a worklog becomes, before it is tied to its entity.
	 *
	 * The assignee is the signed-in agent, never a payload value; a missing date is now.
	 *
	 * @param array<string,mixed> $data The worklog data (duration, description, date).
	 *
	 * @return array<string,mixed>
	 */
	private function worklogPayload(array $data): array {
		$user = $this->userSession->getUser();

		$agentUid = '';
		if ($user !== null) {
			$agentUid = (string)$user->getUID();
		}

		$duration = $this->stringOrNull(value: ($data['duration'] ?? null));
		$summary = $this->stringOrNull(value: ($data['description'] ?? null));
		$date = $this->stringOrNull(value: ($data['date'] ?? null)) ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return [
			'channel' => 'worklog',
			// A worklog is a handler writing down what they did, not contact
			// with the party, so it is internal by construction.
			'direction' => 'internal',
			'description' => $summary ?? '',
			'duration' => $duration ?? '',
			'occurredAt' => $date,
			'assignee' => $agentUid,
		];
	}//end worklogPayload()

	/**
	 * Return paginated worklog entries (contactmomenten where channel='worklog')
	 * for an entity, including a summed `totalDuration` field.
	 *
	 * @param string $entityType The entity type (client|request).
	 * @param string $entityId The entity UUID.
	 * @param array<string,mixed> $params Request parameters: _page, _limit.
	 *
	 * @return array{items: array<int,array<string,mixed>>, total: int, page: int, pages: int, totalDuration: string}
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-support-manual-entries
	 */
	#[Override]
	public function getWorklog(string $entityType, string $entityId, array $params): array {
		return $this->worklog(entity: new TimelineEntity(entityType: $entityType, entityId: $entityId), params: $params);
	}//end getWorklog()

	/**
	 * List the worklog entries for an entity, newest first, paged, with
	 * the total duration of all its entries.
	 *
	 * @param TimelineEntity      $entity The entity (client|request).
	 * @param array<string,mixed> $params Request params: _page, _limit.
	 *
	 * @return array{items: array<int,array<string,mixed>>, total: int, page: int, pages: int, totalDuration: string}
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-support-manual-entries
	 */
	public function worklog(TimelineEntity $entity, array $params): array {
		$pageRequest = $this->pageRequest(params: $params);

		$config = $this->getConfig();
		if ($config['register'] === '' || $config['interaction'] === '') {
			return ['items' => [], 'total' => 0, 'page' => $pageRequest->page, 'pages' => 1, 'totalDuration' => 'PT0S'];
		}

		$filters = self::worklogFilters(entity: $entity);
		$rawObjects = $this->reader->query(registerId: $config['register'], schemaId: $config['interaction'], filters: $filters);
		[$items, $totalSeconds] = $this->collectWorklogItems(rawObjects: $rawObjects, entity: $entity);

		usort(
			$items,
			static function (array $left, array $right): int {
				return strcmp((string)($right['date'] ?? ''), (string)($left['date'] ?? ''));
			}
		);

		$worklogPage = (new TimelinePages())->worklogPage(items: $items, pageRequest: $pageRequest);
		return $worklogPage + ['totalDuration' => $this->secondsToIsoDuration(seconds: $totalSeconds)];
	}//end worklog()

	/**
	 * The ticket filters of an entity's worklog.
	 *
	 * Worklogs are contactmoment tickets: narrow the unified `ticket` schema
	 * with the discriminator, and back-reference a request through the ticket
	 * field `parentTicket` (formerly contactmoment.request).
	 *
	 * @param TimelineEntity $entity The entity.
	 *
	 * @return array<string,string> The filters.
	 */
	private static function worklogFilters(TimelineEntity $entity): array {
		$filters = [
			'ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT,
			'channel' => 'worklog',
		];
		if ($entity->entityType === 'client') {
			$filters['client'] = $entity->entityId;
		} elseif ($entity->entityType === 'request') {
			$filters['parentTicket'] = $entity->entityId;
		}

		return $filters;
	}//end worklogFilters()

	/**
	 * Normalise worklog contactmoments and accumulate their total duration.
	 *
	 * @param iterable<mixed> $rawObjects The raw worklog objects from the query.
	 * @param TimelineEntity  $entity     The entity.
	 *
	 * @return array{0: array<int,array<string,mixed>>, 1: int} Tuple of (items, totalSeconds).
	 */
	private function collectWorklogItems(iterable $rawObjects, TimelineEntity $entity): array {
		$items = [];
		$totalSeconds = 0;
		foreach ($rawObjects as $object) {
			$normalised = $this->normalizeActivity(
				object: $object,
				origin: ['sourceType' => 'interaction', 'entityType' => $entity->entityType, 'entityId' => $entity->entityId]
			);
			if ($normalised === null) {
				continue;
			}

			$items[] = $normalised;
			$totalSeconds += $this->isoDurationToSeconds(duration: (string)($normalised['metadata']['duration'] ?? ''));
		}

		return [$items, $totalSeconds];
	}//end collectWorklogItems()

	/**
	 * Extract a plain array from an OpenRegister saveObject return value.
	 *
	 * @param mixed $saved The raw save result.
	 *
	 * @return array<string,mixed> The flat object array.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-3
	 */
	private function extractObjectArray(mixed $saved): array {
		if (is_array($saved) === true) {
			return $saved;
		}

		if (is_object($saved) === false) {
			return [];
		}

		return self::entityObject(saved: $saved) ?? (array)$saved;
	}//end extractObjectArray()

	/**
	 * The object data of a saved entity, with its uuid as `id` when the data has none.
	 *
	 * @param object $saved The saved entity.
	 *
	 * @return array<string, mixed>|null The data, or null when the entity has no array object data.
	 */
	private static function entityObject(object $saved): ?array {
		if (method_exists($saved, 'getObject') === false) {
			return null;
		}

		$value = $saved->getObject();
		if (is_array($value) === false) {
			return null;
		}

		if (isset($value['id']) === false && method_exists($saved, 'getUuid') === true) {
			$value['id'] = $saved->getUuid();
		}

		return $value;
	}//end entityObject()

	/**
	 * Parse an ISO 8601 duration string to seconds.
	 *
	 * Supports the common subset PT[H][M][S] and P[D]T[H][M][S]. Anything
	 * unparseable yields zero.
	 *
	 * @param string $duration The ISO 8601 duration (e.g. PT2H30M).
	 *
	 * @return int Total seconds.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-5
	 */
	private function isoDurationToSeconds(string $duration): int {
		if ($duration === '') {
			return 0;
		}

		try {
			$interval = new DateInterval($duration);
		} catch (Throwable $e) {
			return 0;
		}

		$seconds = (((($interval->y * 365) + ($interval->m * 30) + $interval->d) * 24) + $interval->h) * 3600;
		$seconds += ($interval->i * 60);
		$seconds += $interval->s;
		return $seconds;
	}//end isoDurationToSeconds()

	/**
	 * Format a total number of seconds as a compact ISO 8601 duration.
	 *
	 * @param int $seconds The number of seconds.
	 *
	 * @return string The ISO 8601 duration.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-activity-timeline/tasks.md#task-5
	 */
	private function secondsToIsoDuration(int $seconds): string {
		if ($seconds <= 0) {
			return 'PT0S';
		}

		$hours = intdiv($seconds, 3600);
		$minutes = intdiv(($seconds % 3600), 60);
		$secs = ($seconds % 60);

		$output = 'PT'.self::durationPart(amount: $hours, unit: 'H').self::durationPart(amount: $minutes, unit: 'M');
		// Seconds are written when there are any, or when they are the only part.
		if ($secs > 0 || $output === 'PT') {
			$output .= $secs.'S';
		}

		return $output;
	}//end secondsToIsoDuration()

	/**
	 * One part of an ISO 8601 duration, or nothing when the amount is zero.
	 *
	 * @param int    $amount The amount of the unit.
	 * @param string $unit   The unit letter.
	 *
	 * @return string The part, for example `2H`, or an empty string.
	 */
	private static function durationPart(int $amount, string $unit): string {
		if ($amount <= 0) {
			return '';
		}

		return $amount.$unit;
	}//end durationPart()

	/**
	 * Build an empty timeline result.
	 *
	 * @param int $page The requested page (echoed back).
	 *
	 * @return array{items: array<int,array<string,mixed>>, total: int, page: int, pages: int}
	 */
	private function emptyResult(int $page): array {
		return [
			'items' => [],
			'total' => 0,
			'page' => $page,
			'pages' => 1,
		];
	}//end emptyResult()
}//end class
