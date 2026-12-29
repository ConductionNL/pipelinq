<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Alert;

use OCA\Pipelinq\Service\Alert\OpenPipelineValue;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Sums the value of the open leads of the configured register and schema.
 */
#[CoversClass(\OCA\Pipelinq\Service\Alert\OpenPipelineValue::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class OpenPipelineValueTest extends TestCase {

	/**
	 * Build the reader over this config and an ObjectService answering these rows.
	 *
	 * @param array<string, string> $config The app config.
	 * @param array<int, mixed>     $rows   The rows OpenRegister answers.
	 * @param array<int, mixed>     $query  Receives the query sent.
	 *
	 * @return OpenPipelineValue
	 */
	private function reader(array $config, array $rows, array &$query = []): OpenPipelineValue {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$objects = new class($rows, $query) {
			/**
			 * @param array<int, mixed> $rows  The rows.
			 * @param array<int, mixed> $query The query sink.
			 */
			public function __construct(private array $rows, private array &$query) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				$this->query[] = $config;
				return $this->rows;
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new OpenPipelineValue(container: $container, appConfig: $appConfig, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end reader()

	/**
	 * Array rows and entity rows are summed; a lead without a value counts 0.
	 *
	 * @return void
	 */
	public function testSumsTheValueOfTheOpenLeads(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['value' => 2500.5];
			}
		};
		$query = [];
		$total = $this->reader(
			config: ['register' => '7', 'lead_schema' => '12'],
			rows: [['value' => 1000], ['value' => '500'], ['title' => 'no value'], $entity],
			query: $query
		)->total();

		$this->assertSame(expected: 4000.5, actual: $total);
		$this->assertSame(expected: ['register' => '7', 'schema' => '12', 'status' => 'open'], actual: $query[0]['filters']);
	}//end testSumsTheValueOfTheOpenLeads()

	/**
	 * Without a register or lead schema the value is 0 and OpenRegister is not asked.
	 *
	 * @return void
	 */
	public function testUnconfiguredIsZero(): void {
		$query = [];
		$this->assertSame(expected: 0.0, actual: $this->reader(config: ['register' => '7'], rows: [['value' => 9]], query: $query)->total());
		$this->assertSame(expected: [], actual: $query);
	}//end testUnconfiguredIsZero()

	/**
	 * Rows that cannot be read as fields (a scalar, an object without jsonSerialize, a
	 * serialisation that is not an array) count 0.
	 *
	 * @return void
	 */
	public function testUnreadableRowsCountZero(): void {
		$scalarJson = new class {
			/**
			 * @return string
			 */
			public function jsonSerialize(): string {
				return '{"value":99}';
			}
		};

		$total = $this->reader(
			config: ['register' => '7', 'lead_schema' => '12'],
			rows: [['value' => 10], 'garbage', new \stdClass(), $scalarJson]
		)->total();

		$this->assertSame(expected: 10.0, actual: $total);
	}//end testUnreadableRowsCountZero()
}//end class
