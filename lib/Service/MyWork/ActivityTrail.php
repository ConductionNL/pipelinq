<?php

/**
 * Pipelinq ActivityTrail.
 *
 * The latest audit-trail entries of a list of work items, newest first, in
 * the shape My work's Recent activity section lists them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\MyWork
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\MyWork;

use DateTimeInterface;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the audit trail of work items, newest first.
 *
 * The trail is read for the most recently changed items only, one read per
 * item, to keep the page cheap for a user with a long list.
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
 */
class ActivityTrail {

	/**
	 * How many entries the section shows.
	 *
	 * @var int
	 */
	public const LIMIT = 10;

	/**
	 * How many of the most recently changed items have their trail read.
	 *
	 * @var int
	 */
	public const ITEMS_READ = 20;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, for the audit trail.
	 * @param LoggerInterface        $logger        The logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The latest audit-trail entries of the given work items.
	 *
	 * Each entry: `{ id, action, changes, user, userName, created, title,
	 * kind, routeName, recordId }`, newest first, at most LIMIT. Read rows
	 * (someone opened the item) are no change and are left out. An item whose
	 * trail cannot be read is left out, so one broken object never empties
	 * the section.
	 *
	 * @param array<int, array<string, mixed>> $items The work items, as the worklist answers them.
	 *
	 * @return array<int, array<string, string>> The entries.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	public function latest(array $items): array {
		$entries = [];
		foreach ($this->recentlyChanged(items: $items) as $item) {
			foreach ($this->trailOf(item: $item) as $row) {
				$entry = $this->entry(row: $row, item: $item);
				if ($entry['action'] === 'read') {
					// Opening an item is logged as a read; it changes nothing, so it is no activity.
					continue;
				}

				$entries[] = $entry;
			}
		}

		usort($entries, fn (array $a, array $b): int => $this->timestamp(moment: $b['created']) <=> $this->timestamp(moment: $a['created']));

		return array_slice($entries, 0, self::LIMIT);
	}//end latest()

	/**
	 * The items changed most recently, at most ITEMS_READ of them.
	 *
	 * @param array<int, array<string, mixed>> $items The user's work items.
	 *
	 * @return array<int, array<string, mixed>> The items whose trail is read.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function recentlyChanged(array $items): array {
		$items = array_values(array_filter($items, fn (array $item): bool => $this->uuidOf(item: $item) !== ''));
		usort(
			$items,
			fn (array $a, array $b): int => $this->timestamp(moment: $this->updatedOf(item: $b)) <=> $this->timestamp(moment: $this->updatedOf(item: $a))
		);

		return array_slice($items, 0, self::ITEMS_READ);
	}//end recentlyChanged()

	/**
	 * The audit-trail rows of one item; none when they cannot be read.
	 *
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return array<int, mixed> The rows.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function trailOf(array $item): array {
		try {
			return array_values($this->objectService->getLogs(uuid: $this->uuidOf(item: $item), filters: $this->tableOf(item: $item)));
		} catch (Throwable $e) {
			$this->logger->info('Pipelinq: My work read no audit trail for an item', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end trailOf()

	/**
	 * One section entry from an audit-trail row and the item it belongs to.
	 *
	 * @param mixed                $row  The audit-trail row (an entity or an array).
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return array<string, string> The entry.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function entry(mixed $row, array $item): array {
		$values = $this->rowValues(row: $row);
		$user = (string)($values['user'] ?? '');

		return [
			'id'        => (string)($values['uuid'] ?? ($values['id'] ?? '')),
			'action'    => (string)($values['action'] ?? ''),
			'changes'   => $this->changesOf(action: (string)($values['action'] ?? ''), changed: ($values['changed'] ?? null)),
			'user'      => $user,
			'userName'  => (string)($values['userName'] ?? $user),
			'created'   => $this->moment(value: ($values['created'] ?? null)),
			'title'     => (string)($item['title'] ?? ''),
			'kind'      => (string)($item['kind'] ?? ''),
			'routeName' => (string)($item['routeName'] ?? ''),
			'recordId'  => $this->uuidOf(item: $item),
		];
	}//end entry()

	/**
	 * What an audit-trail row changed, as the section shows it.
	 *
	 * A create row names every field the new object was stored with, which is
	 * not a change of anything: My work showed "id, title, source, value, ..."
	 * under every new item. A create row shows no field line; the time and the
	 * user say enough (board PqMyWork draws one short line per change).
	 *
	 * @param string $action  The row's action (create, update, ...).
	 * @param mixed  $changed The row's `changed` map.
	 *
	 * @return string The field names, or '' for a create row or a row that names none.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function changesOf(string $action, mixed $changed): string {
		if ($action === 'create') {
			return '';
		}

		return $this->changedFields(changed: $changed);
	}//end changesOf()

	/**
	 * The fields an audit-trail row names as changed, as one line ("status, priority").
	 *
	 * Keys starting with `@` or `_` are bookkeeping, not fields the user set.
	 * An entry whose old and new value are the same changed nothing: an update
	 * row can carry every field of the schema (a ticket closed through the API
	 * listed some 70 fields, null to null, beside `status`), and My work showed
	 * all of them.
	 *
	 * @param mixed $changed The row's `changed` map.
	 *
	 * @return string The field names, or '' when it names none.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function changedFields(mixed $changed): string {
		if (is_array($changed) === false) {
			return '';
		}

		$fields = [];
		foreach ($changed as $field => $change) {
			$field = (string) $field;
			if ($field === '' || in_array($field[0], ['@', '_'], true) === true) {
				continue;
			}

			if ($this->isUnchanged(change: $change) === true) {
				continue;
			}

			$fields[] = $field;
		}

		return implode(', ', $fields);
	}//end changedFields()

	/**
	 * Whether one entry of a `changed` map names a value that stayed the same.
	 *
	 * Only an entry with both `old` and `new` can say so; any other shape
	 * (only `new`, a scalar) counts as a change, as before.
	 *
	 * @param mixed $change The entry: `{ old, new }` or anything else.
	 *
	 * @return bool True when old and new are the same value.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function isUnchanged(mixed $change): bool {
		if (is_array($change) === false
			|| array_key_exists('old', $change) === false
			|| array_key_exists('new', $change) === false
		) {
			return false;
		}

		return $change['old'] === $change['new'];
	}//end isUnchanged()

	/**
	 * A moment as a Unix timestamp; 0 when it cannot be read.
	 *
	 * @param string $moment The moment.
	 *
	 * @return int The timestamp.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function timestamp(string $moment): int {
		$time = strtotime($moment);
		if ($time === false) {
			return 0;
		}

		return $time;
	}//end timestamp()

	/**
	 * An audit-trail row as an array.
	 *
	 * @param mixed $row The row: an entity, an array, or anything else.
	 *
	 * @return array<string, mixed> Its values; empty for anything else.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function rowValues(mixed $row): array {
		if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end rowValues()

	/**
	 * A moment as an ISO 8601 string; '' when there is none.
	 *
	 * @param mixed $value A DateTimeInterface or a string.
	 *
	 * @return string The moment.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function moment(mixed $value): string {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end moment()

	/**
	 * The item's object uuid: the record's `id`, else its `@self.id`.
	 *
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return string The uuid, or ''.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function uuidOf(array $item): string {
		$record = $this->recordOf(item: $item);

		return (string)($record['@self']['id'] ?? ($record['id'] ?? ($item['id'] ?? '')));
	}//end uuidOf()

	/**
	 * The item's register and schema from `@self`, so OpenRegister finds it in its own
	 * table instead of across every one; empty when either is unknown.
	 *
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return array<string, string> The register and schema filters.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function tableOf(array $item): array {
		$self = ($this->recordOf(item: $item)['@self'] ?? null);
		if (is_array($self) === false) {
			return [];
		}

		$register = ($self['register'] ?? null);
		$schema = ($self['schema'] ?? null);
		if (is_scalar($register) === false || is_scalar($schema) === false || (string)$register === '' || (string)$schema === '') {
			return [];
		}

		return ['register' => (string)$register, 'schema' => (string)$schema];
	}//end tableOf()

	/**
	 * When the item last changed, as stored in `@self.updated`; '' when unknown.
	 *
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return string The moment.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function updatedOf(array $item): string {
		$record = $this->recordOf(item: $item);

		return $this->moment(value: ($record['@self']['updated'] ?? null));
	}//end updatedOf()

	/**
	 * The object an item carries as stored; empty when it carries none.
	 *
	 * @param array<string, mixed> $item The work item.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
	 */
	private function recordOf(array $item): array {
		$record = ($item['record'] ?? null);
		if (is_array($record) === false) {
			return [];
		}

		return $record;
	}//end recordOf()
}//end class
