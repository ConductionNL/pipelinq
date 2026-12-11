<?php

/**
 * Unit tests for LeadScoreCriteria.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\LeadScore
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LeadScore;

use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The criteria an admin sets: defaults, refusals and the expression.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
final class LeadScoreCriteriaTest extends TestCase {

	/**
	 * The defaults are the board's: six of seven on, 25000 euro, qualified from 60.
	 *
	 * @return void
	 */
	public function testTheDefaultsAreTheBoard(): void {
		$set = (new LeadScoreCriteria())->defaults();

		$this->assertCount(expectedCount: 7, haystack: $set['criteria']);
		$this->assertCount(expectedCount: 6, haystack: array_filter($set['criteria'], fn (array $c): bool => $c['enabled']));
		$this->assertSame(expected: ['id' => 'longDescription', 'enabled' => false, 'points' => 5], actual: $set['criteria'][6]);
		$this->assertSame(expected: 25000, actual: $set['valueThreshold']);
		$this->assertSame(expected: 60, actual: $set['qualifiedFrom']);
	}//end testTheDefaultsAreTheBoard()

	/**
	 * An empty or broken stored value reads as the defaults.
	 *
	 * @param string $stored The stored value.
	 *
	 * @return void
	 */
	#[DataProvider('brokenStoredValues')]
	public function testABrokenStoredValueReadsAsTheDefaults(string $stored): void {
		$this->assertSame(expected: (new LeadScoreCriteria())->defaults(), actual: (new LeadScoreCriteria())->fromStored(stored: $stored));
	}//end testABrokenStoredValueReadsAsTheDefaults()

	/**
	 * Stored values that are not a valid set.
	 *
	 * @return array<string, array{string}>
	 */
	public static function brokenStoredValues(): array {
		return [
			'empty'        => [''],
			'not json'     => ['{'],
			'no criteria'  => ['{"valueThreshold":1,"qualifiedFrom":1}'],
			'too many'     => ['{"criteria":[{"id":"value","enabled":true,"points":101}],"valueThreshold":1,"qualifiedFrom":1}'],
		];
	}//end brokenStoredValues()

	/**
	 * A stored set keeps its values and fills missing criteria from the defaults, in order.
	 *
	 * @return void
	 */
	public function testAStoredSetIsReadInTheBoardsOrder(): void {
		$set = (new LeadScoreCriteria())->fromStored(
			stored: '{"criteria":[{"id":"priority","enabled":false,"points":3},{"id":"value","enabled":true,"points":40}],'
				. '"valueThreshold":1000.5,"qualifiedFrom":50}'
		);

		$this->assertSame(expected: ['id' => 'value', 'enabled' => true, 'points' => 40], actual: $set['criteria'][0]);
		$this->assertSame(expected: ['id' => 'priority', 'enabled' => false, 'points' => 3], actual: $set['criteria'][5]);
		$this->assertSame(expected: 'largeValue', actual: $set['criteria'][1]['id']);
		$this->assertSame(expected: 1000.5, actual: $set['valueThreshold']);
		$this->assertSame(expected: 50, actual: $set['qualifiedFrom']);
	}//end testAStoredSetIsReadInTheBoardsOrder()

	/**
	 * A set that cannot be saved is refused with a reason.
	 *
	 * @param array<string, mixed> $data   The submitted set.
	 * @param string               $reason The reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusedSets')]
	public function testARefusedSetNamesTheReason(array $data, string $reason): void {
		$this->assertSame(expected: $reason, actual: (new LeadScoreCriteria())->refusal(data: $data));
	}//end testARefusedSetNamesTheReason()

	/**
	 * Sets that cannot be saved.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function refusedSets(): array {
		$ok = ['criteria' => [['id' => 'value', 'enabled' => true, 'points' => 10]], 'valueThreshold' => 25000, 'qualifiedFrom' => 60];
		return [
			'not a list'      => [['criteria' => 'x'] + $ok, 'The criteria are not a list.'],
			'unknown id'      => [
				['criteria' => [['id' => 'contact', 'enabled' => true, 'points' => 10]]] + $ok,
				'A criterion is not one of the known criteria.',
			],
			'not a switch'    => [['criteria' => [['id' => 'value', 'enabled' => 'yes', 'points' => 10]]] + $ok, 'A criterion is neither on nor off.'],
			'fraction'        => [['criteria' => [['id' => 'value', 'enabled' => true, 'points' => 1.5]]] + $ok, 'Points are a whole number from 0 to 100.'],
			'negative'        => [['criteria' => [['id' => 'value', 'enabled' => true, 'points' => -1]]] + $ok, 'Points are a whole number from 0 to 100.'],
			'over 100 total'  => [
				[
					'criteria' => [
						['id' => 'value', 'enabled' => true, 'points' => 60],
						['id' => 'client', 'enabled' => true, 'points' => 41],
					],
				] + $ok,
				'The criteria that are on add more than 100 points together.',
			],
			'threshold text'  => [['valueThreshold' => '25000'] + $ok, 'The value threshold is an amount of 0 or more.'],
			'threshold below' => [['valueThreshold' => -1] + $ok, 'The value threshold is an amount of 0 or more.'],
			'qualified over'  => [['qualifiedFrom' => 101] + $ok, 'Qualified from is a whole number from 0 to 100.'],
		];
	}//end refusedSets()

	/**
	 * Points of criteria that are off do not count toward the 100.
	 *
	 * @return void
	 */
	public function testPointsOfCriteriaThatAreOffDoNotCount(): void {
		$data = [
			'criteria'       => [
				['id' => 'value', 'enabled' => true, 'points' => 100],
				['id' => 'client', 'enabled' => false, 'points' => 100],
				['id' => 'largeValue', 'enabled' => false, 'points' => 20],
				['id' => 'source', 'enabled' => false, 'points' => 15],
				['id' => 'closeDateSoon', 'enabled' => false, 'points' => 10],
				['id' => 'priority', 'enabled' => false, 'points' => 10],
			],
			'valueThreshold' => 0,
			'qualifiedFrom'  => 0,
		];

		$this->assertNull(actual: (new LeadScoreCriteria())->refusal(data: $data));
	}//end testPointsOfCriteriaThatAreOffDoNotCount()

	/**
	 * A criterion left out keeps its default and counts toward the 100, so a set
	 * that would be stored over 100 is refused (it used to be saved, and read back
	 * as the defaults).
	 *
	 * @return void
	 */
	public function testCriteriaLeftOutCountWithTheirDefaults(): void {
		$criteria = new LeadScoreCriteria();
		$data = [
			'criteria'       => [
				['id' => 'value', 'enabled' => true, 'points' => 30],
				['id' => 'longDescription', 'enabled' => true, 'points' => 5],
			],
			'valueThreshold' => 12345,
			'qualifiedFrom'  => 40,
		];

		$this->assertSame(
			expected: 'The criteria that are on add more than 100 points together.',
			actual: $criteria->refusal(data: $data)
		);

		$data['criteria'][0]['points'] = 5;
		$this->assertNull(actual: $criteria->refusal(data: $data));
		$stored = (string) json_encode(value: $criteria->normalise(data: $data));
		$this->assertSame(expected: 12345, actual: $criteria->fromStored(stored: $stored)['valueThreshold']);
	}//end testCriteriaLeftOutCountWithTheirDefaults()

	/**
	 * The default expression sums one `if` per criterion that is on, with the threshold.
	 *
	 * @return void
	 */
	public function testTheDefaultExpression(): void {
		$expression = (new LeadScoreCriteria())->expression(set: (new LeadScoreCriteria())->defaults());

		$this->assertCount(expectedCount: 6, haystack: $expression['+']);
		$this->assertSame(
			expected: ['if' => [['gt' => [['prop' => 'value'], 25000]], 20, 0]],
			actual: $expression['+'][1]
		);
		$soon = ['dateDiff' => ['from' => 'now', 'to' => ['prop' => 'expectedCloseDate'], 'unit' => 'days']];
		$this->assertSame(
			expected: ['if' => [['and' => [['gte' => [$soon, 0]], ['lte' => [$soon, 30]]]], 10, 0]],
			actual: $expression['+'][4]
		);
		$this->assertFalse(condition: (new LeadScoreCriteria())->needsLength(set: (new LeadScoreCriteria())->defaults()));
	}//end testTheDefaultExpression()

	/**
	 * The description criterion counts characters with `length`; with none on, the score is 0.
	 *
	 * @return void
	 */
	public function testTheDescriptionCriterionAndAnEmptySet(): void {
		$set = (new LeadScoreCriteria())->defaults();
		foreach ($set['criteria'] as $i => $criterion) {
			$set['criteria'][$i]['enabled'] = ($criterion['id'] === 'longDescription');
		}

		$this->assertSame(
			expected: ['+' => [['if' => [['gt' => [['length' => [['prop' => 'description']]], 100]], 5, 0]]]],
			actual: (new LeadScoreCriteria())->expression(set: $set)
		);
		$this->assertTrue(condition: (new LeadScoreCriteria())->needsLength(set: $set));

		$set['criteria'][6]['enabled'] = false;
		$this->assertSame(expected: ['+' => [0, 0]], actual: (new LeadScoreCriteria())->expression(set: $set));
	}//end testTheDescriptionCriterionAndAnEmptySet()

	/**
	 * The shipped register fragment carries the default expression.
	 *
	 * @return void
	 */
	public function testTheShippedFragmentCarriesTheDefaults(): void {
		$files = glob(__DIR__ . '/../../../../lib/Settings/register.d/*lead-score-criteria.json');
		$this->assertCount(expectedCount: 1, haystack: $files);
		$fragment = json_decode((string) file_get_contents($files[0]), true);
		$calculation = $fragment['components']['schemas']['lead']['configuration']['x-openregister-calculations']['qualificationScore'];

		$this->assertSame(
			expected: json_encode((new LeadScoreCriteria())->expression(set: (new LeadScoreCriteria())->defaults())),
			actual: json_encode($calculation['expression'])
		);
		$this->assertTrue(condition: $calculation['materialise']);
	}//end testTheShippedFragmentCarriesTheDefaults()
}//end class
