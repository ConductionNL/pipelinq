<?php

/**
 * Shared labels are stored by name on the items that carry them.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.conduction.nl
 *
 * @spec openspec/specs/shared-labels/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * Deleting a label object must leave its name on the leads and clients.
 *
 * @spec openspec/specs/shared-labels/spec.md
 */
class SharedLabelsStoredByNameTest extends TestCase {

	/**
	 * The composed register's schemas.
	 *
	 * @return array<string, mixed>
	 */
	private function schemas(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schemas  = ($register['components']['schemas'] ?? null);
		$this->assertIsArray(actual: $schemas, message: 'The register schemas were not read.');

		return $schemas;
	}//end schemas()

	/**
	 * A lead and a client keep a label as its plain name, not as a reference to
	 * the label object, so removing the object takes nothing off the item.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-labels/spec.md#requirement-an-administrator-manages-the-labels-on-beheer-marketing
	 */
	public function testItemsStoreTheLabelNameNotAReference(): void {
		$schemas = $this->schemas();

		foreach (['lead', 'client'] as $slug) {
			$labels = $schemas[$slug]['properties']['labels'] ?? null;
			$this->assertIsArray(actual: $labels, message: $slug.' has no labels property.');
			$this->assertSame(expected: 'array', actual: $labels['type'], message: $slug);
			$this->assertSame(expected: 'string', actual: $labels['items']['type'], message: $slug.' stores a label as a string.');
			foreach (['$ref', 'inversedBy', 'onDelete', 'objectConfiguration', 'cascade'] as $key) {
				$this->assertArrayNotHasKey(key: $key, array: $labels['items'], message: $slug.' labels must not carry '.$key);
				$this->assertArrayNotHasKey(key: $key, array: $labels, message: $slug.' labels must not carry '.$key);
			}

			$this->assertSame(expected: 'itemLabel', actual: $labels['items']['x-options-from']['schema'], message: $slug);
			$this->assertSame(expected: 'name', actual: $labels['items']['x-options-from']['valueField'], message: $slug.' stores the name.');
		}
	}//end testItemsStoreTheLabelNameNotAReference()

	/**
	 * The label object points at no item either, so there is nothing for a
	 * delete to cascade over.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-labels/spec.md#requirement-an-administrator-manages-the-labels-on-beheer-marketing
	 */
	public function testTheLabelObjectCascadesNowhere(): void {
		$label = $this->schemas()['itemLabel'] ?? null;
		$this->assertIsArray(actual: $label, message: 'The itemLabel schema was not read.');

		foreach (($label['properties'] ?? []) as $name => $property) {
			foreach (['$ref', 'inversedBy', 'onDelete', 'cascade'] as $key) {
				$this->assertArrayNotHasKey(key: $key, array: $property, message: 'itemLabel.'.$name.' must not carry '.$key);
			}
		}
	}//end testTheLabelObjectCascadesNowhere()
}//end class
