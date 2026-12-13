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
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly IAppConfig $appConfig,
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

		$version = $quote['version'] ?? 1;
		if (is_numeric($version) === false || (int) $version < 1) {
			$version = 1;
		}

		$next['version'] = ((int) $version + 1);
		$next['status']  = 'draft';
		return $next;
	}//end versionFrom()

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
		$register   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$quoteType  = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		$lineSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuoteLine_schema', '');
		if ($register === '' || $quoteType === '' || $lineSchema === '') {
			throw new RuntimeException('The pipelinq register is not configured.');
		}

		$saved = $this->objects->saveObject(
			object: self::versionFrom(quote: $quote),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $quoteType))
		);
		$data  = self::dataOf(row: $saved);
		$newId = (string) ($data['id'] ?? $saved->getUuid());

		$lines = $this->objects->findAll(
			config: ['filters' => ['register' => $register, 'schema' => $lineSchema, 'quote' => $quoteId], 'limit' => self::LINE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		$rows  = array_map(static fn ($row): array => self::dataOf(row: $row), $lines);
		usort($rows, static fn (array $a, array $b): int => ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0)));
		foreach ($rows as $row) {
			$this->objects->saveObject(
				object: self::lineCopy(line: $row, quoteId: $newId),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $lineSchema))
			);
		}

		return [
			'id'      => $newId,
			'number'  => (string) ($data['number'] ?? ''),
			'version' => (int) ($data['version'] ?? self::versionFrom(quote: $quote)['version']),
			'lines'   => count($rows),
		];
	}//end create()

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

		$data = (array) $row->getObject();
		if (isset($data['id']) === false && method_exists($row, 'getUuid') === true) {
			$data['id'] = $row->getUuid();
		}

		return $data;
	}//end dataOf()
}//end class
