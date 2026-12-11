<?php

/**
 * Pipelinq SettingsValueGuard.
 *
 * Refuses settings values that must never be stored: a Matomo token where a
 * credential reference belongs, an export failure threshold outside 1 to
 * 10, and an organisation IBAN that fails the mod-97 check. SettingsService asks it before it writes anything, so a refused write
 * leaves every stored value as it was.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Matomo\MatomoReportService;
use UnexpectedValueException;

/**
 * Refuses settings values that must never be stored.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `MatomoReportService::looksLikeAToken()`,
 *  `ExportJobService::isValidThreshold()` and `Iban::isValid()` are pure predicates over a
 *  string; keeping them on the classes that depend on them means the rule and
 *  its user cannot drift, and there is no state an injected instance could hold.
 */
class SettingsValueGuard {
	/**
	 * The organisation's IBAN, printed in the footer of a quote.
	 *
	 * @var string
	 */
	public const IBAN_KEY = 'receipt_company_iban';

	/**
	 * Refuse the settings data when one of its values must not be stored.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a value must not be stored.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 * @spec openspec/changes/exports-switch-off-after-repeated-failure/specs/export-failure-switch-off/spec.md#requirement-an-administrator-sets-the-threshold-req-efs-004
	 */
	public function refuse(array $data): void {
		$this->refuseAMatomoToken(data: $data);
		$this->refuseAnExportThresholdOutOfRange(data: $data);
		$this->refuseAnInvalidIban(data: $data);
	}//end refuse()

	/**
	 * Refuse a Matomo `token_auth` pasted into the credential reference field.
	 *
	 * Rule 2 of the marketing architecture and ADR-064 say a token lives in
	 * the credential broker and never in a setting. `matomo.credential_ref`
	 * holds a credential UUID, and the single most likely way that rule gets
	 * broken is somebody pasting the `token_auth` from Matomo's own settings
	 * page into a field that accepts any string. Matomo's token is 32
	 * hexadecimal characters, which is recognisable, so it is recognised and
	 * refused rather than stored and quietly logged.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the reference field carries a token.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	private function refuseAMatomoToken(array $data): void {
		$value = trim((string)($data[MatomoReportService::CREDENTIAL_KEY] ?? ''));
		if ($value === '' || MatomoReportService::looksLikeAToken(value: $value) === false) {
			return;
		}

		throw new UnexpectedValueException(
			'That looks like a Matomo token rather than a credential reference. '
			. 'Store the token in the credential broker and put the credential\'s id here, '
			. 'so Pipelinq never holds the secret.'
		);
	}//end refuseAMatomoToken()

	/**
	 * Refuse an export failure threshold that is not a whole number from 1 to 10,
	 * so the stored threshold stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the threshold is out of range.
	 *
	 * @spec openspec/changes/exports-switch-off-after-repeated-failure/specs/export-failure-switch-off/spec.md#requirement-an-administrator-sets-the-threshold-req-efs-004
	 */
	private function refuseAnExportThresholdOutOfRange(array $data): void {
		if (isset($data[ExportJobService::FAILURE_THRESHOLD_KEY]) === false) {
			return;
		}

		$value = trim((string)$data[ExportJobService::FAILURE_THRESHOLD_KEY]);
		if (ExportJobService::isValidThreshold(value: $value) === true) {
			return;
		}

		throw new UnexpectedValueException('Enter a number from 1 to 10');
	}//end refuseAnExportThresholdOutOfRange()

	/**
	 * Refuse an organisation IBAN that fails the mod-97 check, so a mistyped
	 * number never reaches the footer of a quote. Empty is allowed: no IBAN
	 * means the quote prints no IBAN label.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the IBAN is not valid.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
	 */
	private function refuseAnInvalidIban(array $data): void {
		$value = trim((string)($data[self::IBAN_KEY] ?? ''));
		if ($value === '' || Iban::isValid(value: $value) === true) {
			return;
		}

		throw new UnexpectedValueException('This IBAN is not valid. Check the number and try again.');
	}//end refuseAnInvalidIban()
}//end class
