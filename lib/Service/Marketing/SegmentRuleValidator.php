<?php

/**
 * Pipelinq SegmentRuleValidator
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Marketing
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Service\SegmentRuleLeaf;
use OCA\Pipelinq\Service\SegmentRulePosition;

/**
 * Checks a segment rule tree against the properties of the schema it reads:
 * the field exists, the operator suits the field's type and the value can be
 * read as that type. Answers null when the tree is valid, otherwise the first
 * error, located by its path.
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
 */
class SegmentRuleValidator {
	/**
	 * Constructor.
	 *
	 * @param SegmentValueCoercion $coercion Reads a rule value as the type of its field.
	 */
	public function __construct(
		private SegmentValueCoercion $coercion = new SegmentValueCoercion(),
	) {
	}//end __construct()

	private const OPERATOR_TYPE_MATRIX = [
		'equals' => ['string', 'integer', 'number', 'boolean', 'array'],
		'notEquals' => ['string', 'integer', 'number', 'boolean', 'array'],
		'gt' => ['integer', 'number', 'string'],
		'gte' => ['integer', 'number', 'string'],
		'lt' => ['integer', 'number', 'string'],
		'lte' => ['integer', 'number', 'string'],
		'greaterThan' => ['integer', 'number', 'string'],
		'greaterThanOrEqual' => ['integer', 'number', 'string'],
		'lessThan' => ['integer', 'number', 'string'],
		'lessThanOrEqual' => ['integer', 'number', 'string'],
		'before' => ['string'],
		'after' => ['string'],
		'between' => ['integer', 'number', 'string'],
		'contains' => ['string', 'array'],
		'containsAny' => ['string', 'array'],
		'in' => ['string', 'integer', 'number', 'boolean'],
		'notIn' => ['string', 'integer', 'number', 'boolean'],
		'isNull' => ['string', 'integer', 'number', 'boolean', 'array'],
		'isNotNull' => ['string', 'integer', 'number', 'boolean', 'array'],
	];

	/**
	 * Recursively validate a node.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @param SegmentRulePosition  $at   The node's path and the schema properties map.
	 *
	 * @return string|null Error string or null.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
	 */
	public function validateNode(array $node, SegmentRulePosition $at): ?string {
		$type = $this->nodeType(node: $node);
		if ($type === 'AND' || $type === 'OR') {
			return $this->validateCompositeNode(node: $node, at: $at);
		}

		if ($type === 'NOT') {
			return $this->validateNotNode(node: $node, at: $at);
		}

		return $this->validateLeafNode(node: $node, at: $at);
	}//end validateNode()

	/**
	 * Validate an `AND`/`OR` node: non-empty `children`, each an object,
	 * each recursively valid.
	 *
	 * Extracted from {@see validateNode()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @param SegmentRulePosition  $at   The node's path and the schema properties map.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateCompositeNode(array $node, SegmentRulePosition $at): ?string {
		$children = ($node['children'] ?? null);
		if (is_array($children) === false || $children === []) {
			return sprintf('%s: composite "%s" node requires non-empty "children".', $at->path, $this->nodeType(node: $node));
		}

		return $this->validateChildren(children: $children, at: $at);
	}//end validateCompositeNode()

	/**
	 * Validate the children of a composite node, in order; the first error wins.
	 *
	 * @param array<int|string, mixed> $children The node's children.
	 * @param SegmentRulePosition      $at       The composite node's position.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateChildren(array $children, SegmentRulePosition $at): ?string {
		foreach ($children as $index => $child) {
			if (is_array($child) === false) {
				return sprintf('%s.children[%d]: child must be an object.', $at->path, $index);
			}

			$childError = $this->validateNode(node: $child, at: $at->child(segment: '.children[' . $index . ']'));
			if ($childError !== null) {
				return $childError;
			}
		}

		return null;
	}//end validateChildren()

	/**
	 * Validate a `NOT` node: exactly one child, which must be an object
	 * and recursively valid.
	 *
	 * Extracted from {@see validateNode()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @param SegmentRulePosition  $at   The node's path and the schema properties map.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateNotNode(array $node, SegmentRulePosition $at): ?string {
		$children = ($node['children'] ?? null);
		if (is_array($children) === false || count($children) !== 1) {
			return sprintf('%s: NOT node requires exactly one child.', $at->path);
		}

		$child = $children[0];
		if (is_array($child) === false) {
			return sprintf('%s.children[0]: child must be an object.', $at->path);
		}

		return $this->validateNode(node: $child, at: $at->child(segment: '.children[0]'));
	}//end validateNotNode()

	/**
	 * Validate a leaf predicate node: `field` declared on the schema,
	 * `operator` supported and valid for the field's type, and (unless a
	 * null-check operator) a coercible `value`.
	 *
	 * Extracted from {@see validateNode()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param array<string, mixed> $node Tree node.
	 * @param SegmentRulePosition  $at   The node's path and the schema properties map.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateLeafNode(array $node, SegmentRulePosition $at): ?string {
		$field = ($node['field'] ?? null);
		if (is_string($field) === false || $field === '') {
			return sprintf('%s: leaf predicate requires non-empty "field".', $at->path);
		}

		$fieldType = $this->resolveFieldType(field: $field, properties: $at->properties);
		if ($fieldType === null) {
			return sprintf('%s: field "%s" is not declared on the entity schema.', $at->path, $field);
		}

		return $this->validateLeafOperator(
			leaf: new SegmentRuleLeaf(node: $node, path: $at->path, field: $field, fieldType: $fieldType)
		);
	}//end validateLeafNode()

	/**
	 * Validate a declared leaf's operator: supported, valid for the field's
	 * type, and then its value unless it is a null check.
	 *
	 * @param SegmentRuleLeaf $leaf The leaf.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateLeafOperator(SegmentRuleLeaf $leaf): ?string {
		$operator = ($leaf->node['operator'] ?? null);
		$allowedTypes = $this->resolveAllowedTypesForOperator(operator: $operator);
		if ($allowedTypes === null) {
			return sprintf('%s: operator "%s" is not supported.', $leaf->path, (string)$operator);
		}

		if (in_array($leaf->fieldType, $allowedTypes, true) === false) {
			return $this->operatorTypeError(leaf: $leaf);
		}

		if (in_array($operator, ['isNull', 'isNotNull'], true) === true) {
			return null;
		}

		return $this->validateLeafValue(leaf: $leaf);
	}//end validateLeafOperator()

	/**
	 * The error for an operator that is not valid for the field's type.
	 *
	 * @param SegmentRuleLeaf $leaf The leaf.
	 *
	 * @return string
	 */
	private function operatorTypeError(SegmentRuleLeaf $leaf): string {
		return sprintf(
			'%s: operator "%s" is not valid for field "%s" of type "%s".',
			$leaf->path,
			(string)($leaf->node['operator'] ?? null),
			$leaf->field,
			$leaf->fieldType
		);
	}//end operatorTypeError()

	/**
	 * Validate a leaf's value: present, and coercible to the field's type.
	 *
	 * @param SegmentRuleLeaf $leaf The leaf.
	 *
	 * @return string|null Error string or null.
	 */
	private function validateLeafValue(SegmentRuleLeaf $leaf): ?string {
		if (array_key_exists('value', $leaf->node) === false) {
			return sprintf('%s: operator "%s" requires a "value".', $leaf->path, (string)($leaf->node['operator'] ?? null));
		}

		if ($this->coercion->isValueCoercible(leaf: $leaf) === false) {
			return sprintf(
				'%s: value for field "%s" is not coercible to type "%s".',
				$leaf->path,
				$leaf->field,
				$leaf->fieldType
			);
		}

		return null;
	}//end validateLeafValue()

	/**
	 * Resolve the JSON-schema types an operator is valid for, or null when
	 * the operator is not a recognised, supported operator.
	 *
	 * Extracted from {@see validateLeafNode()} so the `is_string($operator)`
	 * guard and the `OPERATOR_TYPE_MATRIX` lookup collapse into one branch
	 * instead of two (`is_string(...) === false || isset(...) === false`);
	 * behaviour is unchanged.
	 *
	 * @param mixed $operator The raw operator value.
	 *
	 * @return array<int, string>|null Allowed JSON-schema types, or null when unsupported.
	 */
	private function resolveAllowedTypesForOperator(mixed $operator): ?array {
		if (is_string($operator) === false) {
			return null;
		}

		return (self::OPERATOR_TYPE_MATRIX[$operator] ?? null);
	}//end resolveAllowedTypesForOperator()

	/**
	 * Resolve the declared JSON-schema type for a leaf `field`, supporting
	 * both a plain top-level property name (`phones`) and a dotted
	 * `arrayProp.subProp` path into an array-of-objects property's item
	 * schema (`phones.kind`, `socialProfiles.network`). Returns null when
	 * the field (or, for a dotted path, its parent array or the named
	 * sub-property) is not declared — the caller turns that into the
	 * existing "not declared on the entity schema" validation error.
	 *
	 * @param string $field The leaf field name, plain or dotted.
	 * @param array<string, mixed> $properties Schema properties map.
	 *
	 * @return string|null The JSON-schema type, or null when undeclared.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-rule-fields-reach-into-array-of-object-properties
	 */
	private function resolveFieldType(string $field, array $properties): ?string {
		if (str_contains($field, '.') === false) {
			return $this->topLevelFieldType(field: $field, properties: $properties);
		}

		return $this->itemFieldType(field: $field, properties: $properties);
	}//end resolveFieldType()

	/**
	 * The declared type of a plain top-level field, or null when undeclared.
	 *
	 * @param string               $field      The field name.
	 * @param array<string, mixed> $properties Schema properties map.
	 *
	 * @return string|null
	 */
	private function topLevelFieldType(string $field, array $properties): ?string {
		if (array_key_exists($field, $properties) === false) {
			return null;
		}

		return $this->propertyType(property: $properties[$field]);
	}//end topLevelFieldType()

	/**
	 * The declared type of a dotted `arrayProp.subProp` field, or null when
	 * the parent is not a declared array or the sub-property is undeclared.
	 *
	 * @param string               $field      The dotted field path.
	 * @param array<string, mixed> $properties Schema properties map.
	 *
	 * @return string|null
	 */
	private function itemFieldType(string $field, array $properties): ?string {
		[$parent, $child] = explode('.', $field, 2);
		$itemProperties = $this->arrayItemProperties(parent: $parent, properties: $properties);
		if (is_array($itemProperties) === false || array_key_exists($child, $itemProperties) === false) {
			return null;
		}

		return $this->propertyType(property: $itemProperties[$child]);
	}//end itemFieldType()

	/**
	 * Return the canonical node type — `AND`, `OR`, `NOT`, or `LEAF`.
	 *
	 * @param array<string, mixed> $node Tree node.
	 *
	 * @return string The node type.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
	 */
	public function nodeType(array $node): string {
		$declared = ($node['type'] ?? null);
		if (is_string($declared) === true) {
			$upper = strtoupper($declared);
			if (in_array($upper, ['AND', 'OR', 'NOT'], true) === true) {
				return $upper;
			}
		}

		return 'LEAF';
	}//end nodeType()

	/**
	 * The item properties of a declared array-typed property; null when the
	 * property is undeclared or not an array.
	 *
	 * @param string               $parent     The parent property name.
	 * @param array<string, mixed> $properties Schema properties map.
	 *
	 * @return mixed The item properties as declared, or null.
	 */
	private function arrayItemProperties(string $parent, array $properties): mixed {
		if (array_key_exists($parent, $properties) === false) {
			return null;
		}

		$parentProperty = $properties[$parent];
		if (is_array($parentProperty) === false || ($parentProperty['type'] ?? null) !== 'array') {
			return null;
		}

		return $parentProperty['items']['properties'] ?? null;
	}//end arrayItemProperties()

	/**
	 * Resolve a schema property's JSON-schema type, defaulting to string.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return string Type string.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
	 */
	public function propertyType(mixed $property): string {
		if (is_array($property) === true && isset($property['type']) === true && is_string($property['type']) === true) {
			return $property['type'];
		}

		return 'string';
	}//end propertyType()

	/**
	 * Validate a whole rule tree, starting at its root.
	 *
	 * @param array<string, mixed> $tree       The rule tree.
	 * @param array<string, mixed> $properties The schema properties map.
	 *
	 * @return string|null NULL on success, otherwise the first error.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
	 */
	public function validateTree(array $tree, array $properties): ?string {
		return $this->validateNode(node: $tree, at: new SegmentRulePosition(path: '$', properties: $properties));
	}//end validateTree()
}//end class
