<?php

/**
 * Pipelinq QuoteContract.
 *
 * A quote the client accepted is the contract (Ruben, 23 Dec 2026): no separate
 * contract document is drawn up. This makes the salesContract from the quote and
 * its lines once, and records the contract on the quote so a second accept or a
 * replayed event does not make another.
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

use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\StoredObjectData;
use OCA\Pipelinq\Util\StoredReference;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Makes the contract an accepted quote is.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
class QuoteContract {
	use StoredObjectData;
	use StoredReference;

	/**
	 * How many lines are read from the quote at most.
	 *
	 * @var int
	 */
	private const LINE_LIMIT = 500;

	/**
	 * How many months a strip card stays valid from the day it is signed.
	 *
	 * @var int
	 */
	public const STRIP_CARD_MONTHS = 12;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objects   OpenRegister's object service.
	 * @param IAppConfig             $appConfig App config, source of the register and schema ids.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether the quote still has to become a contract: accepted, and no contract yet.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when a contract is to be made.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function due(array $quote): bool {
		return ($quote['status'] ?? '') === 'accepted' && self::reference(value: $quote['contract'] ?? '') === '';
	}//end due()

	/**
	 * The contract's data, from the quote and its lines.
	 *
	 * @param string                           $quoteId The quote's id.
	 * @param array<string, mixed>             $quote   The quote.
	 * @param array<int, array<string, mixed>> $lines   The quote's lines.
	 * @param DateTimeImmutable                $today   The day the quote is accepted, when no acceptedAt is stored.
	 *
	 * @return array<string, mixed> The contract.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function contractFrom(string $quoteId, array $quote, array $lines, DateTimeImmutable $today): array {
		$kind     = (string) ($quote['quoteKind'] ?? '');
		$signedAt = self::signedAt(quote: $quote, today: $today);
		$sums     = self::sums(lines: $lines);

		$title = trim((string) ($quote['title'] ?? ''));
		if ($title === '') {
			$title = 'Contract';
		}

		$number = trim((string) ($quote['number'] ?? ''));
		if ($number !== '') {
			$title .= ' ('.$number.')';
		}

		$contract = [
			'title'            => $title,
			'status'           => 'active',
			'startDate'        => $signedAt->format('Y-m-d'),
			'signedAt'         => $signedAt->format(DATE_ATOM),
			'currency'         => (string) ($quote['currency'] ?? 'EUR'),
			'billingInterval'  => self::interval(kind: $kind, monthly: $sums['monthly']),
			'valuePerInterval' => $sums['monthly'],
			'value'            => $sums['monthly'],
			'oneOffValue'      => $sums['oneOff'],
			'lineItems'        => self::lineItems(lines: $lines),
			'sourceQuoteRef'   => $quoteId,
		];

		if (in_array($kind, ['hosting', 'build', 'stripCard'], true) === true) {
			$contract['quoteKind'] = $kind;
		}

		if ($kind === 'stripCard') {
			$contract['hoursBought'] = $sums['hours'];
			$contract['endDate']     = $signedAt->modify('+'.self::STRIP_CARD_MONTHS.' months')->format('Y-m-d');
		}

		$signer = trim((string) ($quote['acceptedName'] ?? $quote['signedBy'] ?? ''));
		if ($signer !== '') {
			$contract['signedBy'] = $signer;
		}

		$references = [
			'client'      => 'clientRef',
			'contact'     => 'contactRef',
			'lead'        => 'sourceLeadRef',
			'slaPolicy'   => 'slaPolicyRef',
			'environment' => 'environment',
		];
		foreach ($references as $from => $to) {
			$value = self::reference(value: $quote[$from] ?? '');
			if ($value !== '') {
				$contract[$to] = $value;
			}
		}

		return $contract;
	}//end contractFrom()

	/**
	 * When the quote was signed: its acceptedAt or signedAt, else today.
	 *
	 * @param array<string, mixed> $quote The quote.
	 * @param DateTimeImmutable    $today Today.
	 *
	 * @return DateTimeImmutable The moment of signing.
	 */
	private static function signedAt(array $quote, DateTimeImmutable $today): DateTimeImmutable {
		foreach (['acceptedAt', 'signedAt'] as $field) {
			$value = (string) ($quote[$field] ?? '');
			if ($value === '') {
				continue;
			}

			try {
				return new DateTimeImmutable($value);
			} catch (Exception) {
				continue;
			}
		}//end foreach

		return $today;
	}//end signedAt()

	/**
	 * The quote's sums per billing kind: monthly, once, and the hours of a bundle.
	 *
	 * A catalogue or own line counts as billed once: before quote kinds existed
	 * every quote was a single amount.
	 *
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array{monthly: float, oneOff: float, hours: float} The sums.
	 */
	private static function sums(array $lines): array {
		$sums = ['monthly' => 0.0, 'oneOff' => 0.0, 'hours' => 0.0];
		foreach ($lines as $line) {
			$total = self::lineTotal(line: $line);
			$kind  = (string) ($line['kind'] ?? '');
			if ($kind === 'recurringMonthly') {
				$sums['monthly'] += $total;
				continue;
			}

			if ($kind === 'hoursBundle') {
				$sums['hours'] += self::number(value: $line['quantity'] ?? 0);
			}

			$sums['oneOff'] += $total;
		}

		return array_map(static fn (float $sum): float => round($sum, 2), $sums);
	}//end sums()

	/**
	 * A line's total: its stored total, else quantity times unit price.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return float The total.
	 */
	private static function lineTotal(array $line): float {
		if (is_numeric($line['total'] ?? null) === true) {
			return (float) $line['total'];
		}

		return self::number(value: $line['quantity'] ?? 1) * self::number(value: $line['unitPrice'] ?? 0);
	}//end lineTotal()

	/**
	 * A number, or 0.
	 *
	 * @param mixed $value The value.
	 *
	 * @return float The number.
	 */
	private static function number(mixed $value): float {
		if (is_numeric($value) === true) {
			return (float) $value;
		}

		return 0.0;
	}//end number()

	/**
	 * The billing interval: monthly when anything recurs, else once.
	 *
	 * @param string $kind    The quote kind.
	 * @param float  $monthly The monthly sum.
	 *
	 * @return string The interval.
	 */
	private static function interval(string $kind, float $monthly): string {
		if ($kind === 'hosting' || $monthly > 0.0) {
			return 'monthly';
		}

		return 'one-off';
	}//end interval()

	/**
	 * The contract's line items, one per quote line.
	 *
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array<int, array<string, mixed>> The line items.
	 */
	private static function lineItems(array $lines): array {
		$items = [];
		foreach ($lines as $line) {
			$description = trim((string) ($line['name'] ?? ''));
			if ($description === '') {
				$description = trim((string) ($line['description'] ?? ''));
			}

			$item = [
				'description' => $description,
				'quantity'    => self::number(value: $line['quantity'] ?? 1),
				'unitValue'   => self::number(value: $line['unitPrice'] ?? 0),
			];
			$product = self::reference(value: $line['product'] ?? '');
			if ($product !== '') {
				$item['productRef'] = $product;
			}

			$items[] = $item;
		}

		return $items;
	}//end lineItems()

	/**
	 * Make the contract and record it on the quote.
	 *
	 * @param string               $quoteId The quote's id.
	 * @param array<string, mixed> $quote   The accepted quote.
	 *
	 * @return string The contract's id.
	 *
	 * @throws RuntimeException When the register was never imported or a save fails.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public function make(string $quoteId, array $quote): string {
		$register   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$quoteType  = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		$lineSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', '');
		$contracts  = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contract_schema', '');
		if ($register === '' || $quoteType === '' || $lineSchema === '' || $contracts === '') {
			throw new RuntimeException('The pipelinq register is not configured.');
		}

		$found = $this->objects->findAll(
			config: ['filters' => ['register' => $register, 'schema' => $lineSchema, 'quote' => $quoteId], 'limit' => self::LINE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$lines = array_map(static fn ($row): array => self::dataOf(row: $row), $found);
		usort($lines, static fn (array $a, array $b): int => ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0)));

		$contract = self::contractFrom(quoteId: $quoteId, quote: $quote, lines: $lines, today: new DateTimeImmutable());
		$saved    = self::dataOf(
			row: $this->objects->saveObject(
				object: $contract,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $contracts))
			)
		);
		$id       = (string) ($saved['id'] ?? '');
		if ($id === '') {
			throw new RuntimeException('The contract was not stored.');
		}

		unset($quote['@self'], $quote['_self']);
		$quote['contract'] = $id;
		$this->objects->saveObject(
			object: $quote,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $quoteType), uuid: $quoteId)
		);

		return $id;
	}//end make()
}//end class
