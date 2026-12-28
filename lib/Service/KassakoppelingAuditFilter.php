<?php

/**
 * The list filters of the kassakoppeling audit trail.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Which audit entries one list request keeps: register, operator, action and
 * date window, then verification, export state and search. Used only by
 * KassakoppelingAuditService::listEntries().
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */
final class KassakoppelingAuditFilter {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $filters The whitelisted list filters.
	 */
	public function __construct(
		private readonly array $filters,
	) {
	}//end __construct()

	/**
	 * The entries the filters keep, in their original order.
	 *
	 * @param array<int, array<string, mixed>> $entries The candidate entries.
	 *
	 * @return array<int, array<string, mixed>> The kept entries.
	 *
	 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
	 */
	public function keep(array $entries): array {
		return array_values(
			array_filter(
				$this->applyFilters(entries: $entries, filters: $this->filters),
				fn (array $entry): bool => $this->matchesState(entry: $entry, filters: $this->filters)
			)
		);
	}//end keep()

	/**
	 * Apply the whitelisted filter keys to an in-memory entry list.
	 *
	 * @param array<int, array<string, mixed>> $entries The candidate entries.
	 * @param array<string, mixed> $filters The whitelisted filters.
	 *
	 * @return array<int, array<string, mixed>> The filtered entries.
	 */
	private function applyFilters(array $entries, array $filters): array {
		$criteria = [];
		foreach (['registerNumber', 'operatorId', 'action', 'from', 'to'] as $key) {
			$criteria[$key] = (string)($filters[$key] ?? '');
		}

		$kept = [];
		foreach ($entries as $entry) {
			if ($this->matchesFilters(entry: $entry, criteria: $criteria) === true) {
				$kept[] = $entry;
			}
		}

		return $kept;
	}//end applyFilters()

	/**
	 * Whether an entry passes the register, operator, action and date filters.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param array<string, string> $criteria The filter values ('' = no filter).
	 *
	 * @return bool
	 */
	private function matchesFilters(array $entry, array $criteria): bool {
		return $this->matchesExact(entry: $entry, criteria: $criteria, key: 'registerNumber') === true
			&& $this->matchesOperator(entry: $entry, operator: $criteria['operatorId']) === true
			&& $this->matchesExact(entry: $entry, criteria: $criteria, key: 'action') === true
			&& $this->matchesWindow(timestamp: (string)($entry['timestamp'] ?? ''), criteria: $criteria) === true;
	}//end matchesFilters()

	/**
	 * Whether an entry's field equals the filter value (or the filter is empty).
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param array<string, string> $criteria The filter values.
	 * @param string $key The field and filter key.
	 *
	 * @return bool
	 */
	private function matchesExact(array $entry, array $criteria, string $key): bool {
		return $criteria[$key] === '' || (string)($entry[$key] ?? '') === $criteria[$key];
	}//end matchesExact()

	/**
	 * Whether an entry's operator holds the operator filter (or the filter is empty).
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string $operator The operator filter.
	 *
	 * @return bool
	 */
	private function matchesOperator(array $entry, string $operator): bool {
		return $operator === '' || stripos((string)($entry['operatorId'] ?? ''), $operator) !== false;
	}//end matchesOperator()

	/**
	 * Whether a timestamp lies within the from/to filters (an empty timestamp always does).
	 *
	 * @param string $timestamp The entry timestamp.
	 * @param array<string, string> $criteria The filter values.
	 *
	 * @return bool
	 */
	private function matchesWindow(string $timestamp, array $criteria): bool {
		if ($timestamp === '') {
			return true;
		}

		if ($criteria['from'] !== '' && strcmp($timestamp, $criteria['from']) < 0) {
			return false;
		}

		return $this->beforeEnd(timestamp: $timestamp, to: $criteria['to']);
	}//end matchesWindow()

	/**
	 * Whether a timestamp is at or before the end of the window; a date-only end covers its whole day.
	 *
	 * @param string $timestamp The entry timestamp.
	 * @param string $to The end filter ('' = none), a date or a full timestamp.
	 *
	 * @return bool
	 */
	private function beforeEnd(string $timestamp, string $to): bool {
		if ($to === '') {
			return true;
		}

		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
			return strcmp(substr($timestamp, 0, 10), $to) <= 0;
		}

		return strcmp($timestamp, $to) <= 0;
	}//end beforeEnd()

	/**
	 * Whether an entry matches the verification, export and search filters.
	 *
	 * @param array<string, mixed> $entry   The entry.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return bool True when the entry is kept.
	 */
	private function matchesState(array $entry, array $filters): bool {
		$verified = (string)($filters['verified'] ?? '');
		if ($verified !== '' && $verified !== $entry['verification']) {
			return false;
		}

		$exported = (string)($filters['exported'] ?? '');
		if ($exported !== '' && $exported !== self::exportedFlag(entry: $entry)) {
			return false;
		}

		return $this->matchesSearch(entry: $entry, search: (string)($filters['search'] ?? ''));
	}//end matchesState()

	/**
	 * Whether an audit entry was exported, as the filter's `true` or `false`.
	 *
	 * @param array<string, mixed> $entry The audit entry.
	 *
	 * @return string `true` when it has an export moment, `false` otherwise.
	 */
	private static function exportedFlag(array $entry): string {
		if (($entry['exportedAt'] ?? null) !== null && $entry['exportedAt'] !== '') {
			return 'true';
		}

		return 'false';
	}//end exportedFlag()

	/**
	 * Whether an entry's register, operator or transaction holds the search.
	 *
	 * @param array<string, mixed> $entry  The entry.
	 * @param string               $search The search, empty for every entry.
	 *
	 * @return bool True when the entry is kept.
	 */
	private function matchesSearch(array $entry, string $search): bool {
		if ($search === '') {
			return true;
		}

		foreach (['registerNumber', 'operatorId', 'transactionUuid'] as $field) {
			if (stripos((string)($entry[$field] ?? ''), $search) !== false) {
				return true;
			}
		}

		return false;
	}//end matchesSearch()
}//end class
