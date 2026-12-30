<?php

/**
 * Pipelinq AVG to DSAR satellite indexing.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Repair\DsarMigrationSource;
use OCA\Pipelinq\Repair\DsarSatelliteSchema;

/**
 * Loads each satellite schema's rows and indexes them by the verzoek they belong to.
 * The host class provides `toArray()` and the IAppConfig `$appConfig` property.
 *
 * @spec exclude shared plumbing of the repair step that uses it, no spec surface of its own.
 */
trait IndexesDsarSatellites {

	/**
	 * Load bewijsItem / weigering / redactieActie satellites indexed by verzoekId.
	 *
	 * @param DsarMigrationSource $source Where the satellites are read from.
	 *
	 * @return array<string, array<int|string, mixed>> Indexed satellite store.
	 */
	private function loadSatellites(DsarMigrationSource $source): array {
		return [
			'bewijs' => $this->indexByRequest(source: $source, satellite: new DsarSatelliteSchema(schemaKey: 'bewijsItem_schema', parentField: 'requestId')),
			// A redactieActie hangs off a bewijsItem, NOT off the verzoek: its
			// required parent is `bewijsItemId` and it has no `verzoekId` at all.
			// Indexing it by `verzoekId` matched nothing, so `redactions[]` came
			// out empty for every migrated request — a silent, total loss of the
			// redaction record. Index by the real parent and resolve through the
			// verzoek's bewijsItems (see mapVerzoek).
			'redactie' => $this->indexByRequest(
				source: $source,
				satellite: new DsarSatelliteSchema(schemaKey: 'redactieActie_schema', parentField: 'bewijsItemId')
			),
			'weigering' => $this->indexFirstByRequest(
				source: $source,
				satellite: new DsarSatelliteSchema(schemaKey: 'weigering_schema', parentField: 'requestId')
			),
		];
	}//end loadSatellites()

	/**
	 * Group a satellite schema's objects into lists keyed by their parent verzoekId.
	 *
	 * @param DsarMigrationSource $source    Where the satellite is read from.
	 * @param DsarSatelliteSchema $satellite The satellite schema and its parent field.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The grouped store.
	 */
	private function indexByRequest(DsarMigrationSource $source, DsarSatelliteSchema $satellite): array {
		$index = [];
		foreach ($this->readSchema(source: $source, schemaKey: $satellite->schemaKey) as $row) {
			$data = $this->toArray(row: $row);
			if ($data === null) {
				continue;
			}

			$parent = (string)($data[$satellite->parentField] ?? '');
			if ($parent === '') {
				continue;
			}

			$index[$parent][] = $data;
		}

		return $index;
	}//end indexByRequest()

	/**
	 * Group a satellite schema keeping the first object per parent verzoekId.
	 *
	 * @param DsarMigrationSource $source    Where the satellite is read from.
	 * @param DsarSatelliteSchema $satellite The satellite schema and its parent field.
	 *
	 * @return array<string, array<string, mixed>> The first-per-parent store.
	 */
	private function indexFirstByRequest(DsarMigrationSource $source, DsarSatelliteSchema $satellite): array {
		$index = [];
		foreach ($this->readSchema(source: $source, schemaKey: $satellite->schemaKey) as $row) {
			$data = $this->toArray(row: $row);
			if ($data === null) {
				continue;
			}

			$parent = (string)($data[$satellite->parentField] ?? '');
			if ($parent === '' || isset($index[$parent]) === true) {
				continue;
			}

			$index[$parent] = $data;
		}

		return $index;
	}//end indexFirstByRequest()

	/**
	 * Read a schema's objects by config key, tolerating an absent schema.
	 *
	 * @param DsarMigrationSource $source    Where the schema is read from.
	 * @param string              $schemaKey The schema config key.
	 *
	 * @return array<int, mixed> The rows (empty when the schema is unprovisioned/unreadable).
	 */
	private function readSchema(DsarMigrationSource $source, string $schemaKey): array {
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($schemaId === '') {
			return [];
		}

		return $this->findSchemaRows(source: $source, schemaId: $schemaId);
	}//end readSchema()

	/**
	 * Query one schema's objects; a failed or non-list answer gives none.
	 *
	 * @param DsarMigrationSource $source   Where the schema is read from.
	 * @param string              $schemaId The schema id.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function findSchemaRows(DsarMigrationSource $source, string $schemaId): array {
		try {
			$rows = $source->objectService->findAll(
				['filters' => ['register' => $source->registerId, 'schema' => $schemaId], 'limit' => 10000]
			);
		} catch (\Throwable $e) {
			return [];
		}

		if (is_array($rows) === true) {
			return $rows;
		}

		return [];
	}//end findSchemaRows()
}//end trait
