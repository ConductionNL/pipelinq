<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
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

/**
 * The refund seed objects each carry a unique slug, so OpenRegister's
 * slug-matched import writes every one once however often the repair step runs.
 *
 * @spec openspec/changes/archive/2026-05-31-pos-refund-return/tasks.md#8.8
 */
class RefundSeedSlugsTest extends TestCase {

	/**
	 * Read the seed objects of the register configuration that belong to a refund schema.
	 *
	 * @return array<int, array<string, mixed>> The `@self` blocks of the refund seed objects.
	 */
	private function refundSeeds(): array {
		$path = dirname(path: __DIR__, levels: 3) . '/lib/Settings/pipelinq_register.json';
		$config = json_decode(json: (string)file_get_contents(filename: $path), associative: true, flags: JSON_THROW_ON_ERROR);

		$seeds = [];
		foreach ($config['components']['objects'] as $object) {
			$self = ($object['@self'] ?? []);
			if (str_contains(haystack: strtolower(string: (string)($self['schema'] ?? '')), needle: 'refund') === true) {
				$seeds[] = $self;
			}
		}

		return $seeds;
	}//end refundSeeds()

	public function testTheRefundSeedExists(): void {
		$this->assertNotEmpty(actual: $this->refundSeeds());
	}//end testTheRefundSeedExists()

	public function testEveryRefundSeedObjectHasASlug(): void {
		foreach ($this->refundSeeds() as $self) {
			$this->assertNotSame(expected: '', actual: trim(string: (string)($self['slug'] ?? '')), message: 'a refund seed object has no slug');
		}
	}//end testEveryRefundSeedObjectHasASlug()

	public function testRefundSeedSlugsAreUniquePerSchema(): void {
		$keys = [];
		foreach ($this->refundSeeds() as $self) {
			$keys[] = $self['register'] . '/' . $self['schema'] . '/' . $self['slug'];
		}

		$this->assertSame(expected: count(value: $keys), actual: count(value: array_unique(array: $keys)), message: 'two refund seed objects share a slug');
	}//end testRefundSeedSlugsAreUniquePerSchema()
}//end class
