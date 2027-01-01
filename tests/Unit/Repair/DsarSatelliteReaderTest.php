<?php

/**
 * Pipelinq DsarSatelliteReaderTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\DsarMigrationSource;
use OCA\Pipelinq\Repair\DsarSatelliteReader;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * An object service that answers findAll with the rows of the filtered schema.
 */
class DsarSatelliteReaderFakeObjectService {

	/**
	 * The rows by schema id.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	public array $rows = [];

	/**
	 * Whether findAll throws.
	 *
	 * @var boolean
	 */
	public bool $failing = false;

	/**
	 * The filters of every findAll call.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $calls = [];

	/**
	 * Find the rows of a schema.
	 *
	 * @param array<string, mixed> $config The filters and limit.
	 *
	 * @return array<int, mixed>
	 */
	public function findAll(array $config): array {
		$this->calls[] = $config;
		if ($this->failing === true) {
			throw new \RuntimeException('findAll failed');
		}

		return ($this->rows[(string)$config['filters']['schema']] ?? []);
	}//end findAll()
}//end class

/**
 * The satellites of the AVG verzoeken are indexed by their parent for the migration.
 *
 * @covers \OCA\Pipelinq\Repair\DsarSatelliteReader
 * @uses   \OCA\Pipelinq\Repair\DsarMigrationSource
 * @uses   \OCA\Pipelinq\Repair\DsarSatelliteSchema
 *
 * @spec openspec/specs/avg-verzoeken-workflow/spec.md
 */
class DsarSatelliteReaderTest extends TestCase {

	/**
	 * The object service behind the source.
	 *
	 * @var DsarSatelliteReaderFakeObjectService
	 */
	private DsarSatelliteReaderFakeObjectService $objects;

	/**
	 * Set up the fake object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = new DsarSatelliteReaderFakeObjectService();
	}//end setUp()

	/**
	 * A reader over the schemas the config names.
	 *
	 * @param array<string, string> $schemas The schema config keys and their ids.
	 *
	 * @return DsarSatelliteReader
	 */
	private function reader(array $schemas): DsarSatelliteReader {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($schemas[$key] ?? $default)
		);

		return new DsarSatelliteReader(appConfig: $config);
	}//end reader()

	/**
	 * A reader over all three satellite schemas.
	 *
	 * @return DsarSatelliteReader
	 */
	private function allSchemas(): DsarSatelliteReader {
		return $this->reader(schemas: ['bewijsItem_schema' => 'bw', 'redactieActie_schema' => 'rd', 'weigering_schema' => 'wg']);
	}//end allSchemas()

	/**
	 * The source the reader reads from.
	 *
	 * @return DsarMigrationSource
	 */
	private function source(): DsarMigrationSource {
		return new DsarMigrationSource(objectService: $this->objects, registerId: 'reg', requestSchema: 'avg');
	}//end source()

	/**
	 * Evidence and redactions are grouped by their parent, the denial keeps the first per verzoek.
	 *
	 * @return void
	 */
	public function testTheSatellitesAreIndexedByTheirParent(): void {
		$this->objects->rows = [
			'bw' => [
				['id' => 'b1', 'requestId' => 'v1'],
				['id' => 'b2', 'requestId' => 'v1'],
				['id' => 'b3', 'requestId' => 'v2'],
				['id' => 'b4', 'requestId' => ''],
				'not a row',
			],
			'rd' => [['id' => 'r1', 'bewijsItemId' => 'b1']],
			'wg' => [['id' => 'w1', 'requestId' => 'v1'], ['id' => 'w2', 'requestId' => 'v1']],
		];

		$satellites = $this->allSchemas()->read(source: $this->source());

		$evidence = ['v1' => [['id' => 'b1', 'requestId' => 'v1'], ['id' => 'b2', 'requestId' => 'v1']], 'v2' => [['id' => 'b3', 'requestId' => 'v2']]];
		self::assertSame(expected: $evidence, actual: $satellites['bewijs']);
		self::assertSame(expected: ['b1' => [['id' => 'r1', 'bewijsItemId' => 'b1']]], actual: $satellites['redactie']);
		self::assertSame(expected: ['v1' => ['id' => 'w1', 'requestId' => 'v1']], actual: $satellites['weigering']);
		self::assertSame(expected: ['filters' => ['register' => 'reg', 'schema' => 'bw'], 'limit' => 10000], actual: $this->objects->calls[0]);
	}//end testTheSatellitesAreIndexedByTheirParent()

	/**
	 * A schema that is not provisioned, or whose read fails, gives an empty index.
	 *
	 * @return void
	 */
	public function testAnAbsentOrFailingSchemaGivesAnEmptyIndex(): void {
		$empty = ['bewijs' => [], 'redactie' => [], 'weigering' => []];
		self::assertSame(expected: $empty, actual: $this->reader(schemas: [])->read(source: $this->source()));
		self::assertSame(expected: [], actual: $this->objects->calls);

		$this->objects->failing = true;
		$reader = $this->allSchemas();
		self::assertSame(expected: $empty, actual: $reader->read(source: $this->source()));
	}//end testAnAbsentOrFailingSchemaGivesAnEmptyIndex()
}//end class
