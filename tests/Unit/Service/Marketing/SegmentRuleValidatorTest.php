<?php

/**
 * Behavioural tests for the segment rule validator and its value coercion.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\SegmentRuleValidator;
use OCA\Pipelinq\Service\Marketing\SegmentValueCoercion;
use OCA\Pipelinq\Service\SegmentRuleLeaf;
use PHPUnit\Framework\TestCase;

/**
 * A rule tree is valid or answers the first error, located by its path.
 */
class SegmentRuleValidatorTest extends TestCase
{
    private const PROPERTIES = [
        'name'   => ['type' => 'string'],
        'age'    => ['type' => 'integer'],
        'score'  => ['type' => 'number'],
        'active' => ['type' => 'boolean'],
        'tags'   => ['type' => 'array'],
        'phones' => [
            'type'  => 'array',
            'items' => ['properties' => ['kind' => ['type' => 'string']]],
        ],
    ];

    private SegmentRuleValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new SegmentRuleValidator();
    }//end setUp()

    /**
     * Validate a tree against the fixture properties.
     *
     * @param array<string, mixed> $tree The tree.
     *
     * @return string|null
     */
    private function check(array $tree): ?string
    {
        return $this->validator->validateTree(tree: $tree, properties: self::PROPERTIES);
    }//end check()

    public function testValidLeafAnswersNull(): void
    {
        $this->assertNull($this->check(['field' => 'age', 'operator' => 'gt', 'value' => 18]));
    }//end testValidLeafAnswersNull()

    public function testNodeTypeIsCaseInsensitiveAndDefaultsToLeaf(): void
    {
        $this->assertSame('AND', $this->validator->nodeType(node: ['type' => 'and']));
        $this->assertSame('OR', $this->validator->nodeType(node: ['type' => 'Or']));
        $this->assertSame('NOT', $this->validator->nodeType(node: ['type' => 'not']));
        $this->assertSame('LEAF', $this->validator->nodeType(node: ['type' => 'xor']));
        $this->assertSame('LEAF', $this->validator->nodeType(node: ['type' => 5]));
        $this->assertSame('LEAF', $this->validator->nodeType(node: []));
    }//end testNodeTypeIsCaseInsensitiveAndDefaultsToLeaf()

    public function testPropertyTypeDefaultsToString(): void
    {
        $this->assertSame('integer', $this->validator->propertyType(property: ['type' => 'integer']));
        $this->assertSame('string', $this->validator->propertyType(property: ['type' => 7]));
        $this->assertSame('string', $this->validator->propertyType(property: []));
        $this->assertSame('string', $this->validator->propertyType(property: 'nope'));
    }//end testPropertyTypeDefaultsToString()

    public function testCompositeNeedsNonEmptyChildren(): void
    {
        $this->assertSame(
            '$: composite "AND" node requires non-empty "children".',
            $this->check(['type' => 'AND', 'children' => []])
        );
        $this->assertSame(
            '$: composite "OR" node requires non-empty "children".',
            $this->check(['type' => 'OR'])
        );
    }//end testCompositeNeedsNonEmptyChildren()

    public function testCompositeChildMustBeAnObject(): void
    {
        $this->assertSame(
            '$.children[1]: child must be an object.',
            $this->check(
                [
                    'type'     => 'AND',
                    'children' => [
                        ['field' => 'name', 'operator' => 'equals', 'value' => 'x'],
                        'oops',
                    ],
                ]
            )
        );
    }//end testCompositeChildMustBeAnObject()

    public function testFirstChildErrorWinsAndCarriesItsPath(): void
    {
        $tree = [
            'type'     => 'OR',
            'children' => [
                ['field' => 'name', 'operator' => 'equals', 'value' => 'x'],
                ['field' => 'ghost', 'operator' => 'equals', 'value' => 'x'],
                ['field' => 'other', 'operator' => 'equals', 'value' => 'x'],
            ],
        ];
        $this->assertSame(
            '$.children[1]: field "ghost" is not declared on the entity schema.',
            $this->check($tree)
        );
    }//end testFirstChildErrorWinsAndCarriesItsPath()

    public function testNotNeedsExactlyOneObjectChild(): void
    {
        $this->assertSame(
            '$: NOT node requires exactly one child.',
            $this->check(['type' => 'NOT', 'children' => []])
        );
        $leaf = ['field' => 'name', 'operator' => 'equals', 'value' => 'x'];
        $this->assertSame(
            '$: NOT node requires exactly one child.',
            $this->check(['type' => 'NOT', 'children' => [$leaf, $leaf]])
        );
        $this->assertSame(
            '$.children[0]: child must be an object.',
            $this->check(['type' => 'NOT', 'children' => ['x']])
        );
        $this->assertNull($this->check(['type' => 'NOT', 'children' => [$leaf]]));
    }//end testNotNeedsExactlyOneObjectChild()

    public function testNestedPathsAreChained(): void
    {
        $tree = [
            'type'     => 'AND',
            'children' => [
                [
                    'type'     => 'NOT',
                    'children' => [['field' => 'age', 'operator' => 'gt']],
                ],
            ],
        ];
        $this->assertSame(
            '$.children[0].children[0]: operator "gt" requires a "value".',
            $this->check($tree)
        );
    }//end testNestedPathsAreChained()

    public function testLeafNeedsAFieldDeclaredOnTheSchema(): void
    {
        $this->assertSame(
            '$: leaf predicate requires non-empty "field".',
            $this->check(['operator' => 'equals', 'value' => 1])
        );
        $this->assertSame(
            '$: leaf predicate requires non-empty "field".',
            $this->check(['field' => '', 'operator' => 'equals', 'value' => 1])
        );
        $this->assertSame(
            '$: field "ghost" is not declared on the entity schema.',
            $this->check(['field' => 'ghost', 'operator' => 'equals', 'value' => 1])
        );
    }//end testLeafNeedsAFieldDeclaredOnTheSchema()

    public function testUnsupportedOperatorIsRefused(): void
    {
        $this->assertSame(
            '$: operator "like" is not supported.',
            $this->check(['field' => 'name', 'operator' => 'like', 'value' => 'a'])
        );
        $this->assertSame(
            '$: operator "5" is not supported.',
            $this->check(['field' => 'name', 'operator' => 5, 'value' => 'a'])
        );
        $this->assertSame(
            '$: operator "" is not supported.',
            $this->check(['field' => 'name', 'value' => 'a'])
        );
    }//end testUnsupportedOperatorIsRefused()

    public function testOperatorMustSuitTheFieldType(): void
    {
        $this->assertSame(
            '$: operator "gt" is not valid for field "active" of type "boolean".',
            $this->check(['field' => 'active', 'operator' => 'gt', 'value' => true])
        );
        $this->assertSame(
            '$: operator "before" is not valid for field "age" of type "integer".',
            $this->check(['field' => 'age', 'operator' => 'before', 'value' => '2026-01-01'])
        );
        $this->assertNull($this->check(['field' => 'name', 'operator' => 'before', 'value' => '2026-01-01']));
    }//end testOperatorMustSuitTheFieldType()

    public function testNullChecksNeedNoValue(): void
    {
        $this->assertNull($this->check(['field' => 'tags', 'operator' => 'isNull']));
        $this->assertNull($this->check(['field' => 'age', 'operator' => 'isNotNull']));
    }//end testNullChecksNeedNoValue()

    public function testOtherOperatorsNeedAValueThatCoerces(): void
    {
        $this->assertSame(
            '$: operator "equals" requires a "value".',
            $this->check(['field' => 'name', 'operator' => 'equals'])
        );
        $this->assertSame(
            '$: value for field "age" is not coercible to type "integer".',
            $this->check(['field' => 'age', 'operator' => 'equals', 'value' => 'abc'])
        );
        $this->assertNull($this->check(['field' => 'age', 'operator' => 'equals', 'value' => '42']));
    }//end testOtherOperatorsNeedAValueThatCoerces()

    public function testDottedFieldReachesIntoArrayItemProperties(): void
    {
        $this->assertNull($this->check(['field' => 'phones.kind', 'operator' => 'equals', 'value' => 'mobile']));
        $this->assertSame(
            '$: field "phones.fax" is not declared on the entity schema.',
            $this->check(['field' => 'phones.fax', 'operator' => 'equals', 'value' => 'x'])
        );
        $this->assertSame(
            '$: field "name.kind" is not declared on the entity schema.',
            $this->check(['field' => 'name.kind', 'operator' => 'equals', 'value' => 'x'])
        );
        $this->assertSame(
            '$: field "ghost.kind" is not declared on the entity schema.',
            $this->check(['field' => 'ghost.kind', 'operator' => 'equals', 'value' => 'x'])
        );
    }//end testDottedFieldReachesIntoArrayItemProperties()

    /**
     * Build a leaf for the coercion tests.
     *
     * @param string $type     The field type.
     * @param string $operator The operator.
     * @param mixed  $value    The value.
     *
     * @return SegmentRuleLeaf
     */
    private function leaf(string $type, string $operator, mixed $value): SegmentRuleLeaf
    {
        return new SegmentRuleLeaf(
            node: ['field' => 'f', 'operator' => $operator, 'value' => $value],
            path: '$',
            field: 'f',
            fieldType: $type
        );
    }//end leaf()

    /**
     * Coerce one leaf.
     *
     * @param string $type     The field type.
     * @param string $operator The operator.
     * @param mixed  $value    The value.
     *
     * @return bool
     */
    private function coercible(string $type, string $operator, mixed $value): bool
    {
        return (new SegmentValueCoercion())->isValueCoercible(leaf: $this->leaf($type, $operator, $value));
    }//end coercible()

    public function testIntegerCoercion(): void
    {
        $this->assertTrue($this->coercible('integer', 'equals', 5));
        $this->assertTrue($this->coercible('integer', 'equals', '-12'));
        $this->assertFalse($this->coercible('integer', 'equals', '1.5'));
        $this->assertFalse($this->coercible('integer', 'equals', 1.5));
        $this->assertTrue($this->coercible('integer', 'equals', null));
    }//end testIntegerCoercion()

    public function testNumberCoercion(): void
    {
        $this->assertTrue($this->coercible('number', 'gt', 1.5));
        $this->assertTrue($this->coercible('number', 'gt', '2.5'));
        $this->assertFalse($this->coercible('number', 'gt', 'abc'));
        $this->assertFalse($this->coercible('number', 'gt', true));
    }//end testNumberCoercion()

    public function testBooleanCoercion(): void
    {
        $this->assertTrue($this->coercible('boolean', 'equals', false));
        $this->assertTrue($this->coercible('boolean', 'equals', 'TRUE'));
        $this->assertTrue($this->coercible('boolean', 'equals', '0'));
        $this->assertTrue($this->coercible('boolean', 'equals', 1));
        $this->assertFalse($this->coercible('boolean', 'equals', 2));
        $this->assertFalse($this->coercible('boolean', 'equals', 'yes'));
    }//end testBooleanCoercion()

    public function testStringAndArrayFieldsTakeScalarsAndArraysRespectively(): void
    {
        $this->assertTrue($this->coercible('string', 'equals', 12));
        $this->assertFalse($this->coercible('string', 'equals', ['a']));
        $this->assertTrue($this->coercible('array', 'equals', ['a']));
        $this->assertFalse($this->coercible('array', 'equals', 'a'));
    }//end testStringAndArrayFieldsTakeScalarsAndArraysRespectively()

    public function testListOperatorsNeedAListOfCoercibleScalars(): void
    {
        $this->assertTrue($this->coercible('integer', 'in', [1, '2']));
        $this->assertFalse($this->coercible('integer', 'in', 1));
        $this->assertFalse($this->coercible('integer', 'notIn', [1, 'x']));
        $this->assertTrue($this->coercible('integer', 'in', []));
    }//end testListOperatorsNeedAListOfCoercibleScalars()

    public function testBetweenNeedsAPair(): void
    {
        $this->assertTrue($this->coercible('integer', 'between', [1, 10]));
        $this->assertFalse($this->coercible('integer', 'between', [1]));
        $this->assertFalse($this->coercible('integer', 'between', [1, 2, 3]));
        $this->assertFalse($this->coercible('integer', 'between', [1, 'x']));
    }//end testBetweenNeedsAPair()

    public function testContainsOnAnArrayFieldAsksAboutAMember(): void
    {
        $this->assertTrue($this->coercible('array', 'contains', 'gold'));
        $this->assertTrue($this->coercible('array', 'contains', ['gold', 'silver']));
        $this->assertTrue($this->coercible('array', 'containsAny', ['gold', 3]));
        $this->assertFalse($this->coercible('array', 'contains', [['nested']]));
        $this->assertFalse($this->coercible('array', 'contains', null));
    }//end testContainsOnAnArrayFieldAsksAboutAMember()

    public function testContainsAnyOnAStringFieldNeedsAList(): void
    {
        $this->assertTrue($this->coercible('string', 'containsAny', ['a', 'b']));
        $this->assertFalse($this->coercible('string', 'containsAny', 'a'));
    }//end testContainsAnyOnAStringFieldNeedsAList()
}//end class
