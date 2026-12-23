<?php

/**
 * Pipelinq VendorMasterLookup.
 *
 * Finds the pipelinq product or supplier an ingested shillinq record matches.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/product-vendor-master/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

/**
 * The lookups one vendor-master ingest makes against OpenRegister; used only
 * inside IngestProductVendorMaster.
 *
 * @spec openspec/specs/product-vendor-master/spec.md
 */
final class VendorMasterLookup {
	/**
	 * Constructor.
	 *
	 * @param mixed $objectService OpenRegister's ObjectService.
	 */
	public function __construct(
		private readonly mixed $objectService,
	) {
	}//end __construct()

	/**
	 * Find an existing pipelinq product by sku, then by barcode.
	 *
	 * @param array{register: string, schema: string, product: array<string, mixed>} $lookup Where to look, and the shillinq product to match.
	 *
	 * @return array<string,mixed>|null The first matching product, or null.
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	public function productBySku(array $lookup): ?array {
		$product = $lookup['product'];
		$keys = ['sku' => (string)($product['sku'] ?? ''), 'barcode' => (string)($product['barcode'] ?? '')];
		foreach (array_filter($keys) as $field => $value) {
			$found = $this->first(
				filters: [$field => $value, 'register' => $lookup['register'], 'schema' => $lookup['schema']]
			);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end productBySku()

	/**
	 * The supplier already stored for a contactsUid, if any.
	 *
	 * @param SupplierTarget $target      The supplier store.
	 * @param string         $contactsUid The vendor's contactsUid.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/product-vendor-master/spec.md
	 */
	public function supplier(SupplierTarget $target, string $contactsUid): ?array {
		return $this->first(
			filters: [
				'contactsUid' => $contactsUid,
				'register' => $target->registerId,
				'schema' => $target->schemaId,
			]
		);
	}//end supplier()

	/**
	 * The first object a filter set finds, as an array.
	 *
	 * @param array<string, mixed> $filters The findAll filters.
	 *
	 * @return array<string,mixed>|null The first object, or null when none matches.
	 */
	private function first(array $filters): ?array {
		$results = $this->objectService->findAll(config: ['filters' => $filters, 'limit' => 1, 'offset' => 0]);
		if (empty($results) === true) {
			return null;
		}

		return self::rowArray(row: reset($results));
	}//end first()

	/**
	 * A found row as an array: serialised when it is an entity, cast otherwise.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>
	 */
	private static function rowArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return (array)$row;
	}//end rowArray()
}//end class
