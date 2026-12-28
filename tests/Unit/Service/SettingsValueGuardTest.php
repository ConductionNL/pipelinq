<?php

/**
 * SettingsValueGuard: values a settings write must never store.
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
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 * @spec openspec/changes/exports-switch-off-after-repeated-failure/specs/export-failure-switch-off/spec.md#requirement-an-administrator-sets-the-threshold-req-efs-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Matomo\MatomoReportService;
use OCA\Pipelinq\Service\SettingsValueGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * A Matomo token in the reference field and an export threshold outside 1 to
 * 10 are refused; everything else passes.
 *
 * @covers \OCA\Pipelinq\Service\SettingsValueGuard
 * @uses   \OCA\Pipelinq\Service\Export\ExportJobService
 * @uses   \OCA\Pipelinq\Service\Matomo\MatomoReportService
 * @uses   \OCA\Pipelinq\Service\Iban
 * @uses \OCA\Pipelinq\Service\Quote\QuoteSettings
 */
class SettingsValueGuardTest extends TestCase {

	/**
	 * Data that carries neither field, or acceptable values, passes.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function acceptedData(): array {
		return [
			'no guarded field' => [['currency' => 'EUR']],
			'credential uuid'  => [[MatomoReportService::CREDENTIAL_KEY => '3f2c1a9e-8b7d-4c6e-9a1f-2d3e4f5a6b7c']],
			'empty reference'  => [[MatomoReportService::CREDENTIAL_KEY => '  ']],
			'threshold 1'      => [[ExportJobService::FAILURE_THRESHOLD_KEY => '1']],
			'threshold 10'     => [[ExportJobService::FAILURE_THRESHOLD_KEY => '10']],
			'no iban'          => [[SettingsValueGuard::IBAN_KEY => '']],
			'valid iban'       => [[SettingsValueGuard::IBAN_KEY => 'NL91 ABNA 0417 1643 00']],
		];
	}//end acceptedData()

	/**
	 * Accepted data does not throw.
	 *
	 * @param array<string, string> $data The settings data.
	 *
	 * @return void
	 */
	#[DataProvider('acceptedData')]
	public function testAcceptedDataPasses(array $data): void {
		(new SettingsValueGuard())->refuse(data: $data);
		$this->addToAssertionCount(count: 1);
	}//end testAcceptedDataPasses()

	/**
	 * A 32-hex Matomo token in the reference field is refused.
	 *
	 * @return void
	 */
	public function testMatomoTokenIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'looks like a Matomo token');

		(new SettingsValueGuard())->refuse(data: [MatomoReportService::CREDENTIAL_KEY => str_repeat('a1', 16)]);
	}//end testMatomoTokenIsRefused()

	/**
	 * Thresholds outside 1 to 10 are refused.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function badThresholds(): array {
		return [
			'zero'     => ['0'],
			'eleven'   => ['11'],
			'fraction' => ['2.5'],
			'word'     => ['three'],
		];
	}//end badThresholds()

	/**
	 * A threshold out of range is refused with the range in the message.
	 *
	 * @param string $value The threshold written.
	 *
	 * @return void
	 */
	#[DataProvider('badThresholds')]
	public function testThresholdOutOfRangeIsRefused(string $value): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'Enter a number from 1 to 10');

		(new SettingsValueGuard())->refuse(data: [ExportJobService::FAILURE_THRESHOLD_KEY => $value]);
	}//end testThresholdOutOfRangeIsRefused()

	/**
	 * An IBAN whose check digits do not add up is refused.
	 *
	 * @return void
	 */
	public function testAnInvalidIbanIsRefused(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'This IBAN is not valid');

		(new SettingsValueGuard())->refuse(data: [SettingsValueGuard::IBAN_KEY => 'NL92ABNA0417164300']);
	}//end testAnInvalidIbanIsRefused()

	/**
	 * A refused write is answered with its message, not an exception.
	 *
	 * @return void
	 */
	public function testRefusalMessageNamesTheRefusedValue(): void {
		$message = (new SettingsValueGuard())->refusalMessage(data: [SettingsValueGuard::IBAN_KEY => 'NL92ABNA0417164300']);

		self::assertNotNull($message);
		self::assertStringContainsString('This IBAN is not valid', $message);
	}//end testRefusalMessageNamesTheRefusedValue()

	/**
	 * Data nothing refuses has no message.
	 *
	 * @return void
	 */
	public function testRefusalMessageIsNullWhenNothingIsRefused(): void {
		self::assertNull((new SettingsValueGuard())->refusalMessage(data: []));
	}//end testRefusalMessageIsNullWhenNothingIsRefused()
}//end class
