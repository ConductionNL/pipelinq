<?php

/**
 * The lead line schema refuses a quantity below 0.01.
 *
 * Pipelinq writes lead lines through OpenRegister, which validates the saved object against
 * the schema, so the refusal is the schema's own `minimum`, read here from the register
 * configuration OpenRegister receives (the monolith with every fragment merged on top).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/lead-product-link/spec.md#scenario-negative-quantity-prevention
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class LeadProductQuantityConstraintTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The leadProduct schema as OpenRegister receives it, fragments merged over the monolith.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function leadProductSchema(): array {
		$fragments = glob(pattern: self::SETTINGS . '/register.d/*.json');
		sort(array: $fragments);
		$schema = [];
		foreach (array_merge([self::SETTINGS . '/pipelinq_register.json'], $fragments) as $file) {
			$register = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
			$schema   = array_replace_recursive($schema, ($register['components']['schemas']['leadProduct'] ?? []));
		}

		return $schema;
	}//end leadProductSchema()

	/**
	 * A quantity is a number of at least 0.01 and is required, so 0 and -1 are refused on save.
	 *
	 * @return void
	 */
	public function testQuantityIsRequiredAndAtLeastACent(): void {
		$schema   = $this->leadProductSchema();
		$quantity = $schema['properties']['quantity'];

		$this->assertSame(expected: 'number', actual: $quantity['type']);
		$this->assertSame(expected: 0.01, actual: $quantity['minimum']);
		$this->assertContains(needle: 'quantity', haystack: $schema['required']);
	}//end testQuantityIsRequiredAndAtLeastACent()
}//end class
