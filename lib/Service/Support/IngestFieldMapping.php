<?php

/**
 * Pipelinq IngestFieldMapping.
 *
 * Maps and fills the product and supplier fields of an ingest.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * Maps and fills the product and supplier fields of an ingest.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait IngestFieldMapping {

	/**
	 * Build a fill-only payload for a product: only include supply-master fields
	 * that are currently empty on the existing record. Never overwrites pricing.
	 *
	 * @param array<string,mixed> $existing The existing pipelinq product.
	 * @param array<string,mixed> $shillinqSource The incoming shillinq product.
	 *
	 * @return array<string,mixed> The fields to write (may be empty).
	 */
	private function buildProductFillPayload(array $existing, array $shillinqSource): array {
		return $this->fillOnlyUpdates(
			existing: $existing,
			incoming: $this->pickFields(source: $shillinqSource, fields: self::PRODUCT_FILLABLE_FIELDS)
		);
	}//end buildProductFillPayload()

	/**
	 * Build a fill-only payload for a supplier: only commercial fields that
	 * are currently empty on the existing record.
	 *
	 * @param array<string,mixed> $existing The existing pipelinq supplier.
	 * @param array<string,mixed> $shillinqSource The incoming shillinq vendor.
	 *
	 * @return array<string,mixed> The fields to write (may be empty).
	 */
	private function buildSupplierFillPayload(array $existing, array $shillinqSource): array {
		return $this->fillOnlyUpdates(
			existing: $existing,
			incoming: $this->pickFields(source: $shillinqSource, fields: self::SUPPLIER_FILLABLE_FIELDS)
		);
	}//end buildSupplierFillPayload()

	/**
	 * The named fields of a source record, in field order; a missing field is null.
	 *
	 * @param array<string,mixed> $source The incoming record.
	 * @param array<int,string>   $fields The field names.
	 *
	 * @return array<string,mixed>
	 */
	private function pickFields(array $source, array $fields): array {
		$picked = [];
		foreach ($fields as $field) {
			$picked[$field] = $source[$field] ?? null;
		}

		return $picked;
	}//end pickFields()

	/**
	 * The incoming values that have content, for the fields that are empty
	 * on the existing record. Never overwrites a filled field.
	 *
	 * @param array<string,mixed> $existing The existing record.
	 * @param array<string,mixed> $incoming The incoming values by field.
	 *
	 * @return array<string,mixed> The fields to write (may be empty).
	 */
	private function fillOnlyUpdates(array $existing, array $incoming): array {
		$updates = [];
		foreach ($incoming as $field => $srcValue) {
			if ($srcValue === null || $srcValue === '') {
				continue;
			}

			if ($this->isEmptyField(value: ($existing[$field] ?? null)) === true) {
				$updates[$field] = $srcValue;
			}
		}

		return $updates;
	}//end fillOnlyUpdates()

	/**
	 * Whether a stored field counts as empty: null, '' or [].
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 */
	private function isEmptyField(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmptyField()

	/**
	 * Map a shillinq product export record onto the pipelinq product schema.
	 * Protected pricing fields are excluded (REQ-PVM-007: fill-only).
	 *
	 * @param array<string,mixed> $shillinqProduct The shillinq product.
	 *
	 * @return array<string,mixed> Mapped product data for creation.
	 */
	private function mapShillinqProductToSchema(array $shillinqProduct): array {
		// Direct-map fields that align with the pipelinq product schema, then
		// the supply-master fields.
		$directMap = ['name', 'sku', 'barcode', 'type', 'status', 'unit']; // phpcs:ignore
		$mapped = array_merge(
			$this->filledFields(source: $shillinqProduct, fields: $directMap),
			$this->filledFields(source: $shillinqProduct, fields: self::PRODUCT_FILLABLE_FIELDS)
		);

		// ProductId defaults to the OR object UUID; set to '' here and let the
		// post-create fix-up (in ingestProduct) correct it once the UUID is known.
		$mapped['productId'] = '';

		return $mapped;
	}//end mapShillinqProductToSchema()

	/**
	 * The named fields a source record sets to something other than ''.
	 *
	 * @param array<string,mixed> $source The source record.
	 * @param array<int,string>   $fields The field names, in order.
	 *
	 * @return array<string,mixed>
	 */
	private function filledFields(array $source, array $fields): array {
		$filled = [];
		foreach ($fields as $field) {
			if (isset($source[$field]) === true && $source[$field] !== '') {
				$filled[$field] = $source[$field];
			}
		}

		return $filled;
	}//end filledFields()

	/**
	 * Map a shillinq vendor export record onto the pipelinq supplier schema.
	 * Financial AP fields are excluded (they go back to shillinq).
	 *
	 * @param array<string,mixed> $shillinqVendor The shillinq vendor.
	 *
	 * @return array<string,mixed> Mapped supplier data for creation.
	 */
	private function mapShillinqVendorToSchema(array $shillinqVendor): array {
		$mapped = [
			'displayName' => $shillinqVendor['name'] ?? '',
			'category' => $shillinqVendor['category'] ?? 'goods',
			'status' => 'active',
		];

		if (isset($shillinqVendor['paymentTermDays']) === true) {
			$mapped['termsOfTrade']['paymentTermDays'] = (int)$shillinqVendor['paymentTermDays'];
		}

		if (isset($shillinqVendor['leadTimeDays']) === true) {
			$mapped['leadTimeDays'] = (int)$shillinqVendor['leadTimeDays'];
		}

		return $mapped;
	}//end mapShillinqVendorToSchema()
}//end trait
