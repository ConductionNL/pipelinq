<?php

/**
 * Unit tests for DemoSearchSeeder's guard on an incomplete search section.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\Demo\DemoSearchSeeder;
use OCA\Pipelinq\Service\Demo\DemoSeedValues;
use OCA\Pipelinq\Service\Marketing\ListObjectStore;
use PHPUnit\Framework\TestCase;

/**
 * Without both a demo property and a demo source nothing is seeded or removed.
 *
 * @covers \OCA\Pipelinq\Service\Demo\DemoSearchSeeder
 */
class DemoSearchSeederTest extends TestCase {

	/**
	 * A seeder over a store that must never be touched.
	 *
	 * @return DemoSearchSeeder
	 */
	private function untouchedSeeder(): DemoSearchSeeder {
		$store = $this->createMock(ListObjectStore::class);
		$store->expects($this->never())->method('findAll');
		$store->expects($this->never())->method('save');
		$store->expects($this->never())->method('delete');

		return new DemoSearchSeeder(store: $store, values: $this->createMock(DemoSeedValues::class));
	}//end untouchedSeeder()

	/**
	 * A section missing its property or its source seeds nothing.
	 *
	 * @return void
	 */
	public function testSeedWithoutPropertyOrSourceSeedsNothing(): void {
		$seeder = $this->untouchedSeeder();

		$this->assertSame(['rows' => 0, 'targets' => 0, 'skipped' => 0], $seeder->seed(search: ['source' => 'demo']));
		$this->assertSame(['rows' => 0, 'targets' => 0, 'skipped' => 0], $seeder->seed(search: ['property' => 'sc-domain:x.nl']));
	}//end testSeedWithoutPropertyOrSourceSeedsNothing()

	/**
	 * A section missing its property or its source removes nothing.
	 *
	 * @return void
	 */
	public function testRemoveWithoutPropertyOrSourceRemovesNothing(): void {
		$seeder = $this->untouchedSeeder();

		$this->assertSame(['rows' => 0, 'targets' => 0], $seeder->remove(search: []));
		$this->assertSame(['rows' => 0, 'targets' => 0], $seeder->remove(search: ['property' => 'sc-domain:x.nl', 'source' => '']));
	}//end testRemoveWithoutPropertyOrSourceRemovesNothing()
}//end class
