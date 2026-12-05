<?php

/**
 * Pipelinq ExportSchemaFields.
 *
 * Which exported columns have left their source schema. An object keeps a
 * value for a field after the field is removed from its schema, so an export
 * that only looks at the rows goes on exporting the old value and never sees
 * the removal. This compares the rows with the schema's current properties:
 * a column the schema no longer has is exported empty and left out of the
 * run's column definitions, so the snapshot comparison records it as removed.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The columns of an extract that are no longer fields of its schema.
 *
 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
 */
class ExportSchemaFields {

	/**
	 * OpenRegister's schema mapper, resolved by name at run time.
	 *
	 * @var string
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Columns every extract carries that are not schema fields.
	 *
	 * @var array<int, string>
	 */
	private const META_COLUMNS = ['id'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's schema mapper.
	 */
	public function __construct(
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The field names a schema has now, or null when the schema cannot be read.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return array<int, string>|null The names.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function fieldsOf(string $schemaId): ?array {
		try {
			$schema = $this->container->get(self::SCHEMA_MAPPER)->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}

		if (is_object($schema) === false || method_exists($schema, 'getProperties') === false) {
			return null;
		}

		$properties = $schema->getProperties();
		if (is_array($properties) === false || $properties === []) {
			return null;
		}

		return array_map('strval', array_keys($properties));
	}//end fieldsOf()

	/**
	 * The rows with the columns that left the schema emptied, and those columns.
	 *
	 * When the schema cannot be read, the rows come back as they were and no
	 * column is named.
	 *
	 * @param array<int, array<string, mixed>> $rows     The extracted rows.
	 * @param string                           $schemaId The source schema's id.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>} The rows and the columns.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function emptyFieldsThatLeft(array $rows, string $schemaId): array {
		$fields = $this->fieldsOf(schemaId: $schemaId);
		if ($fields === null) {
			return [$rows, []];
		}

		$left = $this->leftSchema(rows: $rows, fields: $fields);
		return [$this->emptied(rows: $rows, left: $left), $left];
	}//end emptyFieldsThatLeft()

	/**
	 * The columns of the rows that are not fields of the schema, meta columns aside.
	 *
	 * @param array<int, array<string, mixed>> $rows   The extracted rows.
	 * @param array<int, string>               $fields The schema's fields.
	 *
	 * @return array<int, string> The columns, in the order they first appear.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function leftSchema(array $rows, array $fields): array {
		$keep = array_flip(array_merge($fields, self::META_COLUMNS));
		$left = [];
		foreach ($rows as $row) {
			foreach (array_keys($row) as $column) {
				$column = (string)$column;
				if (isset($keep[$column]) === true || $this->isMeta(column: $column) === true) {
					continue;
				}

				$left[$column] = true;
			}
		}

		return array_keys($left);
	}//end leftSchema()

	/**
	 * The rows with those columns emptied: the column stays, its value goes.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param array<int, string>               $left The columns that left the schema.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function emptied(array $rows, array $left): array {
		foreach ($rows as $index => $row) {
			foreach ($left as $column) {
				if (array_key_exists($column, $row) === true) {
					$rows[$index][$column] = null;
				}
			}
		}

		return $rows;
	}//end emptied()

	/**
	 * Whether a column is metadata: `@self` and the like, or a marker such as `_deleted`.
	 *
	 * @param string $column The column.
	 *
	 * @return bool
	 */
	private function isMeta(string $column): bool {
		return str_starts_with($column, '@') === true || str_starts_with($column, '_') === true;
	}//end isMeta()
}//end class
