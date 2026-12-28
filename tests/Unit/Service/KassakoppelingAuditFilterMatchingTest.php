<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\KassakoppelingAuditFilter;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the filters of the cash register audit log.
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */
class KassakoppelingAuditFilterMatchingTest extends TestCase {

	/**
	 * The audit entries the tests filter.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entries(): array {
		return [
			[
				'id' => 'e1', 'registerNumber' => 'K-01', 'operatorId' => 'Anna.Bakker', 'action' => 'sale',
				'timestamp' => '2026-12-01T09:00:00Z', 'verification' => 'verified', 'exportedAt' => '2026-12-02', 'transactionUuid' => 'tx-aaa',
			],
			[
				'id' => 'e2', 'registerNumber' => 'K-02', 'operatorId' => 'piet', 'action' => 'refund',
				'timestamp' => '2026-12-05T12:00:00Z', 'verification' => 'failed', 'exportedAt' => null, 'transactionUuid' => 'tx-bbb',
			],
			[
				'id' => 'e3', 'registerNumber' => 'K-01', 'operatorId' => 'anna.bakker', 'action' => 'refund',
				'timestamp' => '', 'verification' => 'verified', 'exportedAt' => '', 'transactionUuid' => 'tx-ccc',
			],
		];
	}//end entries()

	/**
	 * The ids of the entries a filter keeps.
	 *
	 * @param array<string, string> $filters The filters.
	 *
	 * @return array<int, string>
	 */
	private function kept(array $filters): array {
		return array_column((new KassakoppelingAuditFilter(filters: $filters))->keep(entries: $this->entries()), 'id');
	}//end kept()

	/**
	 * Without filters every entry is kept, in order and reindexed.
	 *
	 * @return void
	 */
	public function testNoFiltersKeepEveryEntry(): void {
		$this->assertSame(expected: ['e1', 'e2', 'e3'], actual: $this->kept(filters: []));
	}//end testNoFiltersKeepEveryEntry()

	/**
	 * Register number and action match exactly; the operator matches a part, case-insensitively.
	 *
	 * @return void
	 */
	public function testRegisterAndActionMatchExactlyAndTheOperatorInPart(): void {
		$this->assertSame(expected: ['e1', 'e3'], actual: $this->kept(filters: ['registerNumber' => 'K-01']));
		$this->assertSame(expected: [], actual: $this->kept(filters: ['registerNumber' => 'K-0']));
		$this->assertSame(expected: ['e2', 'e3'], actual: $this->kept(filters: ['action' => 'refund']));
		$this->assertSame(expected: ['e1', 'e3'], actual: $this->kept(filters: ['operatorId' => 'ANNA']));
		$this->assertSame(expected: ['e3'], actual: $this->kept(filters: ['registerNumber' => 'K-01', 'action' => 'refund']));
	}//end testRegisterAndActionMatchExactlyAndTheOperatorInPart()

	/**
	 * The window keeps entries from `from` up to and including `to`; an entry without a time is never dropped by it.
	 *
	 * @return void
	 */
	public function testTheWindowIsInclusiveAndKeepsEntriesWithoutATime(): void {
		$this->assertSame(expected: ['e2', 'e3'], actual: $this->kept(filters: ['from' => '2026-12-02']));
		$this->assertSame(expected: ['e1', 'e3'], actual: $this->kept(filters: ['to' => '2026-12-01T09:00:00Z']));
		$this->assertSame(expected: ['e3'], actual: $this->kept(filters: ['from' => '2026-12-02', 'to' => '2026-12-03']));
	}//end testTheWindowIsInclusiveAndKeepsEntriesWithoutATime()

	/**
	 * Verification matches its state; exported means an export time that is set and not empty.
	 *
	 * @return void
	 */
	public function testVerificationAndExportState(): void {
		$this->assertSame(expected: ['e2'], actual: $this->kept(filters: ['verified' => 'failed']));
		$this->assertSame(expected: ['e1'], actual: $this->kept(filters: ['exported' => 'true']));
		$this->assertSame(expected: ['e2', 'e3'], actual: $this->kept(filters: ['exported' => 'false']));
	}//end testVerificationAndExportState()

	/**
	 * The search looks in the register number, the operator and the transaction, case-insensitively.
	 *
	 * @return void
	 */
	public function testTheSearchLooksInRegisterOperatorAndTransaction(): void {
		$this->assertSame(expected: ['e2'], actual: $this->kept(filters: ['search' => 'K-02']));
		$this->assertSame(expected: ['e2'], actual: $this->kept(filters: ['search' => 'PIET']));
		$this->assertSame(expected: ['e3'], actual: $this->kept(filters: ['search' => 'tx-ccc']));
		$this->assertSame(expected: [], actual: $this->kept(filters: ['search' => 'sale']));
	}//end testTheSearchLooksInRegisterOperatorAndTransaction()
}//end class
