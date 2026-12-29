<?php

/**
 * The product schema carries the service catalogue fields.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/specs/product-service-catalog/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-PSC-001 against the register as the import composes it.
 *
 * The register file with every register.d fragment merged on, read through the
 * loader OpenRegister's import uses.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ProductServiceCatalogueSchemaTest extends TestCase {

	/**
	 * The catalogue fields this change adds, with their JSON Schema type.
	 *
	 * @var array<string, string>
	 */
	private const ADDED = [
		'summary'       => 'string',
		'contentBlocks' => 'array',
		'uplReference'  => 'string',
		'publishFrom'   => 'string',
		'publishUntil'  => 'string',
		'applyUrl'      => 'string',
		'channels'      => 'array',
	];

	/**
	 * The product schema as the import composes it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function product(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas']['product'] ?? null);
		$this->assertIsArray($schema, 'The product schema was not read.');

		return $schema;
	}//end product()

	/**
	 * The catalogue fields are declared with their types, and none is required.
	 *
	 * @return void
	 */
	public function testTheCatalogueFieldsAreDeclaredAndOptional(): void {
		$product = $this->product();

		foreach (self::ADDED as $field => $type) {
			$this->assertArrayHasKey($field, $product['properties'], $field);
			$this->assertSame($type, $product['properties'][$field]['type'], $field);
			$this->assertNotContains($field, (array)($product['required'] ?? []), $field);
		}

		$this->assertSame('uri', $product['properties']['uplReference']['format']);
		$this->assertSame('uri', $product['properties']['applyUrl']['format']);
		$this->assertSame('date', $product['properties']['publishFrom']['format']);
		$this->assertSame('date', $product['properties']['publishUntil']['format']);
		$this->assertSame(['online', 'desk', 'phone', 'post'], $product['properties']['channels']['items']['enum']);
		$this->assertSame(['heading', 'body'], array_keys($product['properties']['contentBlocks']['items']['properties']));
	}//end testTheCatalogueFieldsAreDeclaredAndOptional()

	/**
	 * The fields the catalogue already had keep their shape, and a service is a product type.
	 *
	 * @return void
	 */
	public function testTheExistingCatalogueFieldsAndTheServiceTypeStay(): void {
		$product = $this->product();

		$this->assertSame(expected: '1.3.0', actual: $product['version']);
		$this->assertContains('service', $product['properties']['type']['enum']);
		$this->assertSame(['label', 'price', 'validFrom', 'note'], array_keys($product['properties']['tariffs']['items']['properties']));
		$this->assertSame(['resident', 'business'], $product['properties']['audience']['items']['enum']);
	}//end testTheExistingCatalogueFieldsAndTheServiceTypeStay()

	/**
	 * A product declares its variant attributes, each a name and its allowed values; it need not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog/spec.md#requirement-a-product-keeps-attributes-and-variants-with-their-own-code-and-price
	 */
	public function testAProductDeclaresItsVariantAttributes(): void {
		$product = $this->product();
		$attributes = $product['properties']['variantAttributes'];

		$this->assertSame(expected: 'array', actual: $attributes['type']);
		$this->assertSame(expected: ['name', 'values'], actual: $attributes['items']['required']);
		$this->assertSame(expected: 'string', actual: $attributes['items']['properties']['values']['items']['type']);
		$this->assertNotContains(needle: 'variantAttributes', haystack: ($product['required'] ?? []));
	}//end testAProductDeclaresItsVariantAttributes()

	/**
	 * The UPL list is a lookup in the pipelinq register, and the product form picks
	 * uplReference from it by URI, falling back to a free URI while the list is empty.
	 *
	 * @return void
	 */
	public function testTheUplReferenceIsPickedFromTheImportedList(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();

		$this->assertContains('uplProduct', $register['components']['registers']['pipelinq']['schemas']);
		$this->assertContains('product', $register['components']['registers']['pipelinq']['schemas']);

		$lookup = $register['components']['schemas']['uplProduct'];
		$this->assertSame(['name', 'uri'], $lookup['required']);
		$this->assertSame(['resident', 'business'], $lookup['properties']['audience']['items']['enum']);
		$this->assertArrayNotHasKey('authorization', $lookup, 'The lookup follows the register\'s staff read.');

		$this->assertSame(
			['register' => 'pipelinq', 'schema' => 'uplProduct', 'valueField' => 'uri', 'labelField' => 'name', 'hideWhenEmpty' => true],
			$this->product()['properties']['uplReference']['x-options-from']
		);
		$this->assertSame('uri', $this->product()['properties']['uplReference']['format']);
	}//end testTheUplReferenceIsPickedFromTheImportedList()
}//end class
