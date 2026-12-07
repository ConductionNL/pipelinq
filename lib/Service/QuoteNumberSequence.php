<?php

/**
 * Pipelinq QuoteNumberSequence.
 *
 * Hands out a quote's number, "OFF-2026-0042": the quote's own yearly
 * counter, allocated race-safe the same way as the invoice numbers.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\QuoteNumberSequenceInterface;
use OCA\Pipelinq\Service\Quote\QuoteSettings;

/**
 * Race-safe quote number allocator.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */
class QuoteNumberSequence extends InvoiceSequenceService implements QuoteNumberSequenceInterface {
	/**
	 * App-config key holding the last allocated quote counter value for the year.
	 *
	 * @var string
	 */
	protected const COUNTER_KEY = 'quote_number_counter';

	/**
	 * App-config key holding the year the quote counter belongs to.
	 *
	 * @var string
	 */
	protected const COUNTER_YEAR_KEY = 'quote_number_counter_year';

	/**
	 * Write a claimed counter value as a quote number.
	 *
	 * @param int $year   The calendar year.
	 * @param int $number The claimed counter value.
	 *
	 * @return string The quote number in the admin's number format, e.g. "OFF-2026-0042".
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
	 * @spec openspec/changes/quote-settings-admin/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	protected function format(int $year, int $number): string {
		$format = (new QuoteSettings(appConfig: $this->appConfig))->numberFormat();

		return QuoteSettings::formatNumber(format: $format, year: $year, number: $number);
	}//end format()
}//end class
