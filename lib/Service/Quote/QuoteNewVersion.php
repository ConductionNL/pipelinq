<?php

/**
 * Pipelinq QuoteNewVersion
 *
 * Makes the next version of a quote: a new draft with the same lead, client,
 * contact and lines, one version higher and with a number of its own.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\StoredObjectData;
use OCP\IAppConfig;
use RuntimeException;

/**
 * The next version of a quote ("Nieuwe versie").
 *
 * Only what the quote is about is carried over: the lead, client, contact,
 * title, terms and lines. Dates, acceptance, signing and totals start empty;
 * the number comes from QuoteNumberCreatingListener and the totals from the
 * line roll-up as the lines are stored.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteNewVersion {
	use StoredObjectData;

	/**
	 * The quote fields a new version takes over.
	 *
	 * @var string[]
	 */
	public const QUOTE_FIELDS = ['lead', 'client', 'contact', 'title', 'assignee', 'currency', 'notes', 'paymentTerm', 'vatRate'];

	/**
	 * The line fields a copied line takes over.
	 *
	 * @var string[]
	 */
	public const LINE_FIELDS = [
		'kind', 'product', 'variantSku', 'name', 'description', 'note',
		'quantity', 'unitPrice', 'discount', 'total', 'sortOrder',
	];

	/**
	 * How many lines are read from the original quote at most.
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
	 * Whether a quote may get a new version: a draft is edited in place instead.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when a new version can be made.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public static function allowed(array $quote): bool {
		$status = (string) ($quote['status'] ?? 'draft');
		return $status !== '' && $status !== 'draft';
	}//end allowed()

	/**
	 * The new version's data, from the original quote.
	 *
	 * @param array<string, mixed> $quote The original quote.
	 *
	 * @return array<string, mixed> The new draft.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public static function versionFrom(array $quote): array {
		$next = [];
		foreach (self::QUOTE_FIELDS as $field) {
			if (array_key_exists($field, $quote) === true && $quote[$field] !== null && $quote[$field] !== '') {
				$next[$field] = $quote[$field];
			}
		}

		$next['version'] = (self::versionOf(quote: $quote) + 1);
		$next['status']  = 'draft';
		return $next;
	}//end versionFrom()

	/**
	 * The quote's version number; 1 when it has none or one below 1.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return int
	 */
	private static function versionOf(array $quote): int {
		$version = $quote['version'] ?? 1;
		if (is_numeric($version) === false || (int) $version < 1) {
			return 1;
		}

		return (int) $version;
	}//end versionOf()

	/**
	 * A line's copy for the new version.
	 *
	 * @param array<string, mixed> $line    The original line.
	 * @param string               $quoteId The new version's id.
	 *
	 * @return array<string, mixed> The copied line.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public static function lineCopy(array $line, string $quoteId): array {
		$copy = [];
		foreach (self::LINE_FIELDS as $field) {
			if (array_key_exists($field, $line) === true && $line[$field] !== null) {
				$copy[$field] = $line[$field];
			}
		}

		$copy['quote'] = $quoteId;
		return $copy;
	}//end lineCopy()

	/**
	 * Make the new version and copy the lines onto it.
	 *
	 * @param string               $quoteId The original quote's id.
	 * @param array<string, mixed> $quote   The original quote as the caller read it.
	 *
	 * @return array{id: string, number: string, version: int, lines: int} The new version.
	 *
	 * @throws RuntimeException When the register was never imported or the save fails.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 */
	public function create(string $quoteId, array $quote): array {
		$config = $this->registerConfig();
		$saved  = $this->saveVersion(config: $config, quote: $quote);
		$data   = self::dataOf(row: $saved);
		$newId  = (string) ($data['id'] ?? $saved->getUuid());
		$copied = $this->copyLines(config: $config, ids: ['from' => $quoteId, 'to' => $newId]);

		return [
			'id'      => $newId,
			'number'  => (string) ($data['number'] ?? ''),
			'version' => (int) ($data['version'] ?? self::versionFrom(quote: $quote)['version']),
			'lines'   => $copied,
		];
	}//end create()

	/**
	 * The register and the quote and line schemas, refused when one is not configured.
	 *
	 * @return array{register: string, quote: string, line: string} The ids.
	 *
	 * @throws RuntimeException When the register was never imported.
	 */
	private function registerConfig(): array {
		$config = [
			'register' => $this->registerResolver->resolve(),
			'quote'    => $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', ''),
			'line'     => $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', ''),
		];
		if (in_array('', $config, true) === true) {
			throw new RuntimeException('The pipelinq register is not configured.');
		}

		return $config;
	}//end registerConfig()

	/**
	 * Save the next version of the quote.
	 *
	 * @param array{register: string, quote: string, line: string} $config The ids.
	 * @param array<string, mixed>                                 $quote  The original quote.
	 *
	 * @return mixed The saved object.
	 */
	private function saveVersion(array $config, array $quote): mixed {
		return $this->objects->saveObject(
			object: self::versionFrom(quote: $quote),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $config['register'], schema: $config['quote']))
		);
	}//end saveVersion()

	/**
	 * Copy the original's lines, in their order, onto the new version.
	 *
	 * @param array{register: string, quote: string, line: string} $config The ids.
	 * @param array{from: string, to: string}                      $ids    The original and the new quote id.
	 *
	 * @return int How many lines were copied.
	 */
	private function copyLines(array $config, array $ids): int {
		$rows = $this->orderedLines(config: $config, quoteId: $ids['from']);
		foreach ($rows as $row) {
			$this->objects->saveObject(
				object: self::lineCopy(line: $row, quoteId: $ids['to']),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $config['register'], schema: $config['line']))
			);
		}

		return count($rows);
	}//end copyLines()

	/**
	 * The lines of a quote, read without RBAC, in their sort order.
	 *
	 * @param array{register: string, quote: string, line: string} $config  The ids.
	 * @param string                                               $quoteId The quote.
	 *
	 * @return array<int, array<string, mixed>> The line data.
	 */
	private function orderedLines(array $config, string $quoteId): array {
		$lines = $this->objects->findAll(
			config: ['filters' => ['register' => $config['register'], 'schema' => $config['line'], 'quote' => $quoteId], 'limit' => self::LINE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$rows  = array_map(static fn ($row): array => self::dataOf(row: $row), $lines);
		usort($rows, static fn (array $a, array $b): int => ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0)));

		return $rows;
	}//end orderedLines()
}//end class
