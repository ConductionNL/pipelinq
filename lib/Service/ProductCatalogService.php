<?php

/**
 * Pipelinq ProductCatalogService.
 *
 * Server-authoritative resolution of POS product catalogue figures: BTW class
 * to tax rate mapping, effective unit price resolution across quantity price
 * tiers and per-variant overrides, variant SKU uniqueness validation, and
 * barcode lookup scoped to this app's own product schema.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-product-catalogue/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ProductCatalogServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Service for POS product catalogue resolution.
 *
 * Every monetary and tax figure a POS or invoicing consumer needs is derived
 * here from the persisted product, never trusted from the client: the BTW class
 * authoritatively governs the tax rate, the effective unit price is resolved
 * from the stored price tiers / variant overrides for a requested quantity, and
 * barcode lookups are constrained to this app's own register + product schema so
 * a caller cannot read arbitrary objects (no IDOR).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the small set of
 *  collaborators (OR container, app config, logger) a catalogue resolver
 *  legitimately needs.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class aggregates the
 *  whole catalogue-resolution concern (BTW mapping + tier resolution + variant
 *  resolution + barcode lookup + OR persistence helpers) as many small,
 *  single-purpose methods; the cohesion is intentional and splitting it would
 *  scatter one concern across several classes without reducing real complexity.
 *
 * @spec openspec/specs/pos-product-catalogue/spec.md
 */
class ProductCatalogService implements ProductCatalogServiceInterface {
	use ResolvesRegister;
	use CastingPayloadToArray;
	use InjectedObjectService;

	/**
	 * Canonical Dutch BTW class to tax-rate mapping.
	 *
	 * @var array<string, int>
	 */
	public const BTW_CLASS_RATES = [
		'high' => 21,
		'low' => 9,
		'zero' => 0,
		'exempt' => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param IL10N                  $l10n          Translates the refusals.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Map a VAT class to its configured tax rate.
	 *
	 * The class is the source of truth for the rate on a POS receipt /
	 * invoice; an unknown or empty class falls back to the standard 21% high
	 * rate so a missing class can never silently drop tax to zero.
	 *
	 * @param string|null $vatClass The BTW class (hoog/laag/nul/vrijgesteld).
	 *
	 * @return int|float The tax rate percentage.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 * @spec openspec/specs/product-catalog/spec.md
	 */
	public function btwClassToRate(?string $vatClass): int|float {
		// The rate per class is a setting (VatRates, pipelinq-forms-review);
		// BTW_CLASS_RATES only names the classes and holds the Dutch defaults.
		$rates = (new VatRates(appConfig: $this->appConfig))->rates();
		$rate = $rates['high'];
		if ($this->isValidBtwClass(vatClass: $vatClass) === true) {
			$rate = $rates[$vatClass];
		}

		// Whole rates stay integers so existing receipts and payloads keep
		// printing `21`, not `21.0`.
		if ($rate === floor($rate)) {
			return (int)$rate;
		}

		return $rate;
	}//end btwClassToRate()

	/**
	 * Whether a value is one of the four valid BTW classes.
	 *
	 * @param string|null $vatClass The BTW class candidate.
	 *
	 * @return bool Whether the class is valid.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	public function isValidBtwClass(?string $vatClass): bool {
		return $vatClass !== null && isset(self::BTW_CLASS_RATES[$vatClass]) === true;
	}//end isValidBtwClass()

	/**
	 * Sort a product's price tiers ascending by minQuantity.
	 *
	 * Defensive: invalid tiers (missing / non-positive minQuantity) are dropped
	 * so a malformed stored tier cannot corrupt resolution.
	 *
	 * @param array<int, mixed> $tiers The raw price tiers (each entry may be malformed).
	 *
	 * @return array<int, array<string, mixed>> The cleaned, sorted tiers.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	public function sortPriceTiers(array $tiers): array {
		$clean = [];
		foreach ($tiers as $tier) {
			if (is_array($tier) === false) {
				continue;
			}

			$minQuantity = (int)($tier['minQuantity'] ?? 0);
			if ($minQuantity < 1) {
				continue;
			}

			$tier['minQuantity'] = $minQuantity;
			$clean[] = $tier;
		}

		usort(
			$clean,
			static fn (array $a, array $b): int => ($a['minQuantity'] <=> $b['minQuantity'])
		);

		return $clean;
	}//end sortPriceTiers()

	/**
	 * Resolve the price tier that applies for a given ordered quantity.
	 *
	 * Selects the tier with the highest minQuantity that is at most the
	 * quantity. Returns null when no tier qualifies (caller falls back to the
	 * base unitPrice).
	 *
	 * @param array<int, array<string, mixed>> $tiers The price tiers.
	 * @param float $quantity The ordered quantity.
	 *
	 * @return array<string, mixed>|null The applicable tier, or null.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	public function resolveTier(array $tiers, float $quantity): ?array {
		$sorted = $this->sortPriceTiers(tiers: $tiers);
		$selected = null;

		foreach ($sorted as $tier) {
			if ($quantity >= (float)$tier['minQuantity']) {
				$selected = $tier;
				continue;
			}

			break;
		}

		return $selected;
	}//end resolveTier()

	/**
	 * Resolve the server-authoritative effective unit price for a product.
	 *
	 * Resolution order:
	 *   1. If a variant SKU is supplied and matches an active variant, its
	 *      unitPrice override (when set) is the base.
	 *   2. Otherwise the product's base unitPrice is the base.
	 *   3. The applicable price tier (if any) overrides the base for the
	 *      requested quantity.
	 *
	 * The returned figure is rounded to cents and never derived from
	 * client-supplied price data.
	 *
	 * With a client, a price list goes first (products-price-lists D3): the
	 * client's own list, else the highest-priority active list for its segment,
	 * else for its country, among lists in the currency and valid today. The
	 * answer then also carries priceListId and priceListTitle, and source is
	 * price-list when a list priced the line. Without a client the answer is
	 * the product's own price, as before.
	 *
	 * @param array<string, mixed>      $product    The product object.
	 * @param float                     $quantity   The ordered quantity (clamped to >= 0).
	 * @param string|null               $variantSku Optional variant SKU.
	 * @param array<string, mixed>|null $client     The client the line is for, read with the caller's rights.
	 * @param string|null               $currency   The quote's currency; EUR when empty.
	 *
	 * @return array<string, mixed> The resolution: unitPrice, source
	 *                              (base|tier|variant|price-list), tierLabel,
	 *                              btwClass, taxRate; with a client also
	 *                              priceListId and priceListTitle.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 */
	#[Override]
	public function resolveEffectivePrice(
		array $product,
		float $quantity,
		?string $variantSku = null,
		?array $client = null,
		?string $currency = null
	): array {
		$line = new QuoteLine(product: $product, quantity: max(0.0, $quantity), variantSku: $variantSku, currency: $currency);
		if ($client !== null) {
			return $this->resolveForClient(line: $line, client: $client);
		}

		return $this->resolveOwnPrice(line: $line);
	}//end resolveEffectivePrice()

	/**
	 * The product's own price: its variant's or base price, a quantity tier
	 * when no variant is asked for, and its VAT.
	 *
	 * @param QuoteLine $line The product, the ordered quantity (at least 0) and the optional variant SKU.
	 *
	 * @return array<string, mixed> The resolution.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	private function resolveOwnPrice(QuoteLine $line): array {
		$product = $line->product;
		$quantity = $line->quantity;
		$variantSku = $line->variantSku;
		$price = $this->variantOrBasePrice(product: $product, variantSku: $variantSku);
		// Quantity tier override (tiers price the line, not the variant).
		if ($variantSku === null) {
			$price = $this->withTier(price: $price, tier: $this->tierFor(product: $product, quantity: $quantity));
		}

		return [
			'unitPrice' => round($price['unitPrice'], 2),
			'source' => $price['source'],
			'tierLabel' => $price['tierLabel'],
			'quantity' => $quantity,
			...$this->vatOf(product: $product),
		];
	}//end resolveOwnPrice()

	/**
	 * The price for a client: a price list's when one prices the product,
	 * else the product's own price, with the list it came from.
	 *
	 * @param QuoteLine            $line   The product, the ordered quantity (at least 0), the optional variant SKU and the quote's currency.
	 * @param array<string, mixed> $client The client.
	 *
	 * @return array<string, mixed> The resolution.
	 *
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 */
	private function resolveForClient(QuoteLine $line, array $client): array {
		$match = (new PriceListResolver())->select(
			source: ['lists' => $this->fetchPriceLists(), 'client' => $client],
			line: self::priceListLine(line: $line)
		);

		if ($match === null) {
			return [
				...$this->resolveOwnPrice(line: $line),
				'priceListId' => null,
				'priceListTitle' => '',
			];
		}

		return $this->priceListAnswer(line: $line, match: $match);
	}//end resolveForClient()

	/**
	 * A quote line as the price list resolver matches it, on today's date.
	 *
	 * @param QuoteLine $line The product, the ordered quantity, the optional variant SKU and the quote's currency.
	 *
	 * @return PriceListLine The line to match.
	 */
	private static function priceListLine(QuoteLine $line): PriceListLine {
		$product = $line->product;
		return new PriceListLine(
			productId: (string)($product['id'] ?? ($product['@self']['id'] ?? ($product['uuid'] ?? ''))),
			sku: trim((string)$line->variantSku),
			quantity: $line->quantity,
			currency: self::currencyCode(currency: $line->currency),
			day: new DateTimeImmutable('today')
		);
	}//end priceListLine()

	/**
	 * A quote's currency as compared: trimmed, upper case, EUR when empty.
	 *
	 * @param string|null $currency The quote's currency.
	 *
	 * @return string The currency code.
	 */
	private static function currencyCode(?string $currency): string {
		$code = strtoupper(trim((string)$currency));
		if ($code === '') {
			return 'EUR';
		}

		return $code;
	}//end currencyCode()

	/**
	 * The resolution for a line a price list prices.
	 *
	 * @param QuoteLine            $line  The product, the ordered quantity (at least 0) and the optional variant SKU.
	 * @param array<string, mixed> $match The list's price, id and title.
	 *
	 * @return array<string, mixed> The resolution.
	 *
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 */
	private function priceListAnswer(QuoteLine $line, array $match): array {
		$product = $line->product;
		$variantSku = $line->variantSku;
		if ($variantSku !== null && $variantSku !== '') {
			// The variant must still exist and be active, as without a list.
			$this->resolveVariantPrice(product: $product, sku: $variantSku, basePrice: 0.0);
		}

		return [
			'unitPrice' => $match['unitPrice'],
			'source' => 'price-list',
			'tierLabel' => '',
			'quantity' => $line->quantity,
			...$this->vatOf(product: $product),
			'priceListId' => $match['priceListId'],
			'priceListTitle' => $match['priceListTitle'],
		];
	}//end priceListAnswer()

	/**
	 * Every price list in this app's register; none when the schema is not set up or the read fails.
	 *
	 * @return array<int, array<string, mixed>> The lists.
	 *
	 * @spec openspec/changes/products-price-lists/specs/product-price-lists/spec.md#requirement-a-quote-line-is-priced-from-the-matching-list-req-ppl-002
	 */
	private function fetchPriceLists(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'priceList_schema', '');
		if ($register === '' || $schema === '') {
			return [];
		}

		$lists = [];
		foreach ($this->findPriceListObjects(register: $register, schema: $schema) as $result) {
			$lists[] = $this->toArray(object: $result);
		}

		return $lists;
	}//end fetchPriceLists()

	/**
	 * Find the price list objects; a failed read gives none.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The price list schema id.
	 *
	 * @return iterable<mixed> The price list objects.
	 */
	private function findPriceListObjects(string $register, string $schema): iterable {
		try {
			return ($this->getObjectService()->findAll(
				config: [
					'filters' => [
						'register' => $register,
						'schema' => $schema,
					],
				]
			) ?? []);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: failed to fetch price lists', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end findPriceListObjects()

	/**
	 * The product's base price, or the requested variant's (validated, and
	 * its own price when it has one).
	 *
	 * @param array<string, mixed> $product    The product object.
	 * @param string|null          $variantSku Optional variant SKU.
	 *
	 * @return array{unitPrice: float, source: string, tierLabel: string}
	 *
	 * @throws OCSNotFoundException If the variant does not exist.
	 * @throws OCSBadRequestException If the variant is inactive.
	 */
	private function variantOrBasePrice(array $product, ?string $variantSku): array {
		$basePrice = max(0.0, (float)($product['unitPrice'] ?? 0));
		$source = 'base';
		if ($variantSku !== null && $variantSku !== '') {
			[$basePrice, $source] = $this->resolveVariantPrice(product: $product, sku: $variantSku, basePrice: $basePrice);
		}

		return ['unitPrice' => $basePrice, 'source' => $source, 'tierLabel' => ''];
	}//end variantOrBasePrice()

	/**
	 * The price tier that applies to the quantity; null without tiers or
	 * when none qualifies.
	 *
	 * @param array<string, mixed> $product  The product object.
	 * @param float                $quantity The ordered quantity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function tierFor(array $product, float $quantity): ?array {
		$tiers = (array)($product['priceTiers'] ?? []);
		if (count($tiers) === 0) {
			return null;
		}

		return $this->resolveTier(tiers: $tiers, quantity: $quantity);
	}//end tierFor()

	/**
	 * The price with the tier's price and label; unchanged without a tier.
	 *
	 * @param array{unitPrice: float, source: string, tierLabel: string} $price The price so far.
	 * @param array<string, mixed>|null                                  $tier  The tier.
	 *
	 * @return array{unitPrice: float, source: string, tierLabel: string}
	 */
	private function withTier(array $price, ?array $tier): array {
		if ($tier === null) {
			return $price;
		}

		return [
			'unitPrice' => max(0.0, (float)($tier['unitPrice'] ?? $price['unitPrice'])),
			'source' => 'tier',
			'tierLabel' => (string)($tier['label'] ?? ''),
		];
	}//end withTier()

	/**
	 * The product's VAT class and its tax rate (an empty class reads as none).
	 *
	 * @param array<string, mixed> $product The product object.
	 *
	 * @return array{vatClass: string, taxRate: int|float}
	 */
	private function vatOf(array $product): array {
		$vatClass = (string)($product['vatClass'] ?? '');
		$vatClassOrNull = $vatClass;
		if ($vatClass === '') {
			$vatClassOrNull = null;
		}

		return ['vatClass' => $vatClass, 'taxRate' => $this->btwClassToRate(vatClass: $vatClassOrNull)];
	}//end vatOf()

	/**
	 * Resolve the base price + source for a requested variant.
	 *
	 * Validates that the variant exists and is active, then returns its price
	 * override when set (otherwise the product base price is kept).
	 *
	 * @param array<string, mixed> $product The product object.
	 * @param string $sku The requested variant SKU.
	 * @param float $basePrice The product base price (fallback).
	 *
	 * @return array{0: float, 1: string} The [basePrice, source] tuple.
	 *
	 * @throws OCSNotFoundException If the variant does not exist.
	 * @throws OCSBadRequestException If the variant is inactive.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	private function resolveVariantPrice(array $product, string $sku, float $basePrice): array {
		$variant = $this->findVariant(product: $product, sku: $sku);
		if ($variant === null) {
			throw new OCSNotFoundException($this->l10n->t('Variant not found.'));
		}

		if (($variant['status'] ?? 'active') === 'inactive') {
			throw new OCSBadRequestException($this->l10n->t('The variant is not available.'));
		}

		if (isset($variant['unitPrice']) === true) {
			return [max(0.0, (float)$variant['unitPrice']), 'variant'];
		}

		return [$basePrice, 'base'];
	}//end resolveVariantPrice()

	/**
	 * Find a variant on a product by its SKU.
	 *
	 * @param array<string, mixed> $product The product object.
	 * @param string $sku The variant SKU.
	 *
	 * @return array<string, mixed>|null The variant, or null when not present.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	public function findVariant(array $product, string $sku): ?array {
		foreach (((array)($product['variants'] ?? [])) as $variant) {
			if (is_array($variant) === true && (string)($variant['sku'] ?? '') === $sku) {
				return $variant;
			}
		}

		return null;
	}//end findVariant()

	/**
	 * Validate that all variant SKUs on a product are unique and non-empty.
	 *
	 * @param array<int, array<string, mixed>> $variants The variants to check.
	 *
	 * @return bool Whether every variant SKU is present and unique.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	public function variantSkusUnique(array $variants): bool {
		$seen = [];
		foreach ($variants as $variant) {
			$sku = trim((string)(($variant['sku'] ?? '')));
			if ($sku === '' || isset($seen[$sku]) === true) {
				return false;
			}

			$seen[$sku] = true;
		}

		return true;
	}//end variantSkusUnique()

	/**
	 * Maximum accepted barcode length.
	 *
	 * Scanned barcodes are untrusted input. The longest mainstream linear
	 * symbology (GS1-128) tops out well under this bound, so anything longer is
	 * rejected before it can be used in a lookup. EAN-13 / UPC-A (V1 scope) are
	 * 8-14 digits.
	 *
	 * @var int
	 */
	public const BARCODE_MAX_LENGTH = 64;

	/**
	 * Whether a scanned string is a syntactically acceptable barcode.
	 *
	 * The scanned value is untrusted client input. A barcode is accepted only
	 * when it is non-empty after trimming, no longer than BARCODE_MAX_LENGTH,
	 * and contains nothing but the characters real linear symbologies emit
	 * (digits, uppercase letters, space, hyphen, dot). This blocks control
	 * characters and any payload that could be abused downstream while remaining
	 * permissive enough for EAN/UPC/Code-128 alphanumerics.
	 *
	 * @param string $barcode The trimmed barcode candidate.
	 *
	 * @return bool Whether the candidate is an acceptable barcode.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	public function isValidBarcode(string $barcode): bool {
		if ($barcode === '' || strlen($barcode) > self::BARCODE_MAX_LENGTH) {
			return false;
		}

		return preg_match('/^[A-Za-z0-9 .-]+$/', $barcode) === 1;
	}//end isValidBarcode()

	/**
	 * Match a scanned barcode against a set of products and their variants.
	 *
	 * Pure resolution logic (no I/O), unit-testable in isolation. A direct
	 * product-level barcode match takes priority and short-circuits before any
	 * variant scan. When no product-level barcode matches, each product's
	 * variants are scanned; only ACTIVE variants are eligible so a discontinued
	 * variant can never be sold via a scan. The matched variant's zero-based
	 * index within `variants` is returned so the caller can address it without
	 * re-searching.
	 *
	 * @param array<int, array<string, mixed>> $products The candidate products.
	 * @param string $barcode The (already validated) barcode.
	 *
	 * @return array{product: array<string, mixed>, variantIndex: int|null}|null
	 *                                                                           The match, or null when nothing matches.
	 *
	 * @throws AmbiguousBarcodeException When more than one product carries the barcode itself.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	public function matchProductByBarcode(array $products, string $barcode): ?array {
		$direct = $this->directMatches(products: $products, barcode: $barcode);
		if (count($direct) > 1) {
			throw new AmbiguousBarcodeException(barcode: $barcode, products: $direct);
		}

		if (count($direct) === 1) {
			return ['product' => $direct[0], 'variantIndex' => null];
		}

		return $this->firstVariantMatch(products: $products, barcode: $barcode);
	}//end matchProductByBarcode()

	/**
	 * The products whose own barcode equals the scanned value.
	 *
	 * @param array<int, array<string, mixed>> $products The candidate products.
	 * @param string $barcode The (already validated) barcode.
	 *
	 * @return array<int, array<string, mixed>> The products that carry the barcode themselves.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	private function directMatches(array $products, string $barcode): array {
		$direct = [];
		foreach ($products as $product) {
			if (is_array($product) === true && (string)($product['barcode'] ?? '') === $barcode) {
				$direct[] = $product;
			}
		}

		return $direct;
	}//end directMatches()

	/**
	 * The first product with an active variant carrying the barcode, with the variant resolved.
	 *
	 * @param array<int, array<string, mixed>> $products The candidate products.
	 * @param string $barcode The (already validated) barcode.
	 *
	 * @return array{product: array<string, mixed>, variantIndex: int|null}|null The match, or null.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	private function firstVariantMatch(array $products, string $barcode): ?array {
		foreach ($products as $product) {
			$match = $this->variantMatch(product: $product, barcode: $barcode);
			if ($match !== null) {
				return $match;
			}
		}

		return null;
	}//end firstVariantMatch()

	/**
	 * The match for a product whose active variant carries the barcode, with
	 * the variant's sku and index stamped on the product; null when none does.
	 *
	 * @param array<string, mixed> $product The product to scan.
	 * @param string               $barcode The (already validated) barcode.
	 *
	 * @return array{product: array<string, mixed>, variantIndex: int}|null
	 */
	private function variantMatch(array $product, string $barcode): ?array {
		$variantIndex = $this->matchActiveVariantIndex(product: $product, barcode: $barcode);
		if ($variantIndex === null) {
			return null;
		}

		$variant = ((array)($product['variants'] ?? []))[$variantIndex];
		$product['matchedVariantSku'] = (string)($variant['sku'] ?? '');
		$product['matchedVariantIndex'] = $variantIndex;
		return ['product' => $product, 'variantIndex' => $variantIndex];
	}//end variantMatch()

	/**
	 * Find the index of the active variant whose barcode equals the scanned
	 * value, or null when none matches.
	 *
	 * Inactive variants are skipped so a discontinued variant can never be sold
	 * via a scan (REQ-PBS-005).
	 *
	 * @param array<string, mixed> $product The product to scan.
	 * @param string $barcode The (already validated) barcode.
	 *
	 * @return int|null The zero-based variant index, or null.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	private function matchActiveVariantIndex(array $product, string $barcode): ?int {
		$index = 0;
		foreach (((array)($product['variants'] ?? [])) as $variant) {
			if (is_array($variant) === true
				&& ($variant['status'] ?? 'active') !== 'inactive'
				&& (string)($variant['barcode'] ?? '') === $barcode
			) {
				return $index;
			}

			$index++;
		}

		return null;
	}//end matchActiveVariantIndex()

	/**
	 * Look up a product by barcode within this app's product schema.
	 *
	 * The barcode is matched against the product's own barcode and against each
	 * ACTIVE variant barcode. A direct product-level match takes priority over
	 * any variant match. The query is constrained to this app's configured
	 * register + product schema, so a caller can never reach objects outside the
	 * catalogue (no IDOR). The scanned value is untrusted and is validated for
	 * length + charset before it is used. Returns null when no product matches.
	 *
	 * When a variant matches, the returned product carries a resolved
	 * `matchedVariantSku` and a zero-based `matchedVariantIndex`.
	 *
	 * @param string $barcode The scanned barcode.
	 *
	 * @return array<string, mixed>|null The matching product, or null.
	 *
	 * @throws OCSBadRequestException If the barcode is empty or malformed.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 * @spec openspec/specs/pos-barcode-scan/spec.md
	 */
	#[Override]
	public function lookupByBarcode(string $barcode): ?array {
		$barcode = trim($barcode);
		if ($barcode === '') {
			throw new OCSBadRequestException($this->l10n->t('Enter a barcode.'));
		}

		if ($this->isValidBarcode(barcode: $barcode) === false) {
			throw new OCSBadRequestException($this->l10n->t('The barcode is not valid.'));
		}

		[$register, $schema] = $this->config();

		$products = $this->fetchProducts(register: $register, schema: $schema);

		$match = $this->matchProductByBarcode(products: $products, barcode: $barcode);
		if ($match === null) {
			return null;
		}

		return $match['product'];
	}//end lookupByBarcode()

	/**
	 * Fetch all products from this app's register + product schema.
	 *
	 * @param string $register The register id.
	 * @param string $schema The product schema id.
	 *
	 * @return array<int, array<string, mixed>> The product objects.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	private function fetchProducts(string $register, string $schema): array {
		try {
			$results = $this->getObjectService()->findAll(
				config: [
					'filters' => [
						'register' => $register,
						'schema' => $schema,
					],
				]
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: failed to fetch products for barcode lookup', ['exception' => $e->getMessage()]);
			return [];
		}

		$products = [];
		foreach (($results ?? []) as $result) {
			$products[] = $this->toArray(object: $result);
		}

		return $products;
	}//end fetchProducts()

	/**
	 * Resolve the register + product schema into their stored IDs.
	 *
	 * @return array{0: string, 1: string} The [register, schema] IDs.
	 *
	 * @throws OCSNotFoundException If the register or schema is not configured.
	 *
	 * @spec openspec/specs/pos-product-catalogue/spec.md
	 */
	private function config(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'product_schema', '');

		if ($register === '' || $schema === '') {
			throw new OCSNotFoundException($this->l10n->t('The product register or schema is not configured.'));
		}

		return [$register, $schema];
	}//end config()
}//end class
