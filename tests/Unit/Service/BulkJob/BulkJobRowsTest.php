<?php

/**
 * Unit tests for BulkJobRows.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BulkJob;

use DateTimeImmutable;
use OCA\Pipelinq\Service\BulkJob\BulkJobRows;
use OCA\Pipelinq\Service\BulkJob\BulkScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */
#[CoversClass(BulkJobRows::class)]
#[UsesClass(BulkScope::class)]
class BulkJobRowsTest extends TestCase {
	private function job(array $extra = []): array {
		return array_merge(
			[
				'id'            => 1,
				'registerId'    => 3,
				'schemaId'      => 11,
				'state'         => 'completed',
				'created'       => '2026-11-13T09:00:00+00:00',
				'parameters'    => ['properties' => ['industry' => 'Energy', 'city' => 'Ede']],
				'total'         => 3,
				'counts'        => ['applied' => 2],
				'reversible'    => true,
				'reversibleUntil' => '2026-11-20T09:00:00+00:00',
				'reversesJobId' => null,
				'reversedByJobId' => null,
			],
			$extra
		);
	}

	private function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-11-14T10:00:00Z');
	}

	public function testKeepsClientAndContactJobsNewestFirstWithoutReversals(): void {
		$jobs = [
			$this->job(['id' => 1, 'created' => '2026-11-10T09:00:00+00:00']),
			$this->job(['id' => 2, 'schemaId' => 12, 'created' => '2026-11-12T09:00:00+00:00']),
			$this->job(['id' => 3, 'schemaId' => 99]),
			$this->job(['id' => 4, 'registerId' => 8]),
			$this->job(['id' => 5, 'reversesJobId' => 1]),
		];

		$rows = (new BulkJobRows())->rows($jobs, new BulkScope('3', ['11', '12', ''], $this->now()));

		$this->assertSame([2, 1], array_column($rows, 'id'));
	}

	public function testRowShowsFieldsAppliedCountAndUndo(): void {
		$rows = (new BulkJobRows())->rows([$this->job()], new BulkScope('3', ['11'], $this->now()));

		$this->assertSame('industry, city', $rows[0]['fields']);
		$this->assertSame(2, $rows[0]['records']);
		$this->assertTrue($rows[0]['canUndo']);
		$this->assertFalse($rows[0]['undone']);
	}

	public function testCountFallsBackToTotalBeforeTheJobCompletes(): void {
		$rows = (new BulkJobRows())->rows([$this->job(['state' => 'running'])], new BulkScope('3', ['11'], $this->now()));

		$this->assertSame(3, $rows[0]['records']);
		$this->assertFalse($rows[0]['canUndo']);
	}

	public function testNoUndoPastTheWindowButTheDateStaysVisible(): void {
		$rows = (new BulkJobRows())->rows([$this->job(['reversibleUntil' => '2026-11-14T09:00:00+00:00'])], new BulkScope('3', ['11'], $this->now()));

		$this->assertFalse($rows[0]['canUndo']);
		$this->assertSame('2026-11-14T09:00:00+00:00', $rows[0]['until']);
	}

	public function testNoUndoOnceReversedOrWhenNotReversible(): void {
		$rows = (new BulkJobRows())->rows(
			[
				$this->job(['id' => 1, 'reversedByJobId' => 9]),
				$this->job(['id' => 2, 'reversible' => false, 'created' => '2026-11-12T09:00:00+00:00']),
			],
			new BulkScope('3', ['11'], $this->now())
		);

		$this->assertTrue($rows[0]['undone']);
		$this->assertSame('undone', $rows[0]['state']);
		$this->assertFalse($rows[0]['canUndo']);
		$this->assertFalse($rows[1]['canUndo']);
	}
}
