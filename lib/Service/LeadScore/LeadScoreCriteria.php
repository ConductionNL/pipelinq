<?php

/**
 * Pipelinq LeadScoreCriteria.
 *
 * The lead score criteria an admin sets on Algemeen > Leadbeheer >
 * Scorecriteria (board PqAdmin): which criteria count, how many points each
 * adds, the value threshold and the score from which a lead is qualified.
 * Turns them into the JsonLogic expression OpenRegister evaluates on every
 * save of a lead (`x-openregister-calculations.qualificationScore`).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\LeadScore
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

namespace OCA\Pipelinq\Service\LeadScore;

/**
 * Reads, checks and renders the lead score criteria.
 *
 * Stored as one JSON object under the app-config key `lead_score_criteria`:
 * `{criteria: [{id, enabled, points}], valueThreshold, qualifiedFrom}`. An
 * empty or broken stored value reads as the defaults, which are the board's.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
class LeadScoreCriteria {

	/**
	 * App-config key of the criteria.
	 *
	 * @var string
	 */
	public const KEY = 'lead_score_criteria';

	/**
	 * Most points one criterion, and all enabled criteria together, may add:
	 * the score is 0 to 100.
	 *
	 * @var integer
	 */
	public const MAX_SCORE = 100;

	/**
	 * Days ahead a close date may lie to count as soon.
	 *
	 * @var integer
	 */
	public const CLOSE_WITHIN_DAYS = 30;

	/**
	 * Characters a description must exceed to count as written out.
	 *
	 * @var integer
	 */
	public const DESCRIPTION_LONGER_THAN = 100;

	/**
	 * The criteria in the board's order, with the default on/off and points.
	 *
	 * @var array<string, array{enabled: bool, points: int}>
	 */
	public const DEFAULT_CRITERIA = [
		'value'           => ['enabled' => true, 'points' => 10],
		'largeValue'      => ['enabled' => true, 'points' => 20],
		'client'          => ['enabled' => true, 'points' => 15],
		'source'          => ['enabled' => true, 'points' => 15],
		'closeDateSoon'   => ['enabled' => true, 'points' => 10],
		'priority'        => ['enabled' => true, 'points' => 10],
		'longDescription' => ['enabled' => false, 'points' => 5],
	];

	/**
	 * The default value threshold in euro (criterion largeValue).
	 *
	 * @var integer
	 */
	public const DEFAULT_VALUE_THRESHOLD = 25000;

	/**
	 * The default score from which a lead counts as qualified.
	 *
	 * @var integer
	 */
	public const DEFAULT_QUALIFIED_FROM = 60;

	/**
	 * The defaults, in the stored shape.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int}
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function defaults(): array {
		$criteria = [];
		foreach (self::DEFAULT_CRITERIA as $id => $default) {
			$criteria[] = ['id' => $id, 'enabled' => $default['enabled'], 'points' => $default['points']];
		}

		return [
			'criteria'       => $criteria,
			'valueThreshold' => self::DEFAULT_VALUE_THRESHOLD,
			'qualifiedFrom'  => self::DEFAULT_QUALIFIED_FROM,
		];
	}//end defaults()

	/**
	 * The criteria a stored value holds; the defaults where it is empty,
	 * broken or out of range, so a bad value never breaks the score.
	 *
	 * @param string $stored The stored JSON.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int}
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function fromStored(string $stored): array {
		$data = json_decode($stored, true);
		if (is_array($data) === false || $this->refusal(data: $data) !== null) {
			return $this->defaults();
		}

		return $this->normalise(data: $data);
	}//end fromStored()

	/**
	 * Why a submitted set cannot be saved, or null when it can.
	 *
	 * @param array<string, mixed> $data The submitted criteria.
	 *
	 * @return string|null The reason, in English (translated by the page).
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function refusal(array $data): ?string {
		$criteria = ($data['criteria'] ?? null);
		if (is_array($criteria) === false) {
			return 'The criteria are not a list.';
		}

		foreach ($criteria as $criterion) {
			$reason = $this->criterionRefusal(criterion: $criterion);
			if ($reason !== null) {
				return $reason;
			}
		}

		// Count the set that is stored: a criterion left out keeps its default
		// (normalise()), so it counts too. Counting only the submitted ones let a
		// set over 100 be saved, and fromStored() then read it back as the defaults.
		if ($this->enabledPoints(data: $data) > self::MAX_SCORE) {
			return 'The criteria that are on add more than 100 points together.';
		}

		return $this->limitsRefusal(data: $data);
	}//end refusal()

	/**
	 * The points of the stored set's enabled criteria together, defaults included for those left out.
	 *
	 * @param array<string, mixed> $data The submitted criteria.
	 *
	 * @return int The total of the enabled criteria's points.
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	private function enabledPoints(array $data): int {
		$total = 0;
		foreach ($this->normalise(data: $data)['criteria'] as $criterion) {
			if ($criterion['enabled'] === true) {
				$total += $criterion['points'];
			}
		}

		return $total;
	}//end enabledPoints()

	/**
	 * Why one submitted criterion cannot be saved, or null when it can.
	 *
	 * @param mixed $criterion The submitted criterion.
	 *
	 * @return string|null The reason.
	 */
	private function criterionRefusal(mixed $criterion): ?string {
		if (is_array($criterion) === false
			|| array_key_exists((string) ($criterion['id'] ?? ''), self::DEFAULT_CRITERIA) === false
		) {
			return 'A criterion is not one of the known criteria.';
		}

		if (is_bool($criterion['enabled'] ?? null) === false) {
			return 'A criterion is neither on nor off.';
		}

		if ($this->isWholeNumberBetween(value: ($criterion['points'] ?? null), max: self::MAX_SCORE) === false) {
			return 'Points are a whole number from 0 to 100.';
		}

		return null;
	}//end criterionRefusal()

	/**
	 * Why the value threshold or the qualified-from score cannot be saved.
	 *
	 * @param array<string, mixed> $data The submitted criteria.
	 *
	 * @return string|null The reason.
	 */
	private function limitsRefusal(array $data): ?string {
		$threshold = ($data['valueThreshold'] ?? null);
		if ((is_int($threshold) === false && is_float($threshold) === false) || $threshold < 0) {
			return 'The value threshold is an amount of 0 or more.';
		}

		if ($this->isWholeNumberBetween(value: ($data['qualifiedFrom'] ?? null), max: self::MAX_SCORE) === false) {
			return 'Qualified from is a whole number from 0 to 100.';
		}

		return null;
	}//end limitsRefusal()

	/**
	 * Whether a value is a whole number from 0 up to the maximum.
	 *
	 * @param mixed $value The value.
	 * @param int   $max   The maximum.
	 *
	 * @return bool
	 */
	private function isWholeNumberBetween(mixed $value, int $max): bool {
		return is_int($value) === true && $value >= 0 && $value <= $max;
	}//end isWholeNumberBetween()

	/**
	 * A valid set in the board's order, every known criterion present once.
	 *
	 * @param array<string, mixed> $data A set refusal() accepts.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int}
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function normalise(array $data): array {
		$given = [];
		foreach ($data['criteria'] as $criterion) {
			$given[$criterion['id']] = $criterion;
		}

		$criteria = [];
		foreach (self::DEFAULT_CRITERIA as $id => $default) {
			$criteria[] = [
				'id'      => $id,
				'enabled' => (bool) ($given[$id]['enabled'] ?? $default['enabled']),
				'points'  => (int) ($given[$id]['points'] ?? $default['points']),
			];
		}

		return [
			'criteria'       => $criteria,
			'valueThreshold' => $data['valueThreshold'],
			'qualifiedFrom'  => $data['qualifiedFrom'],
		];
	}//end normalise()

	/**
	 * Whether a set turns on a criterion that needs OpenRegister's `length` operator.
	 *
	 * @param array{criteria: array<int, array{id: string, enabled: bool, points: int}>} $set A normalised set.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function needsLength(array $set): bool {
		foreach ($set['criteria'] as $criterion) {
			if ($criterion['id'] === 'longDescription' && $criterion['enabled'] === true) {
				return true;
			}
		}

		return false;
	}//end needsLength()

	/**
	 * The JsonLogic expression OpenRegister evaluates for the score: one
	 * `if` per criterion that is on, summed. With none on, the score is 0.
	 *
	 * @param array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float} $set A normalised set.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function expression(array $set): array {
		$terms = [];
		foreach ($set['criteria'] as $criterion) {
			if ($criterion['enabled'] === true) {
				$terms[] = [
					'if' => [
						$this->condition(id: $criterion['id'], valueThreshold: $set['valueThreshold']),
						$criterion['points'],
						0,
					],
				];
			}
		}

		if ($terms === []) {
			$terms = [0, 0];
		}

		return ['+' => $terms];
	}//end expression()

	/**
	 * The score calculation for a set: the existing declaration with the
	 * set's expression, materialised so OpenRegister stores it on every save.
	 *
	 * @param array<string, mixed>                                                                                    $existing The current declaration.
	 * @param array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float} $set      The criteria.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function calculation(array $existing, array $set): array {
		$existing['type'] = 'integer';
		$existing['materialise'] = true;
		$existing['expression'] = $this->expression(set: $set);
		return $existing;
	}//end calculation()

	/**
	 * The condition of one criterion.
	 *
	 * @param string    $id             The criterion.
	 * @param int|float $valueThreshold The value threshold in euro.
	 *
	 * @return array<string, mixed>
	 */
	private function condition(string $id, int|float $valueThreshold): array {
		$soon = ['dateDiff' => ['from' => 'now', 'to' => ['prop' => 'expectedCloseDate'], 'unit' => 'days']];

		return match ($id) {
			'value'           => ['gt' => [['prop' => 'value'], 0]],
			'largeValue'      => ['gt' => [['prop' => 'value'], $valueThreshold]],
			'client'          => ['ne' => [['prop' => 'client'], null]],
			'source'          => $this->oneOf(prop: 'source', values: ['referral', 'partner']),
			'closeDateSoon'   => ['and' => [['gte' => [$soon, 0]], ['lte' => [$soon, self::CLOSE_WITHIN_DAYS]]]],
			'priority'        => $this->oneOf(prop: 'priority', values: ['high', 'urgent']),
			default           => ['gt' => [['length' => [['prop' => 'description']]], self::DESCRIPTION_LONGER_THAN]],
		};
	}//end condition()

	/**
	 * A condition that holds when a property is one of the values.
	 *
	 * @param string             $prop   The property.
	 * @param array<int, string> $values The values.
	 *
	 * @return array<string, mixed>
	 */
	private function oneOf(string $prop, array $values): array {
		$tests = [];
		foreach ($values as $value) {
			$tests[] = ['eq' => [['prop' => $prop], $value]];
		}

		return ['or' => $tests];
	}//end oneOf()
}//end class
