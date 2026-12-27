<?php

/**
 * Pipelinq QuoteValidity.
 *
 * How long a sent quote holds.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use DateTimeImmutable;

/**
 * Works out the last day a quote holds.
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 */
final class QuoteValidity {

	/**
	 * Hold the number of days a quote holds when no date is asked for.
	 *
	 * @param int $days How many days a quote holds without a date.
	 */
	public function __construct(private readonly int $days) {
	}//end __construct()

	/**
	 * The last day a quote holds: the date asked for, or the configured number
	 * of days from today.
	 *
	 * @param string            $value The requested date, or ''.
	 * @param DateTimeImmutable $today Today, at midnight.
	 *
	 * @return string|null The date as Y-m-d, or null when it is not a date or lies in the past.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function until(string $value, DateTimeImmutable $today): ?string {
		$value = trim($value);
		if ($value === '') {
			return $today->modify('+'.$this->days.' days')->format('Y-m-d');
		}

		$date = date_create_immutable_from_format(format: '!Y-m-d', datetime: $value);
		if ($date === false || $date->format('Y-m-d') !== $value || $date < $today) {
			return null;
		}

		return $value;
	}//end until()
}//end class
