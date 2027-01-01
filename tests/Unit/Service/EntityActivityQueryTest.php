<?php

/**
 * The register, entity and schema scope of one activity feed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-14-entity-notes/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\EntityActivityQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the feed query keeps and how it scopes a source's filters.
 */
#[CoversClass(\OCA\Pipelinq\Service\EntityActivityQuery::class)]
class EntityActivityQueryTest extends TestCase {

	/**
	 * The query keeps the register, entity type and entity id it was made for.
	 *
	 * @return void
	 */
	public function testTheQueryKeepsWhatItWasMadeFor(): void {
		$query = new EntityActivityQuery(registerId: '7', entityType: 'client', entityId: 'c-1');

		$this->assertSame(expected: '7', actual: $query->registerId);
		$this->assertSame(expected: 'client', actual: $query->entityType);
		$this->assertSame(expected: 'c-1', actual: $query->entityId);
	}//end testTheQueryKeepsWhatItWasMadeFor()

	/**
	 * The scoped filters name the register and the schema first, then the source's own.
	 *
	 * @return void
	 */
	public function testTheScopedFiltersNameRegisterAndSchemaFirst(): void {
		$query = new EntityActivityQuery(registerId: '7', entityType: 'client', entityId: 'c-1');

		$filters = $query->schemaFilters(schemaId: '12', filters: ['clientRef' => 'c-1', 'status' => 'open']);

		$this->assertSame(
			expected: ['register' => '7', 'schema' => '12', 'clientRef' => 'c-1', 'status' => 'open'],
			actual: $filters
		);
		$this->assertSame(expected: ['register', 'schema', 'clientRef', 'status'], actual: array_keys($filters));
	}//end testTheScopedFiltersNameRegisterAndSchemaFirst()

	/**
	 * A source without filters of its own gets just the register and the schema.
	 *
	 * @return void
	 */
	public function testASourceWithoutFiltersGetsOnlyTheScope(): void {
		$query = new EntityActivityQuery(registerId: '7', entityType: 'lead', entityId: 'l-9');

		$this->assertSame(
			expected: ['register' => '7', 'schema' => '30'],
			actual: $query->schemaFilters(schemaId: '30', filters: [])
		);
	}//end testASourceWithoutFiltersGetsOnlyTheScope()
}//end class
