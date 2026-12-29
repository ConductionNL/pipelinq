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
use OCA\Pipelinq\Util\StoredReference;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Makes the contract an accepted quote is.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
class QuoteContract {
	use QuoteLineAmounts;
	use QuoteLinesRead;
	use StoredReference;

	/**
	 * How many months a strip card stays valid from the day it is signed.
	 *
	 * @var int
	 */
	public const STRIP_CARD_MONTHS = 12;

	/**
	 * The quote field each contract reference is copied from.
	 *
	 * @var array<string, string>
	 */
	private const REFERENCES = [
		'client'      => 'clientRef',
		'contact'     => 'contactRef',
		'lead'        => 'sourceLeadRef',
		'slaPolicy'   => 'slaPolicyRef',
		'environment' => 'environment',
	];

	/**
	 * The app-config keys of the schemas a contract is made with.
	 *
	 * @var array<string, string>
	 */
	private const SCHEMA_KEYS = [
		'register' => 'register',
		'quote'    => 'salesQuote_schema',
		'line'     => 'salesQuoteLine_schema',
		'contract' => 'contract_schema',
	];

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
	 * The contract's data, from the quote (with its `id`) and its lines.
	 *
	 * @param array<string, mixed>             $quote The quote, `id` included.
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array<string, mixed> The contract.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 */
	public static function contractFrom(array $quote, array $lines): array {
		return array_merge(
			self::head(quote: $quote),
			self::values(lines: $lines, kind: (string) ($quote['quoteKind'] ?? '')),
			self::kindFields(quote: $quote, lines: $lines),
			self::references(quote: $quote)
		);
	}//end contractFrom()

	/**
	 * The contract's title, state, dates, signer and quote.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return array<string, mixed> Those fields.
	 */
	private static function head(array $quote): array {
		$signedAt = self::signedAt(quote: $quote);
		return [
			'title'          => self::title(quote: $quote),
			'status'         => 'active',
			'startDate'      => $signedAt->format('Y-m-d'),
			'signedAt'       => $signedAt->format(DATE_ATOM),
			'currency'       => (string) ($quote['currency'] ?? 'EUR'),
			'sourceQuoteRef' => (string) ($quote['id'] ?? ''),
		] + self::signer(quote: $quote);
	}//end head()

	/**
	 * Who signed: the name given at acceptance, else filinq's signer.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return array<string, string> signedBy, or nothing.
	 */
	private static function signer(array $quote): array {
		$signer = trim((string) ($quote['acceptedName'] ?? $quote['signedBy'] ?? ''));
		if ($signer === '') {
			return [];
		}

		return ['signedBy' => $signer];
	}//end signer()

	/**
	 * The contract's title: the quote's title and number.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The title.
	 */
	private static function title(array $quote): string {
		$title = trim((string) ($quote['title'] ?? ''));
		if ($title === '') {
			$title = 'Contract';
		}

		$number = trim((string) ($quote['number'] ?? ''));
		if ($number !== '') {
			$title .= ' ('.$number.')';
		}

		return $title;
	}//end title()

	/**
	 * The contract's amounts, interval and line items.
	 *
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 * @param string                           $kind  The quote kind.
	 *
	 * @return array<string, mixed> Those fields.
	 */
	private static function values(array $lines, string $kind): array {
		$sums     = self::sums(lines: $lines);
		$interval = 'one-off';
		if ($kind === 'hosting' || $sums['monthly'] > 0.0) {
			$interval = 'monthly';
		}

		return [
			'billingInterval'  => $interval,
			'valuePerInterval' => $sums['monthly'],
			'value'            => $sums['monthly'],
			'oneOffValue'      => $sums['oneOff'],
			'lineItems'        => array_map(static fn (array $line): array => self::lineItem(line: $line), $lines),
		];
	}//end values()

	/**
	 * The quote kind and, for a strip card, its hours and end date.
	 *
	 * @param array<string, mixed>             $quote The quote.
	 * @param array<int, array<string, mixed>> $lines The quote's lines.
	 *
	 * @return array<string, mixed> Those fields.
	 */
	private static function kindFields(array $quote, array $lines): array {
		$kind = (string) ($quote['quoteKind'] ?? '');
		if (in_array($kind, ['hosting', 'build', 'stripCard'], true) === false) {
			return [];
		}

		if ($kind !== 'stripCard') {
			return ['quoteKind' => $kind];
		}

		$end = self::signedAt(quote: $quote)->modify('+'.self::STRIP_CARD_MONTHS.' months');
		$hours = self::sums(lines: $lines)['hours'];
		return ['quoteKind' => $kind, 'hoursBought' => $hours, 'endDate' => $end->format('Y-m-d')];
	}//end kindFields()

	/**
	 * The client, contact, lead, SLA and environment the quote names.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return array<string, string> The references.
	 */
	private static function references(array $quote): array {
		$references = [];
		foreach (self::REFERENCES as $from => $to) {
			$value = self::reference(value: $quote[$from] ?? '');
			if ($value !== '') {
				$references[$to] = $value;
			}
		}

		return $references;
	}//end references()

	/**
	 * When the quote was signed: its acceptedAt or signedAt, else today.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return DateTimeImmutable The moment of signing.
	 */
	private static function signedAt(array $quote): DateTimeImmutable {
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
		}

		return new DateTimeImmutable('today');
	}//end signedAt()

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
		$ids   = $this->schemaIds();
		$lines = $this->linesOfQuote(lineTarget: ['register' => $ids['register'], 'schema' => $ids['line']], quoteId: $quoteId);
		$id    = $this->createContract(
			target: new ObjectFindTarget(register: $ids['register'], schema: $ids['contract']),
			contract: self::contractFrom(quote: ['id' => $quoteId] + $quote, lines: $lines)
		);

		unset($quote['@self'], $quote['_self']);
		$quote['contract'] = $id;
		$this->objects->saveObject(
			object: $quote,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $ids['register'], schema: $ids['quote']), uuid: $quoteId)
		);

		return $id;
	}//end make()

	/**
	 * The register and schema ids, by SCHEMA_KEYS name.
	 *
	 * @return array<string, string> The ids.
	 *
	 * @throws RuntimeException When one of them is not configured.
	 */
	private function schemaIds(): array {
		$ids = [];
		foreach (self::SCHEMA_KEYS as $name => $key) {
			$ids[$name] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
			if ($ids[$name] === '') {
				throw new RuntimeException('The pipelinq register is not configured.');
			}
		}

		return $ids;
	}//end schemaIds()

	/**
	 * Save a new contract and return its id.
	 *
	 * @param ObjectFindTarget     $target   The register and contract schema.
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return string The contract's id.
	 *
	 * @throws RuntimeException When the save returns no id.
	 */
	private function createContract(ObjectFindTarget $target, array $contract): string {
		$saved = self::dataOf(row: $this->objects->saveObject(object: $contract, options: new ObjectSaveOptions(target: $target)));
		$id    = (string) ($saved['id'] ?? '');
		if ($id === '') {
			throw new RuntimeException('The contract was not stored.');
		}

		return $id;
	}//end createContract()
}//end class
