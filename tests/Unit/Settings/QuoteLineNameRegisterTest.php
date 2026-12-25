<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.app
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * A quote line is named after itself, its product or its description, so a
 * line row never shows the line's uuid as its title.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */
class QuoteLineNameRegisterTest extends TestCase {
	/**
	 * The merged register's salesQuoteLine schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema;

	/**
	 * Load the register as the app imports it (base file plus register.d).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$config       = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$this->schema = $config['components']['schemas']['salesQuoteLine'];
	}//end setUp()

	/**
	 * The name is a template that tries name, then product, then description.
	 *
	 * @return void
	 */
	public function testQuoteLineIsNamedAfterItsNameProductOrDescription(): void {
		$this->assertSame(
			expected: '{{ name | product | description }}',
			actual: $this->schema['configuration']['objectNameField'] ?? null
		);
	}//end testQuoteLineIsNamedAfterItsNameProductOrDescription()

	/**
	 * Every field the template names exists, and product is the relation the
	 * template resolves to the product's own name.
	 *
	 * @return void
	 */
	public function testTemplateFieldsExistAndProductIsARelation(): void {
		foreach (['name', 'product', 'description'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $this->schema['properties'], message: $field);
		}

		$this->assertSame(expected: 'product', actual: $this->schema['properties']['product']['$ref'] ?? null);
	}//end testTemplateFieldsExistAndProductIsARelation()

	/**
	 * The fragment leaves the schema's properties and other configuration intact.
	 *
	 * @return void
	 */
	public function testPropertiesAreKept(): void {
		foreach (['quote', 'kind', 'quantity', 'unitPrice', 'total', 'sortOrder', 'variantSku'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $this->schema['properties'], message: $field);
		}
	}//end testPropertiesAreKept()
}//end class
