<?php

/**
 * Pipelinq QuoteLeadLines
 *
 * The lead's product lines offered to, and copied onto, a new quote made from it.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Copies a lead's product lines onto a draft quote made from that lead.
 *
 * The offer stands while the quote is a draft on a lead that has product lines
 * and the quote itself has none yet; the user takes it ("Copy the lead's
 * products") or leaves it (skips it). Copying twice is refused.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */
class QuoteLeadLines {
	/**
	 * How many lines are read at most.
	 *
	 * @var int
	 */
	private const LINE_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objects   OpenRegister's object service.
	 * @param IAppConfig             $appConfig App config, source of the register and schema ids.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly IAppConfig $appConfig,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The lead a quote was made from, or '' when it has none.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The lead id.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	public static function leadOf(array $quote): string {
		$lead = $quote['lead'] ?? '';
		if (is_array($lead) === true) {
			$lead = ($lead['id'] ?? ($lead['uuid'] ?? ''));
		}

		if (is_string($lead) === false) {
			return '';
		}

		return $lead;
	}//end leadOf()

	/**
	 * A quote line made from one lead product line.
	 *
	 * A flat discount amount becomes the percentage of the line it takes off,
	 * since a quote line only knows a discount in percent.
	 *
	 * @param array<string, mixed> $line      The lead product line.
	 * @param string               $quoteId   The quote.
	 * @param int                  $sortOrder Its place on the quote.
	 *
	 * @return array<string, mixed> The quote line.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	public static function quoteLine(array $line, string $quoteId, int $sortOrder): array {
		$copy = [
			'quote'     => $quoteId,
			'kind'      => 'own',
			...self::amounts(line: $line),
			'sortOrder' => $sortOrder,
		];
		$product = self::productId(line: $line);
		if ($product !== '') {
			$copy['kind']    = 'catalogue';
			$copy['product'] = $product;
		}

		return ($copy + self::texts(line: $line));
	}//end quoteLine()

	/**
	 * The quantity, unit price, discount in percent and total of a lead product line.
	 *
	 * @param array<string, mixed> $line The lead product line.
	 *
	 * @return array{quantity: float, unitPrice: float, discount: float, total: float} The amounts.
	 */
	private static function amounts(array $line): array {
		$quantity  = self::number(value: ($line['quantity'] ?? 1), fallback: 1.0);
		$unitPrice = self::number(value: ($line['unitPrice'] ?? 0), fallback: 0.0);
		$gross     = ($quantity * $unitPrice);
		$discount  = self::discountPercent(line: $line, gross: $gross);
		return [
			'quantity'  => $quantity,
			'unitPrice' => $unitPrice,
			'discount'  => $discount,
			'total'     => round($gross * (1.0 - ($discount / 100.0)), 2),
		];
	}//end amounts()

	/**
	 * The line's discount in percent, between 0 and 100, two decimals: a flat
	 * amount becomes the share of the gross it takes off.
	 *
	 * @param array<string, mixed> $line  The lead product line.
	 * @param float                $gross Quantity times unit price.
	 *
	 * @return float The percentage.
	 */
	private static function discountPercent(array $line, float $gross): float {
		$discount = self::number(value: ($line['discount'] ?? 0), fallback: 0.0);
		if (($line['discountType'] ?? 'percent') === 'amount') {
			$discount = 0.0;
			if ($gross > 0) {
				$discount = (self::number(value: ($line['discount'] ?? 0), fallback: 0.0) / $gross * 100.0);
			}
		}

		return round(max(0.0, min(100.0, $discount)), 2);
	}//end discountPercent()

	/**
	 * The catalogue product a line names (its id, or an expanded product's id or uuid); '' for none.
	 *
	 * @param array<string, mixed> $line The lead product line.
	 *
	 * @return string The product id.
	 */
	private static function productId(array $line): string {
		$product = $line['product'] ?? '';
		if (is_array($product) === true) {
			$product = ($product['id'] ?? ($product['uuid'] ?? ''));
		}

		if (is_string($product) === false) {
			return '';
		}

		return $product;
	}//end productId()

	/**
	 * The line's name and variant SKU when they are non-empty strings, and a
	 * description: the notes, else the name, else 'Product'.
	 *
	 * @param array<string, mixed> $line The lead product line.
	 *
	 * @return array<string, string> The texts.
	 */
	private static function texts(array $line): array {
		$texts = [];
		foreach (['name' => 'name', 'variantSku' => 'variantSku', 'notes' => 'description'] as $from => $to) {
			if (is_string($line[$from] ?? null) === true && $line[$from] !== '') {
				$texts[$to] = $line[$from];
			}
		}

		// A quote line needs a description: the lead line's notes, else its product name.
		$texts['description'] = ($texts['description'] ?? ($texts['name'] ?? 'Product'));
		return $texts;
	}//end texts()

	/**
	 * Whether the lead's lines are on offer for this quote, and how many there are.
	 *
	 * @param string               $quoteId The quote.
	 * @param array<string, mixed> $quote   The quote as the caller read it.
	 *
	 * @return array{available: bool, count: int} The offer.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	public function offer(string $quoteId, array $quote): array {
		$leadId = self::leadOf(quote: $quote);
		if (($quote['status'] ?? 'draft') !== 'draft' || $leadId === '') {
			return ['available' => false, 'count' => 0];
		}

		$count = count($this->rows(schemaKey: 'leadProduct_schema', field: 'lead', id: $leadId));
		if ($count === 0 || count($this->rows(schemaKey: 'salesQuoteLine_schema', field: 'quote', id: $quoteId)) > 0) {
			return ['available' => false, 'count' => $count];
		}

		return ['available' => true, 'count' => $count];
	}//end offer()

	/**
	 * Copy the lead's product lines onto the quote, in the lead's order.
	 *
	 * @param string               $quoteId The quote.
	 * @param array<string, mixed> $quote   The quote as the caller read it.
	 *
	 * @return int How many lines were copied.
	 *
	 * @throws QuoteRefusedException When the offer does not stand (not a draft, no lead, no lead lines, or lines already there).
	 * @throws RuntimeException      When the register was never imported.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	public function copy(string $quoteId, array $quote): int {
		if ($this->offer(quoteId: $quoteId, quote: $quote)['available'] === false) {
			throw new QuoteRefusedException(message: 'Only a draft quote without lines takes its lead\'s products.', status: 409);
		}

		$lines = $this->rows(schemaKey: 'leadProduct_schema', field: 'lead', id: self::leadOf(quote: $quote));
		$order = 0;
		foreach ($lines as $line) {
			$order++;
			$this->objects->saveObject(
				object: self::quoteLine(line: $line, quoteId: $quoteId, sortOrder: $order),
				options: new ObjectSaveOptions(target: $this->target(schemaKey: 'salesQuoteLine_schema'))
			);
		}

		return $order;
	}//end copy()

	/**
	 * The rows of one schema that point at an object, oldest first.
	 *
	 * @param string $schemaKey The app config key of the schema.
	 * @param string $field     The relation field.
	 * @param string $id        The object they point at.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(string $schemaKey, string $field, string $id): array {
		$target = $this->target(schemaKey: $schemaKey);
		$found  = $this->objects->findAll(
			config: ['filters' => ['register' => $target->register, 'schema' => $target->schema, $field => $id], 'limit' => self::LINE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$rows   = array_map(static fn ($row): array => self::dataOf(row: $row), $found);
		usort($rows, static fn (array $a, array $b): int => self::orderKey(row: $a) <=> self::orderKey(row: $b));
		return $rows;
	}//end rows()

	/**
	 * A line's place: its sort order, then when it was made.
	 *
	 * @param array<string, mixed> $row The line.
	 *
	 * @return array{0: int, 1: string} The key to sort on.
	 */
	private static function orderKey(array $row): array {
		return [(int) ($row['sortOrder'] ?? 0), (string) ($row['@self']['created'] ?? '')];
	}//end orderKey()

	/**
	 * Where a schema's objects live.
	 *
	 * @param string $schemaKey The app config key of the schema.
	 *
	 * @return ObjectFindTarget The register and schema.
	 *
	 * @throws RuntimeException When the register was never imported.
	 */
	private function target(string $schemaKey): ObjectFindTarget {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('The pipelinq register is not configured.');
		}

		return new ObjectFindTarget(register: $register, schema: $schema);
	}//end target()

	/**
	 * A number, or the fallback when the value is not one.
	 *
	 * @param mixed $value    The value.
	 * @param float $fallback The fallback.
	 *
	 * @return float The number.
	 */
	private static function number(mixed $value, float $fallback): float {
		if (is_numeric($value) === false) {
			return $fallback;
		}

		return (float) $value;
	}//end number()

	/**
	 * An object's data, whether OpenRegister returned an array or an entity.
	 *
	 * @param mixed $row The object.
	 *
	 * @return array<string, mixed> Its data.
	 */
	private static function dataOf(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		return (array) $row->getObject();
	}//end dataOf()
}//end class
