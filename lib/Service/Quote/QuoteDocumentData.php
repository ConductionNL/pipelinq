<?php

/**
 * Pipelinq QuoteDocumentData.
 *
 * The parts of a quote's template data that board zuidwaard/DocOfferte prints
 * beside the number, totals and lines: title, version, adviser, payment term,
 * the recipient's salutation name and address, a description per line, a label
 * per VAT rate, and the sender from the administration's settings.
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
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Helpers that shape a quote's template data; no state, no reads of their own.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
final class QuoteDocumentData {

	/**
	 * A salesQuote in one of these states is still the lead's open quote; draft goes first.
	 *
	 * @var list<string>
	 */
	public const OPEN_STATES = ['draft', 'sent'];

	/**
	 * The sender keys and the app config key each one comes from.
	 *
	 * @var array<string, string>
	 */
	private const SENDER_KEYS = [
		'name'      => 'receipt_company_name',
		'phone'     => 'receipt_company_phone',
		'email'     => 'receipt_company_email',
		'website'   => 'receipt_company_website',
		'kvk'       => 'receipt_company_kvk',
		'vatNumber' => 'receipt_company_vat',
		'iban'      => 'receipt_company_iban',
	];

	/**
	 * The lead's open salesQuote: the newest draft, else the newest sent one; null when there is none.
	 *
	 * "Newest" is the highest version, then the last one listed.
	 *
	 * @param list<array<string, mixed>> $quotes The lead's salesQuotes.
	 *
	 * @return array<string, mixed>|null The open quote.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function openQuote(array $quotes): ?array {
		foreach (self::OPEN_STATES as $state) {
			$found = self::newestInState(quotes: $quotes, state: $state);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end openQuote()

	/**
	 * The highest-version quote in a status; the later one wins a tie.
	 *
	 * @param list<array<string, mixed>> $quotes The lead's salesQuotes.
	 * @param string                     $state  The status asked for.
	 *
	 * @return array<string, mixed>|null The quote, or null.
	 */
	private static function newestInState(array $quotes, string $state): ?array {
		$found = null;
		foreach ($quotes as $quote) {
			if (($quote['status'] ?? 'draft') !== $state) {
				continue;
			}

			if ($found === null || self::version(quote: $quote) >= self::version(quote: $found)) {
				$found = $quote;
			}
		}

		return $found;
	}//end newestInState()

	/**
	 * Title, version, adviser (user id) and payment term: from the open salesQuote, else from the lead.
	 *
	 * @param array<string, mixed>      $lead  The lead.
	 * @param array<string, mixed>|null $quote The lead's open salesQuote.
	 *
	 * @return array{title: string, version: int, adviser: string, paymentTerm: string} The metadata.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function metadata(array $lead, ?array $quote): array {
		$title   = self::text(value: ($quote['title'] ?? ''));
		$adviser = self::text(value: ($quote['assignee'] ?? ''));
		if ($title === '') {
			$title = self::text(value: ($lead['title'] ?? ''));
		}

		if ($adviser === '') {
			$adviser = self::text(value: ($lead['assignee'] ?? ''));
		}

		$version = 1;
		if ($quote !== null) {
			$version = self::version(quote: $quote);
		}

		return [
			'title'       => $title,
			'version'     => $version,
			'adviser'     => $adviser,
			'paymentTerm' => self::text(value: ($quote['paymentTerm'] ?? '')),
		];
	}//end metadata()

	/**
	 * The name a letter greets: the contact's first name, else a person client's first name, else the client's name.
	 *
	 * @param array<string, mixed>|null $contact The lead's contact.
	 * @param array<string, mixed>|null $client  The lead's client.
	 *
	 * @return string The salutation name, '' when neither has a name.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function salutationName(?array $contact, ?array $client): string {
		$personal = self::firstName(party: $contact);
		if ($personal !== '') {
			return $personal;
		}

		if ($client === null) {
			return '';
		}

		return self::clientSalutation(client: $client);
	}//end salutationName()

	/**
	 * A client's salutation name: a person's first name, else the client's name.
	 *
	 * @param array<string, mixed> $client The lead's client.
	 *
	 * @return string The salutation name, '' when the client has none.
	 */
	private static function clientSalutation(array $client): string {
		$personal = '';
		if (($client['type'] ?? '') === 'person') {
			$personal = self::firstName(party: $client);
		}

		if ($personal !== '') {
			return $personal;
		}

		return self::text(value: ($client['name'] ?? ''));
	}//end clientSalutation()

	/**
	 * The recipient's postal address as lines: the client's, else the contact's.
	 *
	 * A one-line address is split at its commas; a structured one gives street and "postcode city".
	 *
	 * @param array<string, mixed>|null $contact The lead's contact.
	 * @param array<string, mixed>|null $client  The lead's client.
	 *
	 * @return list<string> The address lines, empty when none is readable.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function address(?array $contact, ?array $client): array {
		foreach ([$client, $contact] as $party) {
			$lines = self::addressLines(value: ($party['address'] ?? null));
			if ($lines !== []) {
				return $lines;
			}
		}

		return [];
	}//end address()

	/**
	 * Each line with a `description`: its own notes, else its product's description; '' when neither.
	 *
	 * @param list<array<string, mixed>> $lines The lines, products read in.
	 *
	 * @return list<array<string, mixed>> The lines.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function describedLines(array $lines): array {
		foreach ($lines as $index => $line) {
			$description = self::text(value: ($line['description'] ?? ''));
			if ($description === '') {
				$description = self::text(value: ($line['notes'] ?? ''));
			}

			if ($description === '' && is_array($line['product'] ?? null) === true) {
				$description = self::text(value: ($line['product']['description'] ?? ''));
			}

			$lines[$index]['description'] = $description;
		}

		return array_values($lines);
	}//end describedLines()

	/**
	 * The totals with a `label` per VAT rate: "21%", "9%", "0%" (a fraction keeps its decimals).
	 *
	 * @param array<string, mixed> $totals The totals per rate.
	 *
	 * @return array<string, mixed> The totals.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function labelledTotals(array $totals): array {
		foreach (($totals['rates'] ?? []) as $index => $rate) {
			$number = rtrim(rtrim(number_format((float) ($rate['rate'] ?? 0), 2, '.', ''), '0'), '.');
			$totals['rates'][$index]['label'] = $number.'%';
		}

		return $totals;
	}//end labelledTotals()

	/**
	 * The sender block from the organisation settings (`receipt_company_*`); empty settings are left out.
	 *
	 * `address` is the receipt's one line (the admin's override, else street, postcode and city);
	 * `street` and `postcodeCity` are given apart only when no override is set.
	 *
	 * @param IAppConfig $appConfig The app config.
	 *
	 * @return array<string, string> The sender.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administration-s-settings-req-qpdf-003
	 */
	public function sender(IAppConfig $appConfig): array {
		$read = static fn (string $key): string => trim($appConfig->getValueString(AppIdentity::APP_ID, $key, ''));

		$sender = [];
		foreach (self::SENDER_KEYS as $field => $key) {
			$sender[$field] = $read($key);
		}

		$sender['address'] = $this->companyAddress(appConfig: $appConfig);
		$override          = $read('receipt_company_address');
		if ($override === '') {
			$sender['street']       = $read('receipt_company_street');
			$sender['postcodeCity'] = trim($read('receipt_company_postcode').' '.$read('receipt_company_city'));
		}

		return array_filter($sender, static fn (string $value): bool => $value !== '');
	}//end sender()

	/**
	 * The administration's address on one line: the admin's override, else street, "postcode city" and country.
	 *
	 * @param IAppConfig $appConfig The app config.
	 *
	 * @return string The address, '' when nothing is set.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function companyAddress(IAppConfig $appConfig): string {
		$read    = static fn (string $key): string => trim($appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		$oneLine = $read('receipt_company_address');
		if ($oneLine !== '') {
			return $oneLine;
		}

		$town  = trim($read('receipt_company_postcode').' '.$read('receipt_company_city'));
		$parts = array_filter(
			[$read('receipt_company_street'), $town, $read('receipt_company_country')],
			static fn (string $part): bool => $part !== ''
		);

		return implode(', ', $parts);
	}//end companyAddress()

	/**
	 * A party's first name: its preferred name, its firstName, else the first word of its name.
	 *
	 * @param array<string, mixed>|null $party The contact or client.
	 *
	 * @return string The first name, or ''.
	 */
	private static function firstName(?array $party): string {
		if ($party === null) {
			return '';
		}

		foreach (['preferredName', 'firstName'] as $key) {
			$value = self::text(value: ($party[$key] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		$name = self::text(value: ($party['name'] ?? ''));
		if ($name === '') {
			return '';
		}

		return (string) preg_split('/\s+/u', $name)[0];
	}//end firstName()

	/**
	 * Address lines from a stored address: a string split at commas and newlines, or a structured one.
	 *
	 * @param mixed $value The stored address.
	 *
	 * @return list<string> The lines.
	 */
	private static function addressLines(mixed $value): array {
		if (is_string($value) === true) {
			$parts = preg_split('/\s*(?:,|\R)\s*/u', trim($value));
			if ($parts === false) {
				// Not valid UTF-8: preg_split fails rather than splitting.
				return [];
			}

			return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
		}

		if (is_array($value) === false) {
			return [];
		}

		$street = trim(self::text(value: ($value['street'] ?? '')).' '.self::text(value: ($value['number'] ?? ($value['houseNumber'] ?? ''))));
		$town   = trim(self::text(value: ($value['postcode'] ?? ($value['postalCode'] ?? ''))).' '.self::text(value: ($value['city'] ?? '')));

		return array_values(array_filter([$street, $town], static fn (string $part): bool => $part !== ''));
	}//end addressLines()

	/**
	 * A quote's version, at least 1.
	 *
	 * @param array<string, mixed> $quote The salesQuote.
	 *
	 * @return int The version.
	 */
	private static function version(array $quote): int {
		return max(1, (int) ($quote['version'] ?? 1));
	}//end version()

	/**
	 * A trimmed string, or '' for anything that is not a string or number.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false && is_int($value) === false && is_float($value) === false) {
			return '';
		}

		return trim((string) $value);
	}//end text()
}//end class
