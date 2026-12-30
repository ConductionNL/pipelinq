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

		if (is_string($value) === false || is_numeric($value) === false || trim($value) !== $value) {
			return null;
		}

		// An integer spelling becomes an int, anything else (a fraction, an
		// exponent, an integer past PHP_INT_MAX) a float, as `$value + 0` did.
		$float = (float) $value;
		if (preg_match('/^[+-]?\d+$/', $value) === 1 && $float >= PHP_INT_MIN && $float <= PHP_INT_MAX) {
			return (int) $value;
		}

		return $float;
	}//end fromValue()
}//end class
