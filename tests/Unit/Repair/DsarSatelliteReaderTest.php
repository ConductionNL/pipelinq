<?php

/**
 * Tests of the DsarSatelliteReader.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\DsarMigrationSource;
use OCA\Pipelinq\Repair\DsarSatelliteReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The satellites are grouped by their real parent, tolerate absent schemas and failed reads.
 *
 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-017-migration-of-existing-avgverzoek-data-to-or
 */
#[CoversClass(DsarSatelliteReader::class)]
#[UsesClass(DsarMigrationSource::class)]
final class DsarSatelliteReaderTest extends TestCase {

	/**
	 * Build a source whose objectService answers per schema id.
	 *
	 * @param array<string, mixed> $bySchema Rows (or a Throwable) per schema id.
	 *
	 * @return DsarMigrationSource The source.
	 */
	private function source(array $bySchema): DsarMigrationSource {
		$service = new class ($bySchema) {
			/** @param array<string, mixed> $bySchema Answers per schema id. */
			public function __construct(private array $bySchema) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return mixed The answer.
			 */
			public function findAll(array $config): mixed {
				$answer = $this->bySchema[$config['filters']['schema']] ?? [];
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		};
		return new DsarMigrationSource(objectService: $service, registerId: 'reg', requestSchema: 'req');
	}

	/**
	 * Build a reader whose app config maps the satellite keys to schema ids.
	 *
	 * @param array<string, string> $ids Schema id per config key.
	 *
	 * @return DsarSatelliteReader The reader.
	 */
	private function reader(array $ids): DsarSatelliteReader {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($ids[$key] ?? $default)
		);
		return new DsarSatelliteReader(appConfig: $config);
	}

	/**
	 * Evidence and redactions are lists per parent, a refusal keeps the first row only.
	 *
	 * @return void
	 */
	public function testSatellitesAreGroupedByTheirParent(): void {
		$reader = $this->reader(['bewijsItem_schema' => 'b', 'redactieActie_schema' => 'r', 'weigering_schema' => 'w']);
		$source = $this->source(
			[
				'b' => [['requestId' => 'v1', 'n' => 1], ['requestId' => 'v1', 'n' => 2], ['requestId' => '', 'n' => 3], 'junk'],
				'r' => [['bewijsItemId' => 'b1', 'n' => 4]],
				'w' => [['requestId' => 'v1', 'n' => 5], ['requestId' => 'v1', 'n' => 6]],
			]
		);

		$result = $reader->load(source: $source);

		$this->assertSame([1, 2], array_column($result['bewijs']['v1'], 'n'));
		$this->assertCount(1, $result['bewijs']);
		$this->assertSame(4, $result['redactie']['b1'][0]['n']);
		$this->assertSame(5, $result['weigering']['v1']['n']);
	}

	/**
	 * An unprovisioned schema and a failing read both give an empty store.
	 *
	 * @return void
	 */
	public function testAbsentSchemaAndFailedReadGiveEmptyStores(): void {
		$reader = $this->reader(['bewijsItem_schema' => 'b', 'weigering_schema' => 'w']);
		$source = $this->source(['b' => new \RuntimeException('down'), 'w' => 'not a list']);

		$this->assertSame(['bewijs' => [], 'redactie' => [], 'weigering' => []], $reader->load(source: $source));
	}
}//end class
