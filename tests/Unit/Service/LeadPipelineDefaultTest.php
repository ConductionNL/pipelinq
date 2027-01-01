<?php

/**
 * LeadPipelineDefault finds the pipeline a form-created lead lands in.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LeadPipelineDefault;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The default lead pipeline, read from the stored pipelines.
 */
#[CoversClass(\OCA\Pipelinq\Service\LeadPipelineDefault::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadOpeningPipelineChooser::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadStagePlacer::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class LeadPipelineDefaultTest extends TestCase {

	/**
	 * A lookup over the given app config and object service answer.
	 *
	 * @param array<string, string> $config  App config values by key.
	 * @param callable              $findAll What ObjectService::findAll does.
	 * @param LoggerInterface|null  $logger  The logger.
	 * @param callable|null         $count   What ObjectService::count does.
	 *
	 * @return LeadPipelineDefault
	 */
	private function lookup(array $config, callable $findAll, ?LoggerInterface $logger = null, ?callable $count = null): LeadPipelineDefault {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$objectService = new class ($findAll, ($count ?? static fn (array $config): int => 0)) {
			/**
			 * Constructor.
			 *
			 * @param callable $findAll The answer.
			 * @param callable $count   The count.
			 */
			public function __construct(private $findAll, private $count) {
			}//end __construct()

			/**
			 * Count objects.
			 *
			 * @param array $config The query.
			 *
			 * @return int
			 */
			public function count(array $config): int {
				return ($this->count)($config);
			}//end count()

			/**
			 * Find objects.
			 *
			 * @param array     $config        The query.
			 * @param bool|null $_rbac         Access checks.
			 * @param bool|null $_multitenancy Tenancy.
			 *
			 * @return array
			 */
			public function findAll(array $config, ?bool $_rbac = null, ?bool $_multitenancy = null): array {
				return ($this->findAll)($config);
			}//end findAll()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new LeadPipelineDefault(
			appConfig: $appConfig,
			container: $container,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
		);
	}//end lookup()

	/**
	 * The lead pipeline marked default wins over the first lead pipeline; a request pipeline is passed over.
	 *
	 * @return void
	 */
	public function testTheDefaultLeadPipelineIsChosen(): void {
		$seen = [];
		$lookup = $this->lookup(
			config: ['register' => '27', 'pipeline_schema' => '45'],
			findAll: static function (array $config) use (&$seen): array {
				$seen = $config;
				return [
					['id' => 'p-requests', 'isDefault' => true, 'propertyMappings' => [['schemaSlug' => 'request']]],
					['id' => 'p-first', 'propertyMappings' => [['schemaSlug' => 'lead']]],
					['id' => 'p-sales', 'isDefault' => true, 'propertyMappings' => [['schemaSlug' => 'lead']]],
				];
			}
		);

		$this->assertSame(expected: 'p-sales', actual: $lookup->pipelineId());
		$this->assertSame(expected: ['register' => '27', 'schema' => '45'], actual: $seen['filters']);
	}//end testTheDefaultLeadPipelineIsChosen()

	/**
	 * A row that comes back as an entity is read through jsonSerialize.
	 *
	 * @return void
	 */
	public function testAnEntityRowIsRead(): void {
		$row = new class {
			/**
			 * The row's data.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['id' => 'p-only', 'entityType' => 'lead'];
			}//end jsonSerialize()
		};

		$lookup = $this->lookup(config: ['register' => '27', 'pipeline_schema' => '45'], findAll: static fn (array $config): array => [$row]);

		$this->assertSame(expected: 'p-only', actual: $lookup->pipelineId());
	}//end testAnEntityRowIsRead()

	/**
	 * Without configured ids, or when the read fails, there is no default.
	 *
	 * @return void
	 */
	public function testNoConfigOrAFailedReadGivesNone(): void {
		$unconfigured = $this->lookup(config: [], findAll: fn (array $config): array => $this->fail(message: 'Nothing is read without a register.'));
		$this->assertSame(expected: '', actual: $unconfigured->pipelineId());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$failing = $this->lookup(
			config: ['register' => '27', 'pipeline_schema' => '45'],
			findAll: static fn (array $config): array => throw new RuntimeException(message: 'down'),
			logger: $logger
		);
		$this->assertSame(expected: '', actual: $failing->pipelineId());
	}//end testNoConfigOrAFailedReadGivesNone()

	/**
	 * With two lead pipelines the list opens where the open leads are: the
	 * shipped Sales default without leads loses to the demo default with leads.
	 *
	 * @return void
	 */
	public function testTheOpeningPipelineIsWhereTheOpenLeadsAre(): void {
		$counted = [];
		$lookup  = $this->lookup(
			config: ['register' => '27', 'pipeline_schema' => '45', 'lead_schema' => '46'],
			findAll: static fn (array $config): array => [
				['id' => 'p-requests', 'isDefault' => true, 'propertyMappings' => [['schemaSlug' => 'request']]],
				['id' => 'p-sales', 'isDefault' => true, 'propertyMappings' => [['schemaSlug' => 'lead']]],
				['id' => 'p-demo', 'isDefault' => true, 'propertyMappings' => [['schemaSlug' => 'lead']]],
			],
			count: static function (array $config) use (&$counted): int {
				$counted[] = $config['filters'];
				if ($config['filters']['pipeline'] === 'p-demo') {
					return 5;
				}

				return 0;
			}
		);

		$this->assertSame(expected: 'p-demo', actual: $lookup->openingPipelineId());
		$this->assertSame(
			expected: [
				['register' => '27', 'schema' => '46', 'status' => 'open', 'pipeline' => 'p-sales'],
				['register' => '27', 'schema' => '46', 'status' => 'open', 'pipeline' => 'p-demo'],
			],
			actual: $counted
		);
	}//end testTheOpeningPipelineIsWhereTheOpenLeadsAre()

	/**
	 * With one lead pipeline no leads are counted.
	 *
	 * @return void
	 */
	public function testOneLeadPipelineCountsNothing(): void {
		$lookup = $this->lookup(
			config: ['register' => '27', 'pipeline_schema' => '45', 'lead_schema' => '46'],
			findAll: static fn (array $config): array => [
				['id' => 'p-only', 'propertyMappings' => [['schemaSlug' => 'lead']]],
			],
			count: function (array $config): int {
				$this->fail(message: 'No leads are counted for a single lead pipeline.');
			}
		);

		$this->assertSame(expected: 'p-only', actual: $lookup->openingPipelineId());
	}//end testOneLeadPipelineCountsNothing()
}//end class
