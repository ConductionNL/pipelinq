<?php

/**
 * What a forecast snapshot export request asks for: complete or not, clamped page, CSV or JSON.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ForecastSnapshotQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The request values of one snapshot export.
 */
#[CoversClass(\OCA\Pipelinq\Service\ForecastSnapshotQuery::class)]
class ForecastSnapshotQueryTest extends TestCase {
	/**
	 * A query over the given values, the rest at their defaults.
	 *
	 * @param array<string, mixed> $values The values that differ from the defaults.
	 *
	 * @return ForecastSnapshotQuery
	 */
	private function query(array $values=[]): ForecastSnapshotQuery {
		$defaults = [
			'periodId' => 'p1',
			'level'    => 'team',
			'ownerId'  => null,
			'format'   => 'json',
			'limit'    => 50,
			'offset'   => 0,
		];

		return new ForecastSnapshotQuery(values: array_merge($defaults, $values));
	}//end query()

	/**
	 * Every read level with a period is complete.
	 *
	 * @param string $level The hierarchy level.
	 *
	 * @return void
	 */
	#[DataProvider('readLevels')]
	public function testAKnownLevelWithAPeriodIsComplete(string $level): void {
		$this->assertTrue(condition: $this->query(values: ['level' => $level])->isComplete());
	}//end testAKnownLevelWithAPeriodIsComplete()

	/**
	 * The levels a snapshot can be read at.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function readLevels(): array {
		return [
			'rep'      => ['rep'],
			'team'     => ['team'],
			'division' => ['division'],
			'company'  => ['company'],
		];
	}//end readLevels()

	/**
	 * An unknown level, or no period, is incomplete.
	 *
	 * @return void
	 */
	public function testAnUnknownLevelOrAMissingPeriodIsIncomplete(): void {
		$this->assertFalse(condition: $this->query(values: ['level' => 'galaxy'])->isComplete());
		$this->assertFalse(condition: $this->query(values: ['level' => ''])->isComplete());
		$this->assertFalse(condition: $this->query(values: ['periodId' => ''])->isComplete());
	}//end testAnUnknownLevelOrAMissingPeriodIsIncomplete()

	/**
	 * The accessors hand back what the request carried.
	 *
	 * @return void
	 */
	public function testTheAccessorsReturnTheRequestValues(): void {
		$query = $this->query(values: ['periodId' => 'fy26-q3', 'level' => 'division', 'ownerId' => 'bob']);

		$this->assertSame(expected: 'fy26-q3', actual: $query->periodId());
		$this->assertSame(expected: 'division', actual: $query->level());
		$this->assertSame(expected: 'bob', actual: $query->ownerId());
		$this->assertNull(actual: $this->query()->ownerId());
	}//end testTheAccessorsReturnTheRequestValues()

	/**
	 * The page size stays between 1 and 200.
	 *
	 * @return void
	 */
	public function testThePageSizeIsClampedToOneThroughTwoHundred(): void {
		$this->assertSame(expected: 50, actual: $this->query(values: ['limit' => 50])->limit());
		$this->assertSame(expected: 200, actual: $this->query(values: ['limit' => 200])->limit());
		$this->assertSame(expected: 200, actual: $this->query(values: ['limit' => 5000])->limit());
		$this->assertSame(expected: 1, actual: $this->query(values: ['limit' => 0])->limit());
		$this->assertSame(expected: 1, actual: $this->query(values: ['limit' => -7])->limit());
	}//end testThePageSizeIsClampedToOneThroughTwoHundred()

	/**
	 * The offset never goes below zero.
	 *
	 * @return void
	 */
	public function testTheOffsetIsNeverNegative(): void {
		$this->assertSame(expected: 0, actual: $this->query(values: ['offset' => -10])->offset());
		$this->assertSame(expected: 0, actual: $this->query(values: ['offset' => 0])->offset());
		$this->assertSame(expected: 120, actual: $this->query(values: ['offset' => 120])->offset());
	}//end testTheOffsetIsNeverNegative()

	/**
	 * CSV is chosen regardless of case; anything else is JSON.
	 *
	 * @return void
	 */
	public function testCsvIsRecognisedInAnyCase(): void {
		$this->assertTrue(condition: $this->query(values: ['format' => 'csv'])->wantsCsv());
		$this->assertTrue(condition: $this->query(values: ['format' => 'CSV'])->wantsCsv());
		$this->assertFalse(condition: $this->query(values: ['format' => 'json'])->wantsCsv());
		$this->assertFalse(condition: $this->query(values: ['format' => 'csvx'])->wantsCsv());
	}//end testCsvIsRecognisedInAnyCase()

	/**
	 * The download name carries the period and the level.
	 *
	 * @return void
	 */
	public function testTheCsvFilenameNamesThePeriodAndLevel(): void {
		$query = $this->query(values: ['periodId' => 'fy26-q3', 'level' => 'company']);

		$this->assertSame(expected: 'forecast-fy26-q3-company.csv', actual: $query->csvFilename());
	}//end testTheCsvFilenameNamesThePeriodAndLevel()
}//end class
