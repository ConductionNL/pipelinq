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

use OCA\Pipelinq\Service\Alert\PipelineValueDropAlert;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Matomo\MatomoReportService;
use OCA\Pipelinq\Service\Note\NoteTemplates;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCA\Pipelinq\Service\Relationship\RelationshipTypes;
use UnexpectedValueException;

/**
 * Refuses settings values that must never be stored.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `MatomoReportService::looksLikeAToken()`,
 *  `ExportJobService::isValidThreshold()`, `RelationshipTypes::isStorable()`,
 *  `QuoteSettings::refusal()`, `PipelineValueDropAlert::isValidThreshold()` and `Iban::isValid()` are pure predicates over a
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
		$this->refuseMalformedRelationshipTypes(data: $data);
		$this->refuseMalformedNoteTemplates(data: $data);
		$this->refuseBrokenQuoteSettings(data: $data);
		$this->refuseADropThresholdOutOfRange(data: $data);
	}//end refuse()

	/**
	 * The reason a settings write is refused, or null when it may be stored.
	 *
	 * The same checks as `refuse()`, for a caller that answers with a message
	 * instead of handling the exception.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return string|null The refusal message, or null when nothing is refused.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public function refusalMessage(array $data): ?string {
		try {
			$this->refuse(data: $data);
		} catch (UnexpectedValueException $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusalMessage()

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

	/**
	 * Refuse a relationship-type list that is not a JSON list of types with a
	 * value, so the stored list stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the list is malformed.
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
	 */
	private function refuseMalformedRelationshipTypes(array $data): void {
		if (isset($data[RelationshipTypes::CONFIG_KEY]) === false) {
			return;
		}

		if (RelationshipTypes::isStorable(raw: (string) $data[RelationshipTypes::CONFIG_KEY]) === true) {
			return;
		}

		throw new UnexpectedValueException('The relationship types are not a list of types with a value');
	}//end refuseMalformedRelationshipTypes()

	/**
	 * Refuse a note-template list that is not a JSON list of complete templates,
	 * so the stored list stays as it was. An empty value (the shipped list) passes.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the list is malformed.
	 *
	 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
	 */
	private function refuseMalformedNoteTemplates(array $data): void {
		if (isset($data[NoteTemplates::CONFIG_KEY]) === false || trim((string) $data[NoteTemplates::CONFIG_KEY]) === '') {
			return;
		}

		if (NoteTemplates::isStorable(raw: (string) $data[NoteTemplates::CONFIG_KEY]) === true) {
			return;
		}

		throw new UnexpectedValueException('The note templates are not a list of templates with a name, a text and a known kind');
	}//end refuseMalformedNoteTemplates()

	/**
	 * Refuse quote settings that would break quotes (a number format without
	 * the year and counter once each, days outside 1 to 365, an unknown VAT
	 * class, a folder that is not a folder in Files), so the stored value
	 * stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a quote setting cannot be stored.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
	 */
	private function refuseBrokenQuoteSettings(array $data): void {
		$reason = QuoteSettings::refusal(data: $data);
		if ($reason === null) {
			return;
		}

		throw new UnexpectedValueException($reason);
	}//end refuseBrokenQuoteSettings()

	/**
	 * Refuse a pipeline value drop threshold that is not empty and not a whole
	 * number from 1 to 100, so the stored threshold stays as it was.
	 *
	 * @param array $data The settings data being written.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the threshold is out of range.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	private function refuseADropThresholdOutOfRange(array $data): void {
		if (isset($data[PipelineValueDropAlert::CONFIG_KEY]) === false) {
			return;
		}

		if (PipelineValueDropAlert::isValidThreshold(value: (string) $data[PipelineValueDropAlert::CONFIG_KEY]) === true) {
			return;
		}

		throw new UnexpectedValueException('Enter a number from 1 to 100, or leave it empty');
	}//end refuseADropThresholdOutOfRange()
}//end class
