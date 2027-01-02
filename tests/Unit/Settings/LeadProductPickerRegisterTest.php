<?php

/**
 * Guards the lead line item's product picker: it lists active products only.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class LeadProductPickerRegisterTest extends TestCase {

	/**
	 * The picker on a lead line is scoped to products whose status is active.
	 *
	 * @spec openspec/specs/lead-product-link/spec.md
	 *
	 * @return void
	 */
	public function testLeadProductPickerListsActiveProductsOnly(): void {
		$file = dirname(__DIR__, 3) . '/lib/Settings/pipelinq_register.json';
		$register = json_decode((string)file_get_contents($file), true);
		$product = $register['components']['schemas']['leadProduct']['properties']['product'];

		$this->assertSame('product', $product['$ref']);
		$this->assertSame(['status' => 'active'], $product['x-relation-filter']);
		$this->assertContains('active', $register['components']['schemas']['product']['properties']['status']['enum']);
	}//end testLeadProductPickerListsActiveProductsOnly()

	/**
	 * The lead's line table ends in a grand-total row read from the lead's value.
	 *
	 * @spec openspec/specs/lead-product-link/spec.md
	 *
	 * @return void
	 */
	public function testLeadLinesTableShowsGrandTotal(): void {
		$file = dirname(__DIR__, 3) . '/src/manifest.json';
		$manifest = json_decode((string)file_get_contents($file), true);
		$found = null;
		$walk = static function (mixed $node) use (&$walk, &$found): void {
			if (is_array($node) === false) {
				return;
			}

			if (($node['id'] ?? null) === 'lead-lines' && ($node['type'] ?? null) === 'object-list') {
				$found = $node;
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		$walk($manifest);

		$this->assertNotNull($found);
		$totals = $found['content']['totals'];
		$this->assertSame('value', $totals[0]['path']);
		$this->assertSame('currency', $totals[0]['format']);
	}//end testLeadLinesTableShowsGrandTotal()
}//end class
