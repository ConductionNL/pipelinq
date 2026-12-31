<?php

/**
 * Pipelinq marketing: the `_where` that narrows a segment's rows.
 *
 * Compiles a segment's rules into the `_where` OpenRegister answers, so a
 * segment reads only the rows that can match instead of every row of the
 * schema. Only the schema's own stored columns are sent; a derived signal is
 * never a stored column. When OpenRegister cannot answer a narrowed read,
 * there is no `_where` and every row is read.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * The `_where` that narrows the rows a segment reads.
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */
class SegmentNarrowing {

	/**
	 * Constructor.
	 *
	 * @param SegmentSignalService          $signals         The derived fields, which are never stored columns.
	 * @param ListQueryWhereCapability|null $whereCapability Whether OpenRegister takes `_where`; without it every row is loaded.
	 * @param SegmentQueryCompiler          $compiler        Compiles the rules into the `_where`.
	 * @param SegmentRuleValidator          $validator       Reads a schema property's type.
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function __construct(
		private readonly SegmentSignalService $signals,
		private readonly ?ListQueryWhereCapability $whereCapability=null,
		private readonly SegmentQueryCompiler $compiler=new SegmentQueryCompiler(),
		private readonly SegmentRuleValidator $validator=new SegmentRuleValidator(),
	) {
	}//end __construct()

	/**
	 * The `_where` that narrows the rows read for these rules, or null to read every row.
	 *
	 * @param array<string, mixed>|null $rules      The rules.
	 * @param array<mixed>|null         $properties The schema's properties, by name.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function where(?array $rules, ?array $properties): ?array {
		if ($rules === null || $this->available() === false) {
			return null;
		}

		return $this->compiler->where(rules: $rules, types: $this->storedColumnTypes(properties: ($properties ?? [])));
	}//end where()

	/**
	 * Whether OpenRegister can answer a narrowed read.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function available(): bool {
		return $this->whereCapability !== null && $this->whereCapability->isAvailable() === true;
	}//end available()

	/**
	 * The stored string, integer and number columns by name; derived signals are left out.
	 *
	 * @param array<mixed> $properties The schema's properties, by name.
	 *
	 * @return array<string, mixed>
	 */
	private function storedColumnTypes(array $properties): array {
		$types = [];
		foreach ($properties as $name => $property) {
			if (is_string($name) === true && $this->signals->isSignalField(field: $name) === false) {
				$types[$name] = $this->validator->propertyType(property: $property);
			}
		}

		return $types;
	}//end storedColumnTypes()
}//end class
