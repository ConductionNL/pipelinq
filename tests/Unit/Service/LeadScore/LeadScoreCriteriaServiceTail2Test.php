<?php

/**
 * Tail tests for LeadScoreCriteriaService: OpenRegister's `length` probe and
 * the failures of the rematerialiser and the recompute queue.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\LeadScore
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\LeadScore;

use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteria;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaException;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The probe reads OpenRegister's operator catalogue; a missing lead schema
 * refuses with 503; a missing queue leaves the recalculation to the next save.
 */
#[CoversClass(\OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaService::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadScore\LeadScoreCriteria::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaException::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class LeadScoreCriteriaServiceTail2Test extends TestCase {

	/**
	 * OpenRegister's evaluator class the probe looks for.
	 *
	 * @var string
	 */
	private const EVALUATOR = 'OCA\\OpenRegister\\Service\\Calculation\\CalculationEvaluator';

	/**
	 * The service over a container that answers with the given services.
	 *
	 * @param array<string, object|\Throwable> $services Services by id suffix; a Throwable is thrown.
	 * @param array<string, string>            $config   App config values.
	 * @param LoggerInterface|null             $logger   The logger.
	 *
	 * @return LeadScoreCriteriaService
	 */
	private function service(array $services, array $config = ['register' => '7', 'lead_schema' => '12'], ?LoggerInterface $logger = null): LeadScoreCriteriaService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				foreach ($services as $suffix => $service) {
					if (str_ends_with($id, $suffix) === true) {
						if ($service instanceof \Throwable) {
							throw $service;
						}

						return $service;
					}
				}

				throw new RuntimeException('unknown ' . $id);
			}
		);

		return new LeadScoreCriteriaService(
			appConfig: $appConfig,
			container: $container,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			registerResolver: new RegisterResolverService(appConfig: $appConfig)
		);
	}//end service()

	/**
	 * A lead schema double.
	 *
	 * @return object
	 */
	private static function schema(): object {
		return new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $configuration = [];

			/**
			 * @return array<string, mixed>|null
			 */
			public function getConfiguration(): ?array {
				return null;
			}

			/**
			 * @param array<string, mixed> $configuration The configuration.
			 *
			 * @return void
			 */
			public function setConfiguration(array $configuration): void {
				$this->configuration = $configuration;
			}

			/**
			 * @return integer
			 */
			public function getId(): int {
				return 12;
			}
		};
	}//end schema()

	/**
	 * The probe answers false without OpenRegister's evaluator, and reads its
	 * operator catalogue once the evaluator is there.
	 *
	 * @return void
	 */
	public function testTheLengthProbeReadsTheOperatorCatalogue(): void {
		$probe = new ReflectionMethod(LeadScoreCriteriaService::class, 'openRegisterHasLength');
		$service = $this->service(services: []);

		if (class_exists(self::EVALUATOR) === false) {
			$this->assertFalse($probe->invoke($service), 'Without OpenRegister there is no `length`.');
			eval(
				'namespace OCA\\OpenRegister\\Service\\Calculation; '
				. 'final class CalculationEvaluator { public const OPERATORS = ["+" => 2, "length" => 1]; }'
			);
		}

		$this->assertTrue($probe->invoke($service));
	}//end testTheLengthProbeReadsTheOperatorCatalogue()

	/**
	 * A lead schema the rematerialiser cannot resolve refuses with 503 and
	 * stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnresolvableLeadSchemaRefuses(): void {
		/** @var LoggerInterface&MockObject $logger */
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'LeadScoreCriteriaService: lead schema not found',
			['exception' => 'no such schema']
		);
		$mapper = new class {
			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				throw new RuntimeException('must not be reached');
			}
		};

		$service = $this->service(
			services: ['CalculationRematerialiser' => new RuntimeException('no such schema'), 'SchemaMapper' => $mapper],
			logger: $logger
		);

		try {
			$service->save(data: (new LeadScoreCriteria())->defaults(), userId: 'admin');
			$this->fail('expected a refusal');
		} catch (LeadScoreCriteriaException $e) {
			$this->assertSame(503, $e->httpStatus);
			$this->assertSame('The lead schema cannot be found in OpenRegister.', $e->getMessage());
		}
	}//end testAnUnresolvableLeadSchemaRefuses()

	/**
	 * When the recompute queue is missing the set is still stored and the
	 * recalculation is left to the next save of each lead.
	 *
	 * @return void
	 */
	public function testAMissingQueueLeavesTheRecalculationToTheNextSave(): void {
		$schema = self::schema();
		$register = new class {
			/**
			 * @return integer
			 */
			public function getId(): int {
				return 7;
			}
		};
		$table = (object) ['register' => $register, 'schema' => $schema];
		$rematerialiser = new class ($table) {
			/**
			 * @param object $table The table it resolves.
			 */
			public function __construct(private object $table) {
			}

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object
			 */
			public function table(string $register, string $schema): object {
				return $this->table;
			}
		};
		$mapper = new class {
			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				return $schema;
			}
		};

		/** @var LoggerInterface&MockObject $logger */
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'LeadScoreCriteriaService: recalculation not queued',
			['exception' => 'queue missing']
		);

		$service = $this->service(
			services: [
				'CalculationRematerialiser' => $rematerialiser,
				'SchemaMapper' => $mapper,
				'CalculationRecomputeQueueInterface' => new RuntimeException('queue missing'),
			],
			logger: $logger
		);

		$saved = $service->save(data: (new LeadScoreCriteria())->defaults(), userId: 'admin');

		$this->assertSame('on-next-save', $saved['recalculation']);
		$this->assertArrayHasKey(
			LeadScoreCriteriaService::CALCULATION,
			$schema->configuration['x-openregister-calculations'],
			'The calculation was written before the queue was tried.'
		);
	}//end testAMissingQueueLeavesTheRecalculationToTheNextSave()
}//end class
