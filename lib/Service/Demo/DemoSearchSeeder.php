<?php

/**
 * Pipelinq DemoSearchSeeder.
 *
 * Seeds and removes the demo Search Console rows and keyword targets, for
 * DemoSeedService.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Demo;

use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;
use OCA\Pipelinq\Service\Search\KeywordTargetService;
use OCA\Pipelinq\Service\SearchConsole\SearchQueryDailyStore;

/**
 * Demo Search Console data, written the way an import writes it.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */
class DemoSearchSeeder {
	/**
	 * Constructor.
	 *
	 * @param ConfiguredListObjectStoreInterface $store Session-free object access.
	 * @param DemoSeedValues $values Placeholder resolution.
	 */
	public function __construct(
		private readonly ConfiguredListObjectStoreInterface $store,
		private readonly DemoSeedValues $values,
	) {
	}//end __construct()

	/**
	 * Seed the demo Search Console rows and keyword targets.
	 *
	 * The rows stand in for an import, so they are written as the import
	 * writes them (property, date, query, page, clicks, impressions, ctr,
	 * position), with the click rate derived here so it can never disagree
	 * with the counts. Query text has to read as real search, so the rows
	 * carry the demo property and source as their marker instead of a prefix,
	 * and are seeded as one set: when any demo row exists, none is written.
	 *
	 * @param array<string, mixed> $search The seed file's `search` section.
	 *
	 * @return array{rows: int, targets: int, skipped: int} Counts.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	public function seed(array $search): array {
		$marker = ['property' => (string) ($search['property'] ?? ''), 'source' => (string) ($search['source'] ?? '')];
		if ($marker['property'] === '' || $marker['source'] === '') {
			return ['rows' => 0, 'targets' => 0, 'skipped' => 0];
		}

		return $this->seedMarked(search: $search, marker: $marker);
	}//end seed()

	/**
	 * Seed the rows and the targets of one marked demo set.
	 *
	 * @param array<string, mixed> $search The seed file's `search` section.
	 * @param array<string,string> $marker The demo marker (property and source).
	 *
	 * @return array{rows: int, targets: int, skipped: int} Counts.
	 */
	private function seedMarked(array $search, array $marker): array {
		[$rowSchema, $targetSchema] = $this->schemas();
		$now    = gmdate('Y-m-d\TH:i:s\Z');
		$stamp  = ($marker + ['importedAt' => $now, 'schemaSlug' => $rowSchema]);
		$seeded = $this->seedRows(rows: ($search['rows'] ?? []), stamp: $stamp);
		$where  = ['schemaSlug' => $targetSchema, 'property' => $marker['property'], 'createdAt' => $now];
		$target = $this->seedTargets(definitions: ($search['targets'] ?? []), destination: $where);

		return [
			'rows'    => $seeded['rows'],
			'targets' => $target['created'],
			'skipped' => ($seeded['skipped'] + $target['skipped']),
		];
	}//end seedMarked()

	/**
	 * Seed the demo rows unless a demo row already exists.
	 *
	 * @param array<int, mixed>    $rows  The seed rows.
	 * @param array<string,string> $stamp The demo property and source, the import timestamp and the row schema slug.
	 *
	 * @return array{rows: int, skipped: int} Rows written and the skip count.
	 */
	private function seedRows(array $rows, array $stamp): array {
		$schemaSlug = $stamp['schemaSlug'];
		if ($this->demoRows(schemaSlug: $schemaSlug, marker: ['property' => $stamp['property'], 'source' => $stamp['source']]) !== []) {
			return ['rows' => 0, 'skipped' => 1];
		}

		$written = 0;
		foreach ($rows as $row) {
			$payload = $this->rowPayload(row: $row, stamp: $stamp);
			if ($this->store->save(schemaSlug: $schemaSlug, payload: $payload) !== null) {
				$written++;
			}
		}

		return ['rows' => $written, 'skipped' => 0];
	}//end seedRows()

	/**
	 * Remove the demo Search Console rows and keyword targets.
	 *
	 * A row goes only when it carries both the demo property and the demo
	 * source, and a target only when it carries the demo property and a note
	 * with the demo marker, so a real import or a real target is never touched.
	 *
	 * @param array<string, mixed> $search The seed file's `search` section.
	 *
	 * @return array{rows: int, targets: int} Counts.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	public function remove(array $search): array {
		$counts = ['rows' => 0, 'targets' => 0];
		$property = (string)($search['property'] ?? '');
		$source = (string)($search['source'] ?? '');
		if ($property === '' || $source === '') {
			return $counts;
		}

		[$rowSchema, $targetSchema] = $this->schemas();

		$counts['rows'] = $this->removeDemoRows(rowSchema: $rowSchema, marker: ['property' => $property, 'source' => $source]);
		$counts['targets'] = $this->removeDemoTargets(targetSchema: $targetSchema, property: $property);

		return $counts;
	}//end remove()

	/**
	 * Delete the rows that carry both the demo property and the demo source.
	 *
	 * @param string $rowSchema The Search Console row schema.
	 * @param array{property: string, source: string} $marker The demo property and source.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	private function removeDemoRows(string $rowSchema, array $marker): int {
		$removed = 0;
		foreach ($this->demoRows(schemaSlug: $rowSchema, marker: $marker) as $row) {
			if ($this->store->delete(schemaSlug: $rowSchema, id: $this->store->idOf(payload: $row)) === true) {
				$removed++;
			}
		}

		return $removed;
	}//end removeDemoRows()

	/**
	 * Delete the keyword targets on the demo property whose note carries the demo marker.
	 *
	 * @param string $targetSchema The keyword target schema.
	 * @param string $property The demo property.
	 *
	 * @return int The number of targets deleted.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	private function removeDemoTargets(string $targetSchema, string $property): int {
		$removed = 0;
		foreach ($this->store->findAll(schemaSlug: $targetSchema) as $target) {
			if ($this->isDemoTarget(target: $target, property: $property) === false) {
				continue;
			}

			if ($this->store->delete(schemaSlug: $targetSchema, id: $this->store->idOf(payload: $target)) === true) {
				$removed++;
			}
		}

		return $removed;
	}//end removeDemoTargets()

	/**
	 * Whether a keyword target is on the demo property and carries the demo marker.
	 *
	 * @param array<string, mixed> $target The keyword target.
	 * @param string $property The demo property.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	private function isDemoTarget(array $target, string $property): bool {
		return (string)($target['property'] ?? '') === $property
			&& str_starts_with((string)($target['notes'] ?? ''), DemoSeedMarker::PREFIX) === true;
	}//end isDemoTarget()

	/**
	 * One seed row as the import writes it, with its click rate derived.
	 *
	 * @param array<string, mixed> $row The seed-file row.
	 * @param array{property: string, source: string, importedAt: string} $stamp The demo property and source, and when the demo import ran.
	 *
	 * @return array<string, mixed> The row payload.
	 */
	private function rowPayload(array $row, array $stamp): array {
		$row = $this->values->resolvePlaceholders(data: $row);
		$clicks = (int)($row['clicks'] ?? 0);
		$impressions = (int)($row['impressions'] ?? 0);
		$ctr = 0.0;
		if ($impressions > 0) {
			$ctr = round(($clicks / $impressions), 4);
		}

		return [
			'property' => $stamp['property'],
			'date' => (string)($row['date'] ?? ''),
			'query' => (string)($row['query'] ?? ''),
			'page' => (string)($row['page'] ?? ''),
			'clicks' => $clicks,
			'impressions' => $impressions,
			'ctr' => $ctr,
			'position' => (float)($row['position'] ?? 0),
			'source' => $stamp['source'],
			'importedAt' => $stamp['importedAt'],
		];
	}//end rowPayload()

	/**
	 * Seed the demo keyword targets, skipping one whose note already exists.
	 *
	 * @param array<int, array<string, mixed>> $definitions The `search.targets` definitions.
	 * @param array{schemaSlug: string, property: string, createdAt: string} $destination The keyword target schema, the demo
	 *                                                                         property and when the targets are created.
	 *
	 * @return array{created: int, skipped: int} Counts.
	 */
	private function seedTargets(array $definitions, array $destination): array {
		$result = ['created' => 0, 'skipped' => 0];
		$schemaSlug = $destination['schemaSlug'];

		$notes = [];
		foreach ($this->store->findAll(schemaSlug: $schemaSlug) as $target) {
			$notes[(string)($target['notes'] ?? '')] = true;
		}

		foreach ($definitions as $definition) {
			$data = ($definition['data'] ?? []);
			if (isset($notes[(string)($data['notes'] ?? '')]) === true) {
				$result['skipped']++;
				continue;
			}

			$data['property'] = $destination['property'];
			$data['createdAt'] = $destination['createdAt'];
			if ($this->store->save(schemaSlug: $schemaSlug, payload: $data) !== null) {
				$result['created']++;
			}
		}

		return $result;
	}//end seedTargets()

	/**
	 * The Search Console row and keyword target schema slugs, as their services resolve them.
	 *
	 * @return array{0: string, 1: string} The two slugs.
	 */
	private function schemas(): array {
		return [
			$this->store->schemaSlug(SearchQueryDailyStore::SCHEMA . '_schema', SearchQueryDailyStore::SCHEMA),
			$this->store->schemaSlug(KeywordTargetService::SCHEMA_CONFIG_KEY, KeywordTargetService::SCHEMA_SLUG),
		];
	}//end schemas()

	/**
	 * The Search Console rows carrying both the demo property and the demo source.
	 *
	 * Filtered on the server, because a real install can hold far more imported
	 * rows than a whole-schema scan should read; the store re-checks every
	 * filter on the returned rows, so a match is exact either way.
	 *
	 * @param string $schemaSlug The row schema.
	 * @param array{property: string, source: string} $marker The demo property and source.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function demoRows(string $schemaSlug, array $marker): array {
		return $this->store->findAll(schemaSlug: $schemaSlug, filters: $marker);
	}//end demoRows()
}//end class
