<?php

/**
 * Pipelinq SegmentValueCoercion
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

/**
 * Whether the value of a segment rule can be read as the type of its field:
 * a number for a numeric field, a list for a membership operator, and so on.
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
 */
class SegmentValueCoercion {
	/**
	 * Determine whether a leaf's value is coercible to the field's declared type.
	 *
	 * The operator drives the shape: a member for `contains` / `containsAny`
	 * on an array field, a list for the list operators, a scalar otherwise.
	 *
	 * @param SegmentRuleLeaf $leaf The leaf, carrying a `value`.
	 *
	 * @return bool True when coercion succeeds.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segment-builder-composes-rule-trees
	 */
	public function isValueCoercible(SegmentRuleLeaf $leaf): bool {
		$value = $leaf->node['value'];
		$operator = (string)($leaf->node['operator'] ?? null);
		if ($leaf->fieldType === 'array' && in_array($operator, ['contains', 'containsAny'], true) === true) {
			return $this->isMembershipCoercible(value: $value);
		}

		if (in_array($operator, ['in', 'notIn', 'containsAny', 'between'], true) === true) {
			return $this->isListCoercible(leaf: $leaf);
		}

		return $this->isScalarCoercible(value: $value, fieldType: $leaf->fieldType);
	}//end isValueCoercible()

	/**
	 * Whether a list operator's value is a list of coercible scalars, and a
	 * pair for `between`.
	 *
	 * @param SegmentRuleLeaf $leaf The leaf, carrying a `value`.
	 *
	 * @return bool
	 */
	private function isListCoercible(SegmentRuleLeaf $leaf): bool {
		$value = $leaf->node['value'];
		if (is_array($value) === false) {
			return false;
		}

		if (($leaf->node['operator'] ?? null) === 'between' && count($value) !== 2) {
			return false;
		}

		return $this->allScalarCoercible(values: $value, fieldType: $leaf->fieldType);
	}//end isListCoercible()

	/**
	 * Whether every element coerces to the field type.
	 *
	 * @param array<int|string, mixed> $values    The list value.
	 * @param string                   $fieldType JSON-schema type.
	 *
	 * @return bool
	 */
	private function allScalarCoercible(array $values, string $fieldType): bool {
		foreach ($values as $element) {
			if ($this->isScalarCoercible(value: $element, fieldType: $fieldType) === false) {
				return false;
			}
		}

		return true;
	}//end allScalarCoercible()

	/**
	 * Whether a value can be a MEMBER of an array-typed field.
	 *
	 * 🔴 ON AN ARRAY FIELD, `contains` ASKS ABOUT A MEMBER, NOT ABOUT THE
	 * CONTAINER. Requiring the value to be an array made membership
	 * unexpressible: `valueContains()` has always compared one needle against
	 * each element, and the validator refused the only value shape that ever
	 * reaches it. So "bought this product" could be evaluated and could not be
	 * saved. Widening only, so no rule that validated before this change stops
	 * validating.
	 *
	 * @param mixed $value One member, or a list of them.
	 *
	 * @return bool True when every candidate is a scalar.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-segment-builder-lists-the-signals-and-validates-a-rule-on-one
	 */
	private function isMembershipCoercible(mixed $value): bool {
		$candidates = $value;
		if (is_array($candidates) === false) {
			$candidates = [$value];
		}

		foreach ($candidates as $candidate) {
			if (is_scalar($candidate) === false) {
				return false;
			}
		}

		return true;
	}//end isMembershipCoercible()

	/**
	 * Determine whether one scalar value coerces to the field type.
	 *
	 * @param mixed $value The raw value.
	 * @param string $fieldType JSON-schema type.
	 *
	 * @return bool True when coercion succeeds.
	 */
	private function isScalarCoercible(mixed $value, string $fieldType): bool {
		if ($value === null) {
			return true;
		}

		return match ($fieldType) {
			'integer' => $this->isIntegerCoercible(value: $value),
			'number' => $this->isNumberCoercible(value: $value),
			'boolean' => $this->isBooleanCoercible(value: $value),
			'array' => is_array($value),
			default => (is_scalar($value) === true),
		};
	}//end isScalarCoercible()

	/**
	 * `integer` coercibility: an int, or a string of digits (optional
	 * leading `-`).
	 *
	 * Extracted from {@see isScalarCoercible()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param mixed $value The raw (non-null) value.
	 *
	 * @return bool
	 */
	private function isIntegerCoercible(mixed $value): bool {
		if (is_int($value) === true) {
			return true;
		}

		return (is_string($value) === true && preg_match('/^-?\d+$/', $value) === 1);
	}//end isIntegerCoercible()

	/**
	 * `number` coercibility: an int/float, or a numeric string.
	 *
	 * Extracted from {@see isScalarCoercible()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param mixed $value The raw (non-null) value.
	 *
	 * @return bool
	 */
	private function isNumberCoercible(mixed $value): bool {
		if (is_int($value) === true || is_float($value) === true) {
			return true;
		}

		return (is_string($value) === true && is_numeric($value) === true);
	}//end isNumberCoercible()

	/**
	 * `boolean` coercibility: a bool, a `true`/`false`/`0`/`1` string
	 * (case-insensitive), or the int `0`/`1`.
	 *
	 * Extracted from {@see isScalarCoercible()} so it stays within the
	 * complexity budget; behaviour is unchanged.
	 *
	 * @param mixed $value The raw (non-null) value.
	 *
	 * @return bool
	 */
	private function isBooleanCoercible(mixed $value): bool {
		if (is_bool($value) === true) {
			return true;
		}

		if (is_string($value) === true && in_array(strtolower($value), ['true', 'false', '0', '1'], true) === true) {
			return true;
		}

		return (is_int($value) === true && ($value === 0 || $value === 1));
	}//end isBooleanCoercible()
}//end class
