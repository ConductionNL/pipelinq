<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\SegmentValueCoercion;
use OCA\Pipelinq\Service\SegmentRuleLeaf;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for whether a segment rule's value fits its field's type.
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
 */
class SegmentValueCoercionTest extends TestCase {

	/**
	 * Whether a rule with this operator and value fits a field of this type.
	 *
	 * @param string $fieldType The field's type.
	 * @param string $operator  The rule's operator.
	 * @param mixed  $value     The rule's value.
	 *
	 * @return bool
	 */
	private function fits(string $fieldType, string $operator, mixed $value): bool {
		$leaf = new SegmentRuleLeaf(node: ['operator' => $operator, 'value' => $value], path: 'rules.0', field: 'f', fieldType: $fieldType);

		return (new SegmentValueCoercion())->isValueCoercible(leaf: $leaf);
	}//end fits()

	/**
	 * An integer takes an int or a string of digits, with a sign; not a decimal.
	 *
	 * @return void
	 */
	public function testIntegerValues(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'integer', operator: 'eq', value: 5));
		$this->assertTrue(condition: $this->fits(fieldType: 'integer', operator: 'eq', value: '-12'));
		$this->assertFalse(condition: $this->fits(fieldType: 'integer', operator: 'eq', value: '1.5'));
		$this->assertFalse(condition: $this->fits(fieldType: 'integer', operator: 'eq', value: 1.5));
	}//end testIntegerValues()

	/**
	 * A number takes an int, a float or a numeric string.
	 *
	 * @return void
	 */
	public function testNumberValues(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'number', operator: 'gt', value: 1.5));
		$this->assertTrue(condition: $this->fits(fieldType: 'number', operator: 'gt', value: '2.25'));
		$this->assertFalse(condition: $this->fits(fieldType: 'number', operator: 'gt', value: 'many'));
	}//end testNumberValues()

	/**
	 * A boolean takes true and false, their words, and 0 and 1.
	 *
	 * @return void
	 */
	public function testBooleanValues(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'boolean', operator: 'eq', value: false));
		$this->assertTrue(condition: $this->fits(fieldType: 'boolean', operator: 'eq', value: 'TRUE'));
		$this->assertTrue(condition: $this->fits(fieldType: 'boolean', operator: 'eq', value: 1));
		$this->assertFalse(condition: $this->fits(fieldType: 'boolean', operator: 'eq', value: 2));
		$this->assertFalse(condition: $this->fits(fieldType: 'boolean', operator: 'eq', value: 'yes'));
	}//end testBooleanValues()

	/**
	 * A null value always fits; other types take any scalar but no list.
	 *
	 * @return void
	 */
	public function testNullAndOtherTypes(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'integer', operator: 'eq', value: null));
		$this->assertTrue(condition: $this->fits(fieldType: 'string', operator: 'eq', value: 'Utrecht'));
		$this->assertFalse(condition: $this->fits(fieldType: 'string', operator: 'eq', value: ['Utrecht']));
	}//end testNullAndOtherTypes()

	/**
	 * A list operator needs a list whose every element fits; between needs exactly two.
	 *
	 * @return void
	 */
	public function testListOperators(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'integer', operator: 'in', value: [1, '2']));
		$this->assertFalse(condition: $this->fits(fieldType: 'integer', operator: 'in', value: [1, 'two']));
		$this->assertFalse(condition: $this->fits(fieldType: 'integer', operator: 'notIn', value: 1));
		$this->assertTrue(condition: $this->fits(fieldType: 'number', operator: 'between', value: [1, 9.5]));
		$this->assertFalse(condition: $this->fits(fieldType: 'number', operator: 'between', value: [1, 2, 3]));
	}//end testListOperators()

	/**
	 * On an array field, contains and containsAny take a scalar or a list of scalars.
	 *
	 * @return void
	 */
	public function testMembershipOnAnArrayField(): void {
		$this->assertTrue(condition: $this->fits(fieldType: 'array', operator: 'contains', value: 'vip'));
		$this->assertTrue(condition: $this->fits(fieldType: 'array', operator: 'containsAny', value: ['vip', 3]));
		$this->assertFalse(condition: $this->fits(fieldType: 'array', operator: 'containsAny', value: [['nested']]));
		$this->assertFalse(condition: $this->fits(fieldType: 'array', operator: 'eq', value: 'vip'));
	}//end testMembershipOnAnArrayField()
}//end class
