<?php

/**
 * Pipelinq QuoteRequestConversion
 *
 * An accepted quote becomes a request (a ticket of type request) to fulfil it.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\StoredReference;
use OCP\IAppConfig;
use RuntimeException;

/**
 * "Convert to order" on an accepted quote: it becomes a request and an order.
 *
 * The request carries the quote's client, contact and lead, a reference to
 * the quote, and a description made of the quote's title and lines. The quote
 * keeps a reference to the request, so its page links to it and a second
 * conversion is noticed. The quote then moves to `ordered` through its
 * lifecycle (toOrder).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
class QuoteRequestConversion {
	use QuoteLinesRead;
	use StoredReference;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objects   OpenRegister's object service.
	 * @param TicketServiceInterface          $tickets   The ticket register.
	 * @param IAppConfig             $appConfig App config, source of the register and schema ids.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param TransitionEngine|null  $lifecycle Runs the quote's toOrder transition.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly TicketServiceInterface $tickets,
		private readonly IAppConfig $appConfig,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly ?TransitionEngine $lifecycle=null,
	) {
	}//end __construct()

	/**
	 * Whether a quote may be converted: an accepted quote, or an ordered one again.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when it may be converted.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function allowed(array $quote): bool {
		return in_array(($quote['status'] ?? ''), ['accepted', 'ordered'], true);
	}//end allowed()

	/**
	 * The request the quote was converted to before, or ''.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The request's id, or ''.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function existingRequest(array $quote): string {
		return self::reference(value: $quote['request'] ?? '');
	}//end existingRequest()

	/**
	 * The request's data, from the quote and its lines.
	 *
	 * @param string                           $quoteId The quote's id.
	 * @param array<string, mixed>             $quote   The quote.
	 * @param array<int, array<string, mixed>> $lines   The quote's lines, in their order.
	 *
	 * @return array<string, mixed> The request.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function requestFrom(string $quoteId, array $quote, array $lines): array {
		$title   = trim((string) ($quote['title'] ?? ''));
		$request = [
			'title'       => self::heading(title: $title, number: trim((string) ($quote['number'] ?? ''))),
			'description' => self::description(title: $title, lines: $lines, currency: (string) ($quote['currency'] ?? 'EUR')),
			'status'      => 'new',
			'priority'    => 'normal',
			'quote'       => $quoteId,
		];

		return $request + self::references(quote: $quote);
	}//end requestFrom()

	/**
	 * The request's title: the quote title (or 'Quote') and its number in brackets.
	 *
	 * @param string $title  The quote title, trimmed.
	 * @param string $number The quote number, trimmed.
	 *
	 * @return string The heading.
	 */
	private static function heading(string $title, string $number): string {
		$heading = $title;
		if ($heading === '') {
			$heading = 'Quote';
		}

		if ($number !== '') {
			$heading .= ' ('.$number.')';
		}

		return $heading;
	}//end heading()

	/**
	 * The client, contact and lead the quote names, as references.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return array<string, string> The references that are not empty, by field.
	 */
	private static function references(array $quote): array {
		$found = [];
		foreach (['client', 'contact', 'lead'] as $field) {
			$value = self::reference(value: $quote[$field] ?? '');
			if ($value !== '') {
				$found[$field] = $value;
			}
		}

		return $found;
	}//end references()

	/**
	 * The request's description: the quote title and one row per line.
	 *
	 * @param string                           $title    The quote's title.
	 * @param array<int, array<string, mixed>> $lines    The quote's lines.
	 * @param string                           $currency The quote's currency.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function description(string $title, array $lines, string $currency): string {
		$rows = [];
		if ($title !== '') {
			$rows[] = $title;
		}

		foreach ($lines as $line) {
			$row = self::lineRow(line: $line, currency: $currency);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return implode("\n", $rows);
	}//end description()

	/**
	 * One line of the description: quantity, name and, when known, its total; null for a line without a name.
	 *
	 * @param array<string, mixed> $line     The requested line.
	 * @param string               $currency The currency code.
	 *
	 * @return string|null The row, or null.
	 */
	private static function lineRow(array $line, string $currency): ?string {
		$name = trim((string) ($line['name'] ?? ''));
		if ($name === '') {
			$name = trim((string) ($line['description'] ?? ''));
		}

		if ($name === '') {
			return null;
		}

		$quantity = $line['quantity'] ?? 1;
		$row      = '- '.self::amount(value: $quantity, decimals: false).' x '.$name;
		if (isset($line['total']) === true && is_numeric($line['total']) === true) {
			$row .= ': '.$currency.' '.self::amount(value: $line['total'], decimals: true);
		}

		return $row;
	}//end lineRow()

	/**
	 * Make the request, record it on the quote and move an accepted quote to ordered.
	 *
	 * @param string               $quoteId The quote's id.
	 * @param array<string, mixed> $quote   The quote as the caller read it.
	 *
	 * @return array{id: string, title: string} The request.
	 *
	 * @throws RuntimeException When the register was never imported or a save fails.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public function convert(string $quoteId, array $quote): array {
		[$register, $quoteType, $lineSchema] = $this->quoteSchemas();
		$lines = $this->linesOfQuote(lineTarget: ['register' => $register, 'schema' => $lineSchema], quoteId: $quoteId);

		$request = self::requestFrom(quoteId: $quoteId, quote: $quote, lines: $lines);
		$saved   = self::dataOf(row: $this->tickets->save(ticketType: 'request', payload: $request));
		$id      = (string) ($saved['id'] ?? '');
		if ($id === '') {
			throw new RuntimeException('The request was not stored.');
		}

		$this->objects->saveObject(
			object: self::quoteWithRequest(quote: $quote, requestId: $id),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $quoteType),
				uuid: $quoteId
			)
		);

		if (($quote['status'] ?? '') === 'accepted' && $this->lifecycle !== null) {
			$this->lifecycle->transition(objectId: $quoteId, action: 'toOrder');
		}

		return ['id' => $id, 'title' => (string) $request['title']];
	}//end convert()

	/**
	 * The configured register and the quote and quote-line schemas.
	 *
	 * @return array{0: string, 1: string, 2: string} Register, quote schema and line schema ids.
	 *
	 * @throws RuntimeException When the register was never imported.
	 */
	private function quoteSchemas(): array {
		$register   = $this->registerResolver->resolve();
		$quoteType  = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		$lineSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', '');
		if ($register === '' || $quoteType === '' || $lineSchema === '') {
			throw new RuntimeException('The pipelinq register is not configured.');
		}

		return [$register, $quoteType, $lineSchema];
	}//end quoteSchemas()

	/**
	 * The quote as it is stored back: its own fields plus the request.
	 *
	 * @param array<string, mixed> $quote     The quote.
	 * @param string               $requestId The request's id.
	 *
	 * @return array<string, mixed> The quote to save.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function quoteWithRequest(array $quote, string $requestId): array {
		unset($quote['@self'], $quote['_self']);
		$quote['request'] = $requestId;
		return $quote;
	}//end quoteWithRequest()

	/**
	 * A number as text: whole quantities without decimals, money with two.
	 *
	 * @param mixed $value    The number.
	 * @param bool  $decimals Whether to print two decimals.
	 *
	 * @return string The text.
	 */
	private static function amount(mixed $value, bool $decimals): string {
		$number = 0.0;
		if (is_numeric($value) === true) {
			$number = (float) $value;
		}

		if ($decimals === true) {
			return number_format($number, 2, ',', '.');
		}

		if (floor($number) === $number) {
			return (string) (int) $number;
		}

		return rtrim(rtrim(number_format($number, 2, ',', ''), '0'), ',');
	}//end amount()
}//end class
