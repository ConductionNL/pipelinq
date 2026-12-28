<?php

/**
 * Tests that a receipt is laid out at its template's width.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md#scenario-print-respects-layout-width-setting
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReceiptService;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class ReceiptLayoutWidthTest extends TestCase {
	/**
	 * The service with an empty configuration and a translator that returns its text.
	 *
	 * @return ReceiptService
	 */
	private function service(): ReceiptService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => $text);

		return new ReceiptService(appConfig: $appConfig, l10n: $l10n);
	}//end service()

	/**
	 * A transaction whose line descriptions fit the narrowest width used here.
	 *
	 * @return array<string, mixed>
	 */
	private function transaction(): array {
		return [
			'total' => 23.5,
			'createdAt' => '2026-12-01T10:00:00Z',
			'lines' => [
				['description' => 'Koffie', 'quantity' => 2, 'lineTotal' => 5.0],
				['description' => 'Appeltaart', 'quantity' => 1, 'lineTotal' => 18.5],
			],
		];
	}//end transaction()

	/**
	 * A line item row is exactly the template's layoutWidth wide, whatever the width: 42 gives 42, 32 gives 32.
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#scenario-print-respects-layout-width-setting
	 *
	 * @return void
	 */
	public function testANarrowerTemplateGivesANarrowerRow(): void {
		$wide = $this->service()->renderText(transaction: $this->transaction(), template: ['layoutWidth' => 42]);
		$narrow = $this->service()->renderText(transaction: $this->transaction(), template: ['layoutWidth' => 32]);

		$rowOf = static fn (string $text): string => current(
			array_filter(explode("\n", $text), static fn (string $line): bool => str_starts_with($line, 'Koffie'))
		);
		$this->assertSame(expected: 42, actual: mb_strlen($rowOf($wide)));
		$this->assertSame(expected: 32, actual: mb_strlen($rowOf($narrow)));
	}//end testANarrowerTemplateGivesANarrowerRow()
}//end class
