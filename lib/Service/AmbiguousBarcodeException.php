<?php

/**
 * Pipelinq - a barcode that more than one product carries.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Exception;

/**
 * Thrown when a scanned barcode belongs to more than one product, so the till
 * asks the cashier instead of taking the first match.
 *
 * @spec openspec/specs/pos-barcode-scan/spec.md
 */
class AmbiguousBarcodeException extends Exception {
	/**
	 * Constructor.
	 *
	 * @param string                           $barcode  The scanned barcode.
	 * @param array<int, array<string, mixed>> $products The products that carry it.
	 *
	 * @spec exclude exception type: carries a failure mode, not a behaviour a requirement
	 *   can specify
	 */
	public function __construct(
		private string $barcode,
		private array $products,
	) {
		parent::__construct(message: 'More than one product carries this barcode');
	}//end __construct()

	/**
	 * The scanned barcode.
	 *
	 * @return string The barcode.
	 * @spec exclude exception type: carries a failure mode, not a behaviour a requirement
	 *   can specify
	 */
	public function getBarcode(): string {
		return $this->barcode;
	}//end getBarcode()

	/**
	 * The products that carry the barcode, as id and name.
	 *
	 * @return array<int, array{id: string, name: string}> The products.
	 * @spec exclude exception type: carries a failure mode, not a behaviour a requirement
	 *   can specify
	 */
	public function getProducts(): array {
		$named = [];
		foreach ($this->products as $product) {
			$named[] = [
				'id' => (string)($product['id'] ?? $product['uuid'] ?? ''),
				'name' => (string)($product['name'] ?? ''),
			];
		}

		return $named;
	}//end getProducts()
}//end class
