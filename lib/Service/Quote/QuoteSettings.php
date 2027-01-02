<?php

/**
 * Pipelinq QuoteSettings.
 *
 * The quote settings an admin sets on Algemeen > Offertes (board PqAdmin):
 * the number format, how many days a quote holds, the default VAT rate of a
 * line without one, and the folder in the sender's Files where the PDF goes.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Reads, checks and applies the quote settings.
 *
 * Number format tokens: {jaar} (or {year}) for the four-digit year and
 * {volgnummer} (or {number}) for the yearly counter, padded to N digits with
 * {volgnummer:N}. Both must occur exactly once: the counter starts at 1 every
 * year, so a format without the year would hand out the same number twice.
 * The PDF folder may hold {jaar}; it is a folder in the sender's Files.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */
class QuoteSettings {

	/**
	 * App-config key of the number format.
	 *
	 * @var string
	 */
	public const FORMAT_KEY = 'quote_number_format';

	/**
	 * App-config key of the days a quote holds.
	 *
	 * @var string
	 */
	public const VALID_DAYS_KEY = 'quote_valid_days';

	/**
	 * App-config key of the VAT class of a line without a rate or product class.
	 *
	 * @var string
	 */
	public const VAT_CLASS_KEY = 'quote_default_vat_class';

	/**
	 * App-config key of the PDF folder in the sender's Files.
	 *
	 * @var string
	 */
	public const FOLDER_KEY = 'quote_pdf_folder';

	/**
	 * Read-only value the admin page shows: the counter the next quote gets.
	 *
	 * @var string
	 */
	public const NEXT_SEQUENCE_KEY = 'quote_number_next_sequence';

	/**
	 * The slug of the filinq template Send quote picks first (quote-pdf-follows-the-board 3.2);
	 * empty: the dialog picks only when there is one template.
	 *
	 * @var string
	 */
	public const DEFAULT_TEMPLATE_KEY = 'quote_default_template';

	/**
	 * The defaults: the numbers pipelinq has always made, thirty days, the
	 * high rate, and filinq's own folder (empty).
	 *
	 * @var array<string, string>
	 */
	public const DEFAULTS = [
		self::FORMAT_KEY     => 'OFF-{jaar}-{volgnummer:4}',
		self::VALID_DAYS_KEY => '30',
		self::VAT_CLASS_KEY  => 'high',
		self::FOLDER_KEY     => '',
	];

	/**
	 * The VAT classes the default may take (board: 21%, 9%, 0% vrijgesteld).
	 *
	 * @var list<string>
	 */
	public const VAT_CLASSES = ['high', 'low', 'exempt'];

	/**
	 * Longest number format and folder an admin may enter.
	 *
	 * @var int
	 */
	private const MAX_LENGTH = 120;

	/**
	 * The counter keys of QuoteNumberSequence, read for the next-number preview.
	 *
	 * @var string
	 */
	private const COUNTER_KEY = 'quote_number_counter';

	/**
	 * The year the counter belongs to.
	 *
	 * @var string
	 */
	private const COUNTER_YEAR_KEY = 'quote_number_counter_year';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The stored number format, or the default when the stored one is not valid.
	 *
	 * @return string The format.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function numberFormat(): string {
		$format = $this->stored(key: self::FORMAT_KEY);
		if (self::formatRefusal(format: $format) !== null) {
			return self::DEFAULTS[self::FORMAT_KEY];
		}

		return $format;
	}//end numberFormat()

	/**
	 * How many days a quote holds.
	 *
	 * @return int The days, 1 to 365.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function validDays(): int {
		$days = $this->stored(key: self::VALID_DAYS_KEY);
		if (self::daysRefusal(days: $days) !== null) {
			return (int) self::DEFAULTS[self::VALID_DAYS_KEY];
		}

		return (int) $days;
	}//end validDays()

	/**
	 * The VAT class of a quote line that has no rate and no product class.
	 *
	 * @return string high, low or exempt.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function defaultVatClass(): string {
		$class = $this->stored(key: self::VAT_CLASS_KEY);
		if (in_array($class, self::VAT_CLASSES, true) === false) {
			return self::DEFAULTS[self::VAT_CLASS_KEY];
		}

		return $class;
	}//end defaultVatClass()

	/**
	 * The folder in the sender's Files for a quote made in this year, relative
	 * and without a leading slash; null leaves the folder to filinq.
	 *
	 * @param int $year The year the quote is made.
	 *
	 * @return string|null The folder, or null.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function folderFor(int $year): ?string {
		$folder = $this->stored(key: self::FOLDER_KEY);
		if ($folder === '' || self::folderRefusal(folder: $folder) !== null) {
			return null;
		}

		return self::resolveFolder(folder: $folder, year: $year);
	}//end folderFor()

	/**
	 * The counter the next quote gets, for the admin page's preview: one past
	 * the stored counter in the same year, else 1.
	 *
	 * @param DateTimeImmutable|null $today Today; null = the server's today.
	 *
	 * @return int The next counter.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function nextSequence(?DateTimeImmutable $today=null): int {
		$today ??= new DateTimeImmutable('today');
		$year    = $this->appConfig->getValueInt(AppIdentity::APP_ID, self::COUNTER_YEAR_KEY, 0);
		if ($year !== (int) $today->format('Y')) {
			return 1;
		}

		return ($this->appConfig->getValueInt(AppIdentity::APP_ID, self::COUNTER_KEY, 0) + 1);
	}//end nextSequence()

	/**
	 * Write a counter value in the admin's number format.
	 *
	 * @param int $year   The year.
	 * @param int $number The counter value.
	 *
	 * @return string The quote number.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function numberFor(int $year, int $number): string {
		return self::formatNumber(format: $this->numberFormat(), year: $year, number: $number);
	}//end numberFor()

	/**
	 * Write a counter value in a number format.
	 *
	 * @param string $format The format.
	 * @param int    $year   The year.
	 * @param int    $number The counter value.
	 *
	 * @return string The quote number, e.g. "OFF-2026-0042".
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public static function formatNumber(string $format, int $year, int $number): string {
		$withYear = (string) preg_replace('/\{(?:jaar|year)\}/u', sprintf('%04d', $year), $format);

		return (string) preg_replace_callback(
			'/\{(?:volgnummer|number)(?::(\d))?\}/u',
			static fn (array $match): string => str_pad((string) $number, (int) ($match[1] ?? 1), '0', STR_PAD_LEFT),
			$withYear
		);
	}//end formatNumber()

	/**
	 * Why the submitted quote settings cannot be stored, or null when they can.
	 * Only keys present in the data are checked.
	 *
	 * @param array<string, mixed> $data The submitted settings.
	 *
	 * @return string|null The reason, in English (the caller translates it).
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
	 */
	public static function refusal(array $data): ?string {
		$keys = [self::FORMAT_KEY, self::VALID_DAYS_KEY, self::VAT_CLASS_KEY, self::FOLDER_KEY];
		foreach ($keys as $key) {
			if (array_key_exists($key, $data) === false) {
				continue;
			}

			$reason = self::refusalOf(key: $key, value: trim((string) $data[$key]));
			if ($reason !== null) {
				return $reason;
			}
		}

		return null;
	}//end refusal()

	/**
	 * Why one setting's value is refused, or null.
	 *
	 * @param string $key   The setting key.
	 * @param string $value The trimmed value.
	 *
	 * @return string|null The reason.
	 */
	private static function refusalOf(string $key, string $value): ?string {
		return match ($key) {
			self::FORMAT_KEY => self::formatRefusal(format: $value),
			self::VALID_DAYS_KEY => self::daysRefusal(days: $value),
			self::VAT_CLASS_KEY => self::vatClassRefusal(class: $value),
			self::FOLDER_KEY => self::folderRefusal(folder: $value),
			default => null,
		};
	}//end refusalOf()

	/**
	 * Why a number format cannot be used, or null.
	 *
	 * @param string $format The format.
	 *
	 * @return string|null The reason.
	 */
	private static function formatRefusal(string $format): ?string {
		if ($format === '' || mb_strlen($format) > self::MAX_LENGTH) {
			return 'Enter a number format';
		}

		if (self::holdsYearAndNumberOnce(format: $format) === false) {
			return 'The number format holds {jaar} and {volgnummer} once each';
		}

		return null;
	}//end formatRefusal()

	/**
	 * Whether a number format holds the year and the running number once each, and nothing else in braces or slashes.
	 *
	 * @param string $format The format.
	 *
	 * @return bool True when the format is usable.
	 */
	private static function holdsYearAndNumberOnce(string $format): bool {
		$years   = preg_match_all('/\{(?:jaar|year)\}/u', $format);
		$numbers = preg_match_all('/\{(?:volgnummer|number)(?::[1-9])?\}/u', $format);
		if ($years !== 1 || $numbers !== 1) {
			return false;
		}

		$rest = (string) preg_replace('/\{(?:jaar|year)\}|\{(?:volgnummer|number)(?::[1-9])?\}/u', '', $format);
		return preg_match('/[{}\/\\\\]/u', $rest) !== 1;
	}//end holdsYearAndNumberOnce()

	/**
	 * Why a number of days cannot be used, or null.
	 *
	 * @param string $days The days.
	 *
	 * @return string|null The reason.
	 */
	private static function daysRefusal(string $days): ?string {
		if (preg_match('/^\d{1,3}$/', $days) !== 1 || (int) $days < 1 || (int) $days > 365) {
			return 'Enter a number of days from 1 to 365';
		}

		return null;
	}//end daysRefusal()

	/**
	 * Why a VAT class cannot be the default, or null.
	 *
	 * @param string $class The class.
	 *
	 * @return string|null The reason.
	 */
	private static function vatClassRefusal(string $class): ?string {
		if (in_array($class, self::VAT_CLASSES, true) === false) {
			return 'Choose a VAT rate';
		}

		return null;
	}//end vatClassRefusal()

	/**
	 * Why a PDF folder cannot be used, or null. Empty is allowed: filinq's
	 * own folder. The folder is checked as filinq checks a target path.
	 *
	 * @param string $folder The folder.
	 *
	 * @return string|null The reason.
	 */
	private static function folderRefusal(string $folder): ?string {
		if ($folder === '') {
			return null;
		}

		if (mb_strlen($folder) > self::MAX_LENGTH) {
			return 'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}';
		}

		$resolved = self::resolveFolder(folder: $folder, year: 2000);
		foreach (explode('/', $resolved) as $segment) {
			if (self::unusableSegment(segment: $segment) === true) {
				return 'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}';
			}
		}

		return null;
	}//end folderRefusal()

	/**
	 * Whether a folder path segment is empty, a dot segment or holds an unusual character.
	 *
	 * @param string $segment One path segment.
	 *
	 * @return bool
	 */
	private static function unusableSegment(string $segment): bool {
		return in_array($segment, ['', '.', '..'], true) === true || preg_match('/^[A-Za-z0-9 _.\-]+$/', $segment) !== 1;
	}//end unusableSegment()

	/**
	 * A folder with the year filled in, without leading or trailing slashes.
	 *
	 * @param string $folder The folder as entered.
	 * @param int    $year   The year.
	 *
	 * @return string The folder.
	 */
	private static function resolveFolder(string $folder, int $year): string {
		$withYear = (string) preg_replace('/\{(?:jaar|year)\}/u', sprintf('%04d', $year), trim($folder));

		return trim($withYear, '/');
	}//end resolveFolder()

	/**
	 * A stored value, or its default.
	 *
	 * @param string $key The key.
	 *
	 * @return string The value, trimmed.
	 */
	private function stored(string $key): string {
		return trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, self::DEFAULTS[$key]));
	}//end stored()
}//end class
