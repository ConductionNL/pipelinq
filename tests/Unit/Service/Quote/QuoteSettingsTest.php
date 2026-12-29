<?php

/**
 * QuoteSettings: the quote settings of Algemeen > Offertes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Defaults, stored values, bad stored values falling back, the number and
 * folder tokens, the next-number preview and the refusals.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
final class QuoteSettingsTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string|int>
	 */
	private array $store = [];

	/**
	 * Settings over the in-memory app config.
	 *
	 * @return QuoteSettings The settings.
	 */
	private function settings(): QuoteSettings {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => (string) ($this->store[$key] ?? $default)
		);
		$appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default = 0): int => (int) ($this->store[$key] ?? $default)
		);

		return new QuoteSettings(appConfig: $appConfig);
	}//end settings()

	/**
	 * Without stored values the quotes are made as before: OFF-<year>-<4 digits>,
	 * thirty days, the high rate, filinq's own folder.
	 *
	 * @return void
	 */
	public function testTheDefaultsKeepTodaysQuotes(): void {
		$settings = $this->settings();

		$this->assertSame(expected: 'OFF-{jaar}-{volgnummer:4}', actual: $settings->numberFormat());
		$this->assertSame(expected: 'OFF-2026-0042', actual: QuoteSettings::formatNumber(format: $settings->numberFormat(), year: 2026, number: 42));
		$this->assertSame(expected: 30, actual: $settings->validDays());
		$this->assertSame(expected: 'high', actual: $settings->defaultVatClass());
		$this->assertNull(actual: $settings->folderFor(year: 2026));
	}//end testTheDefaultsKeepTodaysQuotes()

	/**
	 * Stored values are read; the folder gets the year and loses its slashes.
	 *
	 * @return void
	 */
	public function testStoredValuesAreUsed(): void {
		$this->store = [
			'quote_number_format'     => 'Q{year}/{number:6}',
			'quote_valid_days'        => '14',
			'quote_default_vat_class' => 'low',
			'quote_pdf_folder'        => '/Pipelinq/Offertes/{jaar}/',
		];
		$settings = $this->settings();

		$this->assertSame(expected: 14, actual: $settings->validDays());
		$this->assertSame(expected: 'low', actual: $settings->defaultVatClass());
		$this->assertSame(expected: 'Pipelinq/Offertes/2027', actual: $settings->folderFor(year: 2027));
		$this->assertSame(expected: 'Q{year}/{number:6}', actual: $this->store['quote_number_format']);
		$this->assertSame(
			expected: 'OFF-{jaar}-{volgnummer:4}',
			actual: $settings->numberFormat(),
			message: 'a slash in the number is refused, the default is used'
		);
	}//end testStoredValuesAreUsed()

	/**
	 * A number format may use the English tokens and pad to any width.
	 *
	 * @return void
	 */
	public function testTheTokensAreFilledIn(): void {
		$this->store = ['quote_number_format' => 'Q-{year}-{number:6}'];

		$this->assertSame(expected: 'Q-{year}-{number:6}', actual: $this->settings()->numberFormat());
		$this->assertSame(expected: 'Q-2026-000142', actual: QuoteSettings::formatNumber(format: 'Q-{year}-{number:6}', year: 2026, number: 142));
		$this->assertSame(expected: '2026.7', actual: QuoteSettings::formatNumber(format: '{jaar}.{volgnummer}', year: 2026, number: 7));
		$this->assertSame(expected: 'OFF-2026-12345', actual: QuoteSettings::formatNumber(format: 'OFF-{jaar}-{volgnummer:4}', year: 2026, number: 12345));
	}//end testTheTokensAreFilledIn()

	/**
	 * A broken stored value (written around the settings endpoint) falls back
	 * to the default instead of breaking a quote.
	 *
	 * @return void
	 */
	public function testABrokenStoredValueFallsBack(): void {
		$this->store = [
			'quote_number_format'     => 'OFF-{volgnummer}',
			'quote_valid_days'        => '0',
			'quote_default_vat_class' => 'zero-ish',
			'quote_pdf_folder'        => '../elsewhere',
		];
		$settings = $this->settings();

		$this->assertSame(expected: 'OFF-{jaar}-{volgnummer:4}', actual: $settings->numberFormat());
		$this->assertSame(expected: 30, actual: $settings->validDays());
		$this->assertSame(expected: 'high', actual: $settings->defaultVatClass());
		$this->assertNull(actual: $settings->folderFor(year: 2026));
	}//end testABrokenStoredValueFallsBack()

	/**
	 * The preview reads one past the counter in the same year, 1 in a new year.
	 *
	 * @return void
	 */
	public function testTheNextSequenceFollowsTheCounter(): void {
		$today       = new DateTimeImmutable('2026-12-07');
		$this->store = ['quote_number_counter' => 141, 'quote_number_counter_year' => 2026];
		$this->assertSame(expected: 142, actual: $this->settings()->nextSequence(today: $today));

		$this->store = ['quote_number_counter' => 141, 'quote_number_counter_year' => 2025];
		$this->assertSame(expected: 1, actual: $this->settings()->nextSequence(today: $today));

		$this->store = [];
		$this->assertSame(expected: 1, actual: $this->settings()->nextSequence(today: $today));
	}//end testTheNextSequenceFollowsTheCounter()

	/**
	 * Values that would break quotes are refused; good values and absent keys pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
	 */
	public function testBreakingValuesAreRefused(): void {
		$this->assertNull(actual: QuoteSettings::refusal(data: []));
		$this->assertNull(actual: QuoteSettings::refusal(data: ['other_key' => 'x']));
		$this->assertNull(
			actual: QuoteSettings::refusal(
				data: [
					'quote_number_format'     => 'OFF-{jaar}-{volgnummer:4}',
					'quote_valid_days'        => '45',
					'quote_default_vat_class' => 'exempt',
					'quote_pdf_folder'        => '/Pipelinq/Offertes/{jaar}',
				]
			)
		);
		$this->assertNull(actual: QuoteSettings::refusal(data: ['quote_pdf_folder' => '']), message: 'empty folder: filinq decides');

		$format = 'The number format holds {jaar} and {volgnummer} once each';
		$this->assertSame(expected: $format, actual: QuoteSettings::refusal(data: ['quote_number_format' => 'OFF-{volgnummer:4}']));
		$this->assertSame(expected: $format, actual: QuoteSettings::refusal(data: ['quote_number_format' => 'OFF-{jaar}']));
		$this->assertSame(expected: $format, actual: QuoteSettings::refusal(data: ['quote_number_format' => '{jaar}-{volgnummer}-{volgnummer}']));
		$this->assertSame(expected: $format, actual: QuoteSettings::refusal(data: ['quote_number_format' => '{jaar}-{volgnummer}-{klant}']));
		$this->assertSame(expected: 'Enter a number format', actual: QuoteSettings::refusal(data: ['quote_number_format' => ' ']));

		$days = 'Enter a number of days from 1 to 365';
		foreach (['0', '366', '-3', '7.5', 'thirty', ''] as $value) {
			$this->assertSame(expected: $days, actual: QuoteSettings::refusal(data: ['quote_valid_days' => $value]), message: $value);
		}

		$this->assertSame(expected: 'Choose a VAT rate', actual: QuoteSettings::refusal(data: ['quote_default_vat_class' => 'zero']));

		$folder = 'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}';
		foreach (['Pipelinq/../x', 'Pipelinq//x', 'Pipelinq/Offertes:2026', '/', '/' . str_repeat('a', 120)] as $value) {
			$this->assertSame(expected: $folder, actual: QuoteSettings::refusal(data: ['quote_pdf_folder' => $value]), message: $value);
		}

		$this->assertNull(actual: QuoteSettings::refusal(data: ['quote_pdf_folder' => '/' . str_repeat('a', 119)]), message: 'at the limit');
	}//end testBreakingValuesAreRefused()
}//end class
