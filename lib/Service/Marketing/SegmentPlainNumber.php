<?php

/**
 * Pipelinq marketing: a segment rule value as a plain number.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * Reads a rule value as the int or float it spells, for a numeric `_where` comparison.
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */
final class SegmentPlainNumber {

	/**
	 * A rule value as the number it spells, or null when it is no plain number.
	 *
	 * A numeric string with surrounding whitespace is not a plain number, so
	 * that comparison stays in PHP.
	 *
	 * @param mixed $value The rule value.
	 *
	 * @return int|float|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
	 */
	public function fromValue(mixed $value): int|float|null {
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		if ($this->isPlainNumericString(value: $value) === false) {
			return null;
		}

		// An integer spelling becomes an int, anything else (a fraction, an
		// exponent, an integer past PHP_INT_MAX) a float, as `$value + 0` did.
		$float = (float) $value;
		if ($this->spellsInteger(value: $value, float: $float) === true) {
			return (int) $value;
		}

		return $float;
	}//end fromValue()

	/**
	 * Whether a value is a numeric string without surrounding whitespace.
	 *
	 * @param mixed $value The rule value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true string $value
	 * @phpstan-assert-if-true string $value
	 */
	private function isPlainNumericString(mixed $value): bool {
		return is_string($value) === true && is_numeric($value) === true && trim($value) === $value;
	}//end isPlainNumericString()

	/**
	 * Whether a numeric string spells an integer that fits an int.
	 *
	 * @param string $value The numeric string.
	 * @param float  $float The string read as a float.
	 *
	 * @return bool
	 */
	private function spellsInteger(string $value, float $float): bool {
		return preg_match('/^[+-]?\d+$/', $value) === 1 && $float >= PHP_INT_MIN && $float <= PHP_INT_MAX;
	}//end spellsInteger()
}//end class
