<?php

/**
 * Tail tests for ReceiptService: optional header lines, discount, long names, raw dates, printer encoding.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReceiptService;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The branches the default company configuration never reaches.
 */
#[CoversClass(\OCA\Pipelinq\Service\ReceiptService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ReceiptLayout::class)]
#[UsesClass(\OCA\Pipelinq\Service\ReceiptLines::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteDocumentData::class)]
final class ReceiptServiceTail2Test extends TestCase {

	/**
	 * The service over the given company settings.
	 *
	 * @param array<string, string> $config The app config values.
	 *
	 * @return ReceiptService
	 */
	private function service(array $config): ReceiptService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($config[$key] ?? $default)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => $text);

		return new ReceiptService($appConfig, $l10n);
	}//end service()

	/**
	 * Address and phone get their own centred header lines; a discount gets a negative row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#scenario-template-accesses-company-metadata
	 */
	public function testAddressPhoneAndDiscountAreRendered(): void {
		$text = $this->service(
			[
				'receipt_company_name' => 'Winkel',
				'receipt_company_address' => 'Markt 1, Utrecht',
				'receipt_company_phone' => '030-1234567',
			]
		)->renderText(transaction: ['subtotal' => 50, 'discountTotal' => 5, 'total' => 45, 'createdAt' => '2026-12-01T10:00:00Z']);
		$lines = explode("\n", $text);

		$this->assertSame(str_repeat(' ', 13) . 'Markt 1, Utrecht', $lines[1]);
		$this->assertSame(str_repeat(' ', 13) . 'Tel: 030-1234567', $lines[2]);
		$this->assertStringContainsString('Discount', $text);
		$this->assertMatchesRegularExpression('/^Discount\s+€-5,00$/m', $text);
	}//end testAddressPhoneAndDiscountAreRendered()

	/**
	 * Without a discount there is no discount row.
	 *
	 * @return void
	 */
	public function testNoDiscountRowWithoutDiscount(): void {
		$text = $this->service([])->renderText(transaction: ['subtotal' => 50, 'total' => 50]);
		$this->assertStringNotContainsString('Discount', $text);
	}//end testNoDiscountRowWithoutDiscount()

	/**
	 * A company name wider than the receipt is cut to the width.
	 *
	 * @return void
	 */
	public function testLongNameIsCutToTheWidth(): void {
		$name = str_repeat('Lange Naam ', 6);
		$text = $this->service(['receipt_company_name' => $name])->renderText(transaction: ['total' => 10]);

		$this->assertSame(mb_substr($name, 0, ReceiptService::DEFAULT_LAYOUT_WIDTH), explode("\n", $text)[0]);
	}//end testLongNameIsCutToTheWidth()

	/**
	 * A date strtotime cannot read is shown as given.
	 *
	 * @return void
	 */
	public function testUnreadableDateIsShownRaw(): void {
		$this->assertSame('gisteren-ish', $this->service([])->buildContext(transaction: ['createdAt' => 'gisteren-ish'])['date']);
	}//end testUnreadableDateIsShownRaw()

	/**
	 * Text iconv cannot transcode is passed to the printer unchanged.
	 *
	 * @return void
	 */
	public function testUntranscodableTextKeepsItsBytes(): void {
		$name = "Caf\xff Bar";
		$out = $this->service(['receipt_company_name' => $name])->renderEscPos(transaction: ['total' => 10]);

		$this->assertStringContainsString($name, $out);
		$this->assertStringEndsWith("\x1D\x56\x00", $out);
	}//end testUntranscodableTextKeepsItsBytes()
	/**
	 * Every line item gets its own row with description, quantity and line total.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#scenario-template-accesses-line-items-loop
	 */
	public function testEveryLineItemGetsARowWithDescriptionQuantityAndTotal(): void {
		$transaction = [
			'total' => 23.5,
			'lines' => [
				['description' => 'Koffie', 'quantity' => 2, 'lineTotal' => 5.0],
				['description' => 'Appeltaart', 'quantity' => 1, 'lineTotal' => 4.5],
				['description' => 'Broodje', 'quantity' => 3.5, 'lineTotal' => 14.0],
			],
		];
		$text = $this->service([])->renderText(transaction: $transaction, template: ['layoutWidth' => 42]);

		$this->assertMatchesRegularExpression('/^Koffie x2\s+5,00$/m', $text);
		$this->assertMatchesRegularExpression('/^Appeltaart x1\s+4,50$/m', $text);
		$this->assertMatchesRegularExpression('/^Broodje x3\.5\s+14,00$/m', $text);
		$this->assertSame(3, preg_match_all('/ x[0-9.]+\s+[0-9]+,[0-9]{2}$/m', $text));
	}//end testEveryLineItemGetsARowWithDescriptionQuantityAndTotal()
}//end class
