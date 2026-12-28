<?php

/**
 * Scenario tests for the receipt engine: the print log, reprints and invoice mode.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Service\InvoiceSequenceService;
use OCA\Pipelinq\Service\ReceiptDeliveryService;
use OCA\Pipelinq\Service\ReceiptService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\Mail\IMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the real ReceiptDeliveryService and ReceiptService over an in-memory store.
 */
class ReceiptScenarioTest extends TestCase {

	/**
	 * App config.
	 *
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'reg-1',
		'posTransaction_schema' => 's-tx',
		'posTransactionLine_schema' => 's-line',
		'receiptPrintLog_schema' => 's-log',
		'receiptTemplate_schema' => 's-tpl',
		'receipt_company_name' => 'Bakkerij De Korst',
		'receipt_company_vat' => 'NL123456789B01',
	];

	/**
	 * Every save: [object, schema].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string}>
	 */
	private array $saved = [];

	/**
	 * The app config double.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		return $appConfig;
	}//end appConfig()

	/**
	 * The renderer, with l10n passing strings through.
	 *
	 * @return ReceiptService
	 */
	private function renderer(): ReceiptService {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, $params = []): string => vsprintf($text, (array)$params));
		return new ReceiptService(appConfig: $this->appConfig(), l10n: $l10n);
	}//end renderer()

	/**
	 * The delivery service over an in-memory transaction, two templates and a log sink.
	 *
	 * @return ReceiptDeliveryService
	 */
	private function delivery(): ReceiptDeliveryService {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$payload = match ($options?->schema) {
					's-tx' => ['reference' => 'POS-0001', 'status' => 'settled', 'total' => 45.5, 'subtotal' => 45.5, 'cashier' => 'pieter'],
					's-tpl' => ['name' => 'Template ' . $id],
					default => null,
				};
				if ($payload === null) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setObject($payload);
				return $entity;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config = []): array {
				if (($config['filters']['schema'] ?? '') === 's-line') {
					return [['transaction' => 'tx-1', 'description' => 'Brood', 'quantity' => 2, 'lineTotal' => 45.5]];
				}

				return [];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$this->saved[] = [$object, (string)$options->target->schema];
				$entity = new ObjectEntity();
				$entity->setUuid('log-' . count($this->saved));
				$entity->setObject($object);
				return $entity;
			}
		);

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('isInGroup')->willReturn(false);

		return new ReceiptDeliveryService(
			receiptService: $this->renderer(),
			invoiceSequence: $this->createMock(originalClassName: InvoiceSequenceService::class),
			mailer: $this->createMock(originalClassName: IMailer::class),
			appConfig: $this->appConfig(),
			policy: new PosAccessPolicy(appConfig: $this->appConfig(), groupManager: $groups),
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $this->appConfig()),
		);
	}//end delivery()

	/**
	 * The saved objects of one schema.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function savedTo(string $schema): array {
		$out = [];
		foreach ($this->saved as [$object, $savedSchema]) {
			if ($savedSchema === $schema) {
				$out[] = $object;
			}
		}

		return $out;
	}//end savedTo()

	/**
	 * A print to the configured printer writes one receiptPrintLog with the
	 * transaction, the template, action print, the printer, status success
	 * and the time of the print.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-req-pre-005-receipt-print-log-audit-trail-mvp
	 */
	public function testAPrintIsLoggedWithTransactionTemplateDeviceStatusAndTime(): void {
		$this->config['receipt_printer_host'] = '192.168.1.100';
		$this->config['receipt_printer_port'] = '9100';

		$before = time();
		$result = $this->delivery()->printReceipt(transactionId: 'tx-1', templateId: 'tpl-std', userId: 'pieter');

		$this->assertSame(expected: 'success', actual: $result['status']);
		$logs = $this->savedTo(schema: 's-log');
		$this->assertCount(expectedCount: 1, haystack: $logs);
		$this->assertSame(expected: 'tx-1', actual: $logs[0]['transaction']);
		$this->assertSame(expected: 'tpl-std', actual: $logs[0]['template']);
		$this->assertSame(expected: 'print', actual: $logs[0]['action']);
		$this->assertSame(expected: '192.168.1.100:9100', actual: $logs[0]['printerDevice']);
		$this->assertSame(expected: 'success', actual: $logs[0]['status']);
		$printedAt = (new DateTimeImmutable($logs[0]['printedAt']))->getTimestamp();
		$this->assertGreaterThanOrEqual(expected: ($before - 1), actual: $printedAt);
		$this->assertLessThanOrEqual(expected: (time() + 1), actual: $printedAt);
	}//end testAPrintIsLoggedWithTransactionTemplateDeviceStatusAndTime()

	/**
	 * Printing again writes a new log entry each time — with the template of
	 * that print — renders the same receipt for the same template, and never
	 * writes the transaction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-req-pre-010-receipt-reprinting-for-same-transaction-mvp
	 */
	public function testEveryReprintIsLoggedSeparatelyAndLeavesTheTransactionAlone(): void {
		$service = $this->delivery();

		$first = $service->printReceipt(transactionId: 'tx-1', templateId: 'tpl-std', userId: 'pieter');
		$again = $service->printReceipt(transactionId: 'tx-1', templateId: 'tpl-std', userId: 'pieter');
		$other = $service->printReceipt(transactionId: 'tx-1', templateId: 'tpl-horeca', userId: 'pieter');

		$this->assertSame(expected: $first['escposBase64'], actual: $again['escposBase64']);
		$logs = $this->savedTo(schema: 's-log');
		$this->assertCount(expectedCount: 3, haystack: $logs);
		$this->assertSame(expected: ['tpl-std', 'tpl-std', 'tpl-horeca'], actual: array_column($logs, 'template'));
		$this->assertSame(expected: ['tx-1', 'tx-1', 'tx-1'], actual: array_column($logs, 'transaction'));
		$this->assertSame(expected: ['log-1', 'log-2', 'log-3'], actual: [$first['logId'], $again['logId'], $other['logId']]);
		$this->assertSame(expected: [], actual: $this->savedTo(schema: 's-tx'));
	}//end testEveryReprintIsLoggedSeparatelyAndLeavesTheTransactionAlone()

	/**
	 * A sale of EUR 75 renders a simple receipt: one aggregate VAT row, no
	 * per-rate breakdown, no compliance footer, and the total.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-req-pre-004-invoice-mode-for-high-value-transactions-mvp
	 */
	public function testASaleBelowTheThresholdIsASimpleReceipt(): void {
		$text = $this->renderer()->renderText(transaction: $this->sale(total: 75.0, tax: 13.02), template: ['isInvoiceMode' => false]);

		$this->assertStringContainsString(needle: 'RECEIPT', haystack: $text);
		$this->assertStringNotContainsString(needle: 'Standaardtarief (21%)', haystack: $text);
		$this->assertStringNotContainsString(needle: 'VAT no.', haystack: $text);
		$this->assertStringNotContainsString(needle: 'Invoice date', haystack: $text);
		$this->assertMatchesRegularExpression(pattern: '/^Total +€75,00$/m', string: $text);
	}//end testASaleBelowTheThresholdIsASimpleReceipt()

	/**
	 * A line item whose description is longer than the room beside its amount wraps within
	 * the template's layout width, as text and as an ESC/POS stream.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-req-pre-006-escpos-printer-protocol-support-mvp
	 */
	public function testALongDescriptionWrapsWithinTheLayoutWidth(): void {
		$sale = $this->sale(total: 75.0, tax: 13.02);
		$sale['lines'] = [[
			'description' => 'Handgemaakte zuurdesembrood met zaden en noten uit eigen oven',
			'quantity' => 2,
			'lineTotal' => 75.0,
		]];
		$template = ['isInvoiceMode' => false, 'layoutWidth' => 42];

		$text   = $this->renderer()->renderText(transaction: $sale, template: $template);
		$escPos = $this->renderer()->renderEscPos(transaction: $sale, template: $template);

		foreach (explode("\n", $text) as $line) {
			$this->assertLessThanOrEqual(expected: 42, actual: mb_strlen($line));
		}

		$this->assertMatchesRegularExpression(pattern: '/^Handgemaakte zuurdesembrood met +75,00$/m', string: $text);
		$this->assertStringContainsString(needle: "zaden en noten uit eigen oven x2\n", haystack: $text);
		$this->assertStringContainsString(needle: "zaden en noten uit eigen oven x2\n", haystack: $escPos);
	}//end testALongDescriptionWrapsWithinTheLayoutWidth()

	/**
	 * A sale of EUR 125 renders an 80-column invoice with the per-rate BTW
	 * lines and the compliance footer: VAT number, date and transaction reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-req-pre-004-invoice-mode-for-high-value-transactions-mvp
	 */
	public function testASaleAtOrAboveTheThresholdIsAnEightyColumnInvoice(): void {
		$sale = $this->sale(total: 125.0, tax: 21.84);
		$sale['invoiceBreakdown'][] = ['rate' => 9, 'base' => 0.0, 'tax' => 0.0, 'description' => 'Verlaagd tarief (9%)'];

		$text = $this->renderer()->renderText(transaction: $sale, template: ['isInvoiceMode' => true]);

		$this->assertStringContainsString(needle: 'INVOICE', haystack: $text);
		$this->assertStringContainsString(needle: 'Standaardtarief (21%)', haystack: $text);
		$this->assertStringContainsString(needle: 'Verlaagd tarief (9%)', haystack: $text);
		$this->assertStringContainsString(needle: 'VAT no.: NL123456789B01', haystack: $text);
		$this->assertMatchesRegularExpression(pattern: '/^Invoice date: \d{2}-\d{2}-\d{4} \d{2}:\d{2}$/m', string: $text);
		$this->assertStringContainsString(needle: 'Transaction reference: TXN-2026-0042', haystack: $text);
		$this->assertStringContainsString(needle: "\n" . str_repeat('=', 80) . "\n", haystack: $text);
		$this->assertSame(expected: 80, actual: max(array_map('mb_strlen', explode("\n", $text))));
	}//end testASaleAtOrAboveTheThresholdIsAnEightyColumnInvoice()

	/**
	 * A persisted sale with one 21% breakdown row.
	 *
	 * @param float $total The total.
	 * @param float $tax   The tax.
	 *
	 * @return array<string, mixed>
	 */
	private function sale(float $total, float $tax): array {
		return [
			'id' => 'tx-42',
			'reference' => 'TXN-2026-0042',
			'status' => 'settled',
			'confirmedAt' => '2026-05-21T14:30:22+00:00',
			'subtotal' => ($total - $tax),
			'totalTax' => $tax,
			'total' => $total,
			'invoiceBreakdown' => [
				['rate' => 21, 'base' => ($total - $tax), 'tax' => $tax, 'description' => 'Standaardtarief (21%)'],
			],
			'lines' => [['description' => 'Brood', 'quantity' => 2, 'lineTotal' => $total]],
		];
	}//end sale()
}//end class
