<?php

/**
 * Pipelinq QuoteTemplateData.
 *
 * The blocks of a quote's template data: its header, its recipient and its priced part.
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
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use DateTimeImmutable;

/**
 * Builds the parts QuoteSender::templateData() joins; reads no storage.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
final class QuoteTemplateData {

	/**
	 * The quote block of the template data, without its recipient.
	 *
	 * @param array{number: string, validUntil: string} $quote    The quote number and the last day it holds.
	 * @param array<string, mixed>                       $document Title, version and adviser.
	 *
	 * @return array<string, mixed> Number, title, version, adviser, date and validUntil.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function quoteHeader(array $quote, array $document): array {
		return [
			'number'     => $quote['number'],
			'title'      => (string) ($document['title'] ?? ''),
			'version'    => (int) ($document['version'] ?? 1),
			'adviser'    => (string) ($document['adviser'] ?? ''),
			'date'       => (new DateTimeImmutable())->format('Y-m-d'),
			'validUntil' => $quote['validUntil'],
		];
	}//end quoteHeader()

	/**
	 * The recipient with the salutation name and address the document carries.
	 *
	 * @param array{email: string, name: string, source: string} $recipient Who it goes to.
	 * @param array<string, mixed>                               $document  Salutation name and address.
	 *
	 * @return array<string, mixed> The recipient.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function recipientOf(array $recipient, array $document): array {
		return $recipient + [
			'salutationName' => (string) ($document['salutationName'] ?? ''),
			'address'        => (array) ($document['address'] ?? []),
		];
	}//end recipientOf()

	/**
	 * The totals per VAT rate, the described lines and the payment instalments.
	 *
	 * @param array{totals: array<string, mixed>, lines: list<array<string, mixed>>} $priced The totals per VAT rate and the lines.
	 * @param string                                                                $term   The payment term.
	 *
	 * @return array<string, mixed> totals, lines and instalments.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-the-quote-shows-vat-per-rate-req-qslice-003
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
	 */
	public function pricedData(array $priced, string $term): array {
		$totals = $priced['totals'];
		$data   = new QuoteDocumentData();

		return [
			'totals'      => $data->labelledTotals(totals: $totals),
			'lines'       => $data->describedLines(lines: $priced['lines']),
			'instalments' => (new PaymentInstalments())->parse(term: $term, total: (float) ($totals['totalInclVat'] ?? 0)),
		];
	}//end pricedData()
}//end class
