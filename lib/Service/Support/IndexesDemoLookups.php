<?php

/**
 * Pipelinq demo seed lookup index.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Service\Demo\DemoSeedTarget;

/**
 * Indexes the already-seeded objects by their lookup field, so a re-run finds them.
 * The host class provides `toArray()`.
 *
 * @spec exclude shared plumbing of the service that uses it, no spec surface of its own.
 */
trait IndexesDemoLookups {

	/**
	 * Scan a schema once and index it by exact lookup-field value.
	 *
	 * Deliberately scans and matches in PHP instead of pushing an equality
	 * filter down: magic-table filterability is schema-dependent (e.g.
	 * lead.title equality filters silently match nothing on a live install),
	 * and a false negative here would break idempotency. For the same reason
	 * the `ticketType` narrowing is applied in PHP over the scanned rows.
	 *
	 * @param DemoSeedTarget $target The store, register, schema and ticket subtype (null for own-schema sections).
	 * @param string $lookupField Field used as the stable demo identifier.
	 *
	 * @return array{index: array<string, array<int, string>>, rows: array<string, array<string, mixed>>}
	 *         Map of lookup value => uuids, and the scanned rows by uuid.
	 */
	private function buildLookupIndex(DemoSeedTarget $target, string $lookupField): array {
		$lookup = ['field' => $lookupField, 'ticketType' => $target->ticketType];
		$index = [];
		$rows = [];
		foreach ($this->scannedRows(target: $target) as $row) {
			$entry = $this->lookupEntry(row: $row, lookup: $lookup);
			if ($entry !== null) {
				$index[$entry['value']][] = $entry['uuid'];
				$rows[$entry['uuid']] = $entry['data'];
			}
		}

		return ['index' => $index, 'rows' => $rows];
	}//end buildLookupIndex()

	/**
	 * Every row of the target's schema, or none when the store does not answer with a list.
	 *
	 * @param DemoSeedTarget $target The store, register and schema to scan.
	 *
	 * @return array<int|string, mixed> The scanned rows.
	 */
	private function scannedRows(DemoSeedTarget $target): array {
		$existing = $target->objectService->findAll(
			[
				'filters' => [
					'register' => $target->registerId,
					'schema' => $target->schemaId,
				],
				'limit' => 2000,
			]
		);

		if (is_array($existing) === false) {
			return [];
		}

		return $existing;
	}//end scannedRows()

	/**
	 * The lookup value, uuid and data of one scanned row, or null when the row
	 * is unreadable, of another ticket subtype, or lacks a value or a uuid.
	 *
	 * @param mixed $row The scanned row.
	 * @param array{field: string, ticketType: string|null} $lookup The lookup field and the ticket subtype.
	 *
	 * @return array{value: string, uuid: string, data: array<string, mixed>}|null
	 */
	private function lookupEntry(mixed $row, array $lookup): ?array {
		$data = $this->toArray(row: $row);
		if ($data === null) {
			return null;
		}

		if ($this->isOtherTicketType(data: $data, lookup: $lookup) === true) {
			return null;
		}

		[$value, $uuid] = $this->valueAndUuid(data: $data, field: $lookup['field']);
		if ($value === '' || $uuid === '') {
			return null;
		}

		return ['value' => $value, 'uuid' => $uuid, 'data' => $data];
	}//end lookupEntry()

	/**
	 * Whether the lookup is limited to one ticket type and the row has another.
	 *
	 * @param array<string, mixed> $data   The row.
	 * @param array<string, mixed> $lookup The lookup definition.
	 *
	 * @return bool True when the row is of another ticket type.
	 */
	private function isOtherTicketType(array $data, array $lookup): bool {
		return $lookup['ticketType'] !== null && ($data['ticketType'] ?? null) !== $lookup['ticketType'];
	}//end isOtherTicketType()

	/**
	 * The looked-up field's value and the row's uuid.
	 *
	 * @param array<string, mixed> $data  The row.
	 * @param string               $field The field to look up.
	 *
	 * @return array{0: string, 1: string} The value and the uuid, '' for one the row lacks.
	 */
	private function valueAndUuid(array $data, string $field): array {
		return [
			(string)($data[$field] ?? ''),
			(string)($data['id'] ?? ($data['uuid'] ?? '')),
		];
	}//end valueAndUuid()
}//end trait
