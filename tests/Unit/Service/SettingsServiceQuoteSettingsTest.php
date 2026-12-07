<?php

/**
 * SettingsService: the quote settings of Algemeen > Offertes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 * @spec openspec/changes/quote-settings-admin/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\DefaultPipelineService;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * The settings read the quote defaults and the next counter, store good
 * values and refuse a breaking one without changing anything stored.
 *
 * @covers \OCA\Pipelinq\Service\SettingsService
 * @uses   \OCA\Pipelinq\Service\Quote\QuoteSettings
 */
final class SettingsServiceQuoteSettingsTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string|int>
	 */
	private array $store = [];

	/**
	 * Service under test.
	 *
	 * @var SettingsService
	 */
	private SettingsService $service;

	/**
	 * Build the service over an in-memory app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => (string) ($this->store[$key] ?? $default)
		);
		$appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default = 0): int => (int) ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$this->service = new SettingsService(
			$appConfig,
			$this->createMock(IConfig::class),
			$this->createMock(SettingsLoadService::class),
			$this->createMock(DefaultPipelineService::class),
			$this->createMock(DefaultSkillService::class),
			$this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * The settings carry the quote defaults and the next counter.
	 *
	 * @return void
	 */
	public function testTheDefaultsAndTheNextCounterAreRead(): void {
		$this->store = ['quote_number_counter' => 141, 'quote_number_counter_year' => (int) date('Y')];
		$config      = $this->service->getSettings();

		$this->assertSame('OFF-{jaar}-{volgnummer:4}', $config['quote_number_format']);
		$this->assertSame('30', $config['quote_valid_days']);
		$this->assertSame('high', $config['quote_default_vat_class']);
		$this->assertSame('', $config['quote_pdf_folder']);
		$this->assertSame('142', $config['quote_number_next_sequence']);
	}//end testTheDefaultsAndTheNextCounterAreRead()

	/**
	 * Good values are stored.
	 *
	 * @return void
	 */
	public function testGoodValuesAreStored(): void {
		$config = $this->service->updateSettings(
			[
				'quote_number_format'     => 'OFF-{jaar}-{volgnummer:5}',
				'quote_valid_days'        => '14',
				'quote_default_vat_class' => 'exempt',
				'quote_pdf_folder'        => '/Pipelinq/Offertes/{jaar}',
			]
		);

		$this->assertSame('OFF-{jaar}-{volgnummer:5}', $config['quote_number_format']);
		$this->assertSame('14', $config['quote_valid_days']);
		$this->assertSame('exempt', $config['quote_default_vat_class']);
		$this->assertSame('/Pipelinq/Offertes/{jaar}', $config['quote_pdf_folder']);
	}//end testGoodValuesAreStored()

	/**
	 * A breaking value is refused and nothing of the save is stored.
	 *
	 * @return void
	 */
	public function testABreakingValueIsRefusedAndNothingIsStored(): void {
		try {
			$this->service->updateSettings(['quote_valid_days' => '20', 'quote_number_format' => 'OFF-{volgnummer}']);
			$this->fail('a format without the year is refused');
		} catch (UnexpectedValueException $e) {
			$this->assertSame('The number format holds {jaar} and {volgnummer} once each', $e->getMessage());
		}

		$this->assertArrayNotHasKey('quote_valid_days', $this->store);
		$this->assertArrayNotHasKey('quote_number_format', $this->store);
	}//end testABreakingValueIsRefusedAndNothingIsStored()
}//end class
