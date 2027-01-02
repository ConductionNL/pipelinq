<?php

/**
 * DemoJourneySeeder::remove: nothing to remove, rows without an id, a flow left in place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\Demo\DemoJourneySeeder;
use OCA\Pipelinq\Service\Demo\DemoSeedValues;
use OCA\Pipelinq\Service\Marketing\JourneyService;
use OCA\Pipelinq\Service\Marketing\ListObjectStore;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoJourneySeeder::class)]
class DemoJourneySeederCoverageTest extends TestCase {

	/**
	 * Definitions without the demo marker remove nothing and read nothing.
	 *
	 * @return void
	 */
	public function testNoDemoNamesRemovesNothing(): void {
		$journeys = $this->createMock(JourneyService::class);
		$journeys->expects($this->never())->method('listJourneys');

		$seeder = new DemoJourneySeeder(
			$journeys,
			$this->createMock(ListObjectStore::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(DemoSeedValues::class),
			$this->createMock(LoggerInterface::class)
		);

		self::assertSame(['journeys' => 0, 'runs' => 0], $seeder->remove([['data' => ['name' => 'Echte reis']]]));
	}//end testNoDemoNamesRemovesNothing()

	/**
	 * A demo journey without an id is skipped, one without a flow has none deleted; a flow the engine cannot delete is logged and left.
	 *
	 * @return void
	 */
	public function testRowWithoutIdSkippedAndFlowFailureLogged(): void {
		$name = DemoSeedValues::DEMO_PREFIX.'Welkom';
		$journeys = $this->createMock(JourneyService::class);
		$journeys->method('listJourneys')->willReturn([
			['name' => $name],
			['name' => $name, 'id' => 'j1', 'flowUuid' => 'f1'],
			['name' => $name, 'id' => 'j2'],
		]);
		$journeys->method('runsFor')->willReturn([]);
		$store = $this->createMock(ListObjectStore::class);
		$store->method('schemaSlug')->willReturnArgument(1);
		$store->method('idOf')->willReturnCallback(static fn (array $payload): string => (string)($payload['id'] ?? ''));
		$deleted = [];
		$store->method('delete')->willReturnCallback(static function (string $schemaSlug, string $id) use (&$deleted): bool {
			$deleted[] = [$schemaSlug, $id];
			return true;
		});
		$flows = new class {
			/**
			 * @param string $uuid The flow.
			 *
			 * @return void
			 */
			public function delete(string $uuid): void {
				throw new RuntimeException('flow engine down');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(JourneyService::FLOW_SERVICE)->willReturn($flows);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Pipelinq demo seed: left a demo journey flow in place',
			['flowUuid' => 'f1', 'exception' => 'flow engine down']
		);

		$seeder = new DemoJourneySeeder($journeys, $store, $container, $this->createMock(DemoSeedValues::class), $logger);

		self::assertSame(['journeys' => 2, 'runs' => 0], $seeder->remove([['data' => ['name' => $name]]]));
		self::assertSame([[JourneyService::JOURNEY_SCHEMA, 'j1'], [JourneyService::JOURNEY_SCHEMA, 'j2']], $deleted);
	}//end testRowWithoutIdSkippedAndFlowFailureLogged()
}//end class
