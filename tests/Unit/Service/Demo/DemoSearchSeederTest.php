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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Without both a demo property and a demo source nothing is seeded or removed.
 */
#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoSearchSeeder::class)]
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

	/**
	 * A seeder over a store that holds the given rows and targets and records its saves.
	 *
	 * @param array<int, array<string, mixed>> $rows    The demo rows already stored.
	 * @param array<int, array<string, mixed>> $targets The targets already stored.
	 * @param array<int, array<string, mixed>> $saved   Filled with every saved payload.
	 *
	 * @return DemoSearchSeeder
	 */
	private function seederOver(array $rows, array $targets, array &$saved): DemoSearchSeeder {
		$store = $this->createMock(ListObjectStore::class);
		$store->method('schemaSlug')->willReturnCallback(
			static fn (string $key, string $default): string => $default
		);
		$store->method('findAll')->willReturnCallback(
			static fn (string $schemaSlug, array $filters = []): array => ($filters === [] ? $targets : $rows)
		);
		$store->method('save')->willReturnCallback(
			static function (string $schemaSlug, array $payload) use (&$saved): array {
				$saved[] = $payload;
				return $payload;
			}
		);
		$values = $this->createMock(DemoSeedValues::class);
		$values->method('resolvePlaceholders')->willReturnArgument(0);

		return new DemoSearchSeeder(store: $store, values: $values);
	}//end seederOver()

	/**
	 * Rows and targets are written, and the click rate is derived.
	 *
	 * @return void
	 */
	public function testSeedWritesRowsAndTargets(): void {
		$saved  = [];
		$seeder = $this->seederOver(rows: [], targets: [], saved: $saved);
		$search = [
			'property' => 'sc-domain:x.nl',
			'source'   => 'demo',
			'rows'     => [['query' => 'crm', 'clicks' => 5, 'impressions' => 100]],
			'targets'  => [['data' => ['notes' => 'demo target']]],
		];

		$counts = $seeder->seed(search: $search);

		$this->assertSame(['rows' => 1, 'targets' => 1, 'skipped' => 0], $counts);
		$this->assertSame(0.05, $saved[0]['ctr']);
		$this->assertSame('sc-domain:x.nl', $saved[1]['property']);
	}//end testSeedWritesRowsAndTargets()

	/**
	 * Stored demo rows and a stored target note are skipped, not written twice.
	 *
	 * @return void
	 */
	public function testSeedSkipsWhatIsAlreadyThere(): void {
		$saved  = [];
		$seeder = $this->seederOver(rows: [['query' => 'old']], targets: [['notes' => 'demo target']], saved: $saved);
		$search = [
			'property' => 'sc-domain:x.nl',
			'source'   => 'demo',
			'rows'     => [['query' => 'crm']],
			'targets'  => [['data' => ['notes' => 'demo target']]],
		];

		$counts = $seeder->seed(search: $search);

		$this->assertSame(['rows' => 0, 'targets' => 0, 'skipped' => 2], $counts);
		$this->assertSame([], $saved);
	}//end testSeedSkipsWhatIsAlreadyThere()
}//end class
