<?php

/**
 * Pipelinq QuoteValueReaders.
 *
 * Small readers of the quote and reference values QuoteSender works on.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

/**
 * Pure readers of stored values, shared by the quote sender.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait QuoteValueReaders {

	/**
	 * The number a reminder names: the quote number, else its title.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The number.
	 */
	private static function reminderNumber(array $quote): string {
		$number = trim((string) ($quote['number'] ?? ''));
		if ($number === '') {
			$number = trim((string) ($quote['title'] ?? ''));
		}

		return $number;
	}//end reminderNumber()

	/**
	 * The Y-m-d day of a stored date or date-time, or '' when there is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The day.
	 */
	private static function day(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return substr(trim($value), 0, 10);
	}//end day()

	/**
	 * An id from a reference that is a uuid string or an object with an id.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string|null The id, or null when there is none.
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? null);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end idOf()

	/**
	 * The data of an OpenRegister object, whether it came back as an array or an entity.
	 *
	 * @param mixed $row The object.
	 *
	 * @return array<string, mixed> Its data.
	 */
	private static function rowData(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			return (array) $row->getObject();
		}

		return [];
	}//end rowData()
}//end trait
