<?php

/**
 * Pipelinq QuoteLinesRead.
 *
 * Reads a quote's lines in their order, for the services that turn a quote
 * into something else (a request, a contract).
 *
 * @category Service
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
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\Pipelinq\Util\StoredObjectData;

/**
 * A quote's lines in sort order. The using class holds OpenRegister's object service as `$this->objects`.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
trait QuoteLinesRead {
	use StoredObjectData;

	/**
	 * How many lines are read from a quote at most.
	 *
	 * @var int
	 */
	private const QUOTE_LINE_LIMIT = 500;

	/**
	 * The quote's lines in sort order.
	 *
	 * @param array{register: string, schema: string} $lineTarget Register id and quote-line schema id.
	 * @param string                                  $quoteId    The quote's id.
	 *
	 * @return list<array<string, mixed>> The lines.
	 */
	private function linesOfQuote(array $lineTarget, string $quoteId): array {
		$filters = ['register' => $lineTarget['register'], 'schema' => $lineTarget['schema'], 'quote' => $quoteId];
		$found   = $this->objects->findAll(
			config: ['filters' => $filters, 'limit' => self::QUOTE_LINE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$lines = array_map(static fn ($row): array => self::dataOf(row: $row), $found);
		usort($lines, static fn (array $a, array $b): int => ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0)));

		return $lines;
	}//end linesOfQuote()
}//end trait
