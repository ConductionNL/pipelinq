<?php

/**
 * Unit tests for the IngestFieldMapping trait: fill-only updates and the shillinq product and vendor mapping.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Mapping helper of the product and vendor ingest repair, no functional requirement of its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\IngestFieldMapping;
use PHPUnit\Framework\TestCase;

/**
 * The field rules of the product and vendor ingest: master data is only ever filled, never overwritten.
 */
class IngestFieldMappingTest extends TestCase {

	/**
	 * A host with small fillable lists, exposing the trait's methods.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class () {
			use IngestFieldMapping;

			private const PRODUCT_FILLABLE_FIELDS = ['gtin', 'manufacturer'];

			private const SUPPLIER_FILLABLE_FIELDS = ['displayName', 'category'];

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}

	/**
	 * Only fields that are empty in the existing record are filled, from non-empty source values.
	 *
	 * @return void
	 */
	public function testProductFillOnlyFillsEmptyFields(): void {
		$updates = $this->host()->call(
			'buildProductFillPayload',
			['gtin' => '', 'manufacturer' => 'Acme'],
			['gtin' => '8712345', 'manufacturer' => 'Other', 'name' => 'ignored']
		);

		$this->assertSame(['gtin' => '8712345'], $updates);
	}

	/**
	 * An empty list, null or missing field counts as empty, a zero does not.
	 *
	 * @return void
	 */
	public function testEmptinessOfAField(): void {
		$host = $this->host();

		$this->assertTrue($host->call('isEmptyField', null));
		$this->assertTrue($host->call('isEmptyField', ''));
		$this->assertTrue($host->call('isEmptyField', []));
		$this->assertFalse($host->call('isEmptyField', 0));
		$this->assertFalse($host->call('isEmptyField', '0'));
	}

	/**
	 * A source without a value (null, empty or absent) never overwrites or fills anything.
	 *
	 * @return void
	 */
	public function testSupplierFillIgnoresEmptySourceValues(): void {
		$updates = $this->host()->call(
			'buildSupplierFillPayload',
			[],
			['displayName' => '', 'category' => null]
		);

		$this->assertSame([], $updates);
	}

	/**
	 * A supplier field missing from the existing record is filled.
	 *
	 * @return void
	 */
	public function testSupplierFillFillsMissingField(): void {
		$updates = $this->host()->call('buildSupplierFillPayload', ['displayName' => 'Kept'], ['displayName' => 'New', 'category' => 'goods']);

		$this->assertSame(['category' => 'goods'], $updates);
	}

	/**
	 * A product maps its direct and fillable fields without empty ones, and gets an empty product id.
	 *
	 * @return void
	 */
	public function testProductMapsFilledFieldsAndBlanksTheProductId(): void {
		$mapped = $this->host()->call('mapShillinqProductToSchema', [
			'name' => 'Chair',
			'sku' => 'CH-1',
			'barcode' => '',
			'gtin' => '8712345',
			'manufacturer' => null,
			'productId' => 'from-source',
		]);

		$this->assertSame(['name' => 'Chair', 'sku' => 'CH-1', 'gtin' => '8712345', 'productId' => ''], $mapped);
	}

	/**
	 * A vendor maps its name, defaults its category to goods and always starts active.
	 *
	 * @return void
	 */
	public function testVendorDefaults(): void {
		$this->assertSame(
			['displayName' => '', 'category' => 'goods', 'status' => 'active'],
			$this->host()->call('mapShillinqVendorToSchema', [])
		);
	}

	/**
	 * Payment and lead time arrive as whole numbers, nested where the schema nests them.
	 *
	 * @return void
	 */
	public function testVendorTermsAreWholeNumbers(): void {
		$mapped = $this->host()->call('mapShillinqVendorToSchema', [
			'name' => 'Supplier BV',
			'category' => 'services',
			'paymentTermDays' => '30',
			'leadTimeDays' => 4.0,
		]);

		$this->assertSame(
			['displayName' => 'Supplier BV', 'category' => 'services', 'status' => 'active', 'termsOfTrade' => ['paymentTermDays' => 30], 'leadTimeDays' => 4],
			$mapped
		);
	}
}//end class
