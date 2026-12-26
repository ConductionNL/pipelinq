<?php

/**
 * Unit tests for LeadScoreCriteriaService.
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Saving the criteria writes the calculation, stores the set and queues the recalculation.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
final class LeadScoreCriteriaServiceTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $store = ['register' => '7', 'lead_schema' => '12'];

	/**
	 * The lead schema the fake rematerialiser resolves.
	 *
	 * @var object
	 */
	private object $schema;

	/**
	 * Schemas the fake mapper saved.
	 *
	 * @var array<int, object>
	 */
	private array $updated = [];

	/**
	 * Arguments the fake recompute queue received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queued = [];

	/**
	 * Whether the fake mapper fails.
	 *
	 * @var boolean
	 */
	private bool $mapperFails = false;

	/**
	 * A lead schema with an older score calculation and another calculation.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schema = new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $configuration = [
				'x-openregister-calculations' => [
					'isFinished'         => ['type' => 'boolean', 'expression' => ['lit' => true]],
					'qualificationScore' => ['type' => 'integer', 'materialise' => true, 'description' => 'kept', 'expression' => ['+' => [1, 2]]],
				],
			];

			/**
			 * @return array<string, mixed>
			 */
			public function getConfiguration(): array {
				return $this->configuration;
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
	}//end setUp()

	/**
	 * The service over the fakes.
	 *
	 * @param bool $hasLength Whether OpenRegister knows `length`.
	 *
	 * @return LeadScoreCriteriaService
	 */
	private function service(bool $hasLength = true): LeadScoreCriteriaService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$test = $this;
		$table = (object) ['register' => $this->registerWithId(), 'schema' => $this->schema];
		$rematerialiser = new class ($table) {
			/**
			 * @param object $table The register and schema it resolves.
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
		$mapper = new class ($test) {
			/**
			 * @param LeadScoreCriteriaServiceTest $test The test that records.
			 */
			public function __construct(private LeadScoreCriteriaServiceTest $test) {
			}

			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				return $this->test->recordUpdate(schema: $schema);
			}
		};
		$queue = new class ($test) {
			/**
			 * @param LeadScoreCriteriaServiceTest $test The test that records.
			 */
			public function __construct(private LeadScoreCriteriaServiceTest $test) {
			}

			/**
			 * @param array<string, mixed> $argument The job argument.
			 *
			 * @return bool
			 */
			public function queue(array $argument): bool {
				return $this->test->recordQueue(argument: $argument);
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match (true) {
				str_ends_with($id, 'CalculationRematerialiser') => $rematerialiser,
				str_ends_with($id, 'SchemaMapper')              => $mapper,
				default                                         => $queue,
			}
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		return new class ($appConfig, $container, $logger, $hasLength) extends LeadScoreCriteriaService {
			/**
			 * @param IAppConfig         $appConfig The app config.
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface    $logger    The logger.
			 * @param bool               $hasLength Whether OpenRegister knows `length`.
			 */
			public function __construct(IAppConfig $appConfig, ContainerInterface $container, LoggerInterface $logger, private bool $hasLength) {
				parent::__construct(appConfig: $appConfig, container: $container, logger: $logger, registerResolver: new RegisterResolverService(appConfig: $appConfig));
			}

			/**
			 * @return bool
			 */
			protected function openRegisterHasLength(): bool {
				return $this->hasLength;
			}
		};
	}//end service()

	/**
	 * A register with id 7.
	 *
	 * @return object
	 */
	private function registerWithId(): object {
		return new class {
			/**
			 * @return integer
			 */
			public function getId(): int {
				return 7;
			}
		};
	}//end registerWithId()

	/**
	 * Record a schema save.
	 *
	 * @param object $schema The schema.
	 *
	 * @return object
	 */
	public function recordUpdate(object $schema): object {
		if ($this->mapperFails === true) {
			throw new RuntimeException('database gone');
		}

		$this->updated[] = $schema;
		return $schema;
	}//end recordUpdate()

	/**
	 * Record a queued recalculation.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return bool
	 */
	public function recordQueue(array $argument): bool {
		$this->queued[] = $argument;
		return true;
	}//end recordQueue()

	/**
	 * A valid set with the large value at 30 points and a threshold of 10000.
	 *
	 * @return array<string, mixed>
	 */
	private function submitted(): array {
		$set = (new LeadScoreCriteria())->defaults();
		$set['criteria'][1]['points'] = 30;
		$set['valueThreshold'] = 10000;
		return $set;
	}//end submitted()

	/**
	 * Without a stored set the defaults are in force.
	 *
	 * @return void
	 */
	public function testTheDefaultsAreInForceUntilAnAdminSaves(): void {
		$this->assertSame(expected: (new LeadScoreCriteria())->defaults(), actual: $this->service()->current());
	}//end testTheDefaultsAreInForceUntilAnAdminSaves()

	/**
	 * Saving writes the expression into the schema, stores the set and queues the open leads.
	 *
	 * @return void
	 */
	public function testSavingWritesTheCalculationStoresTheSetAndQueuesTheOpenLeads(): void {
		$service = $this->service();
		$saved = $service->save(data: $this->submitted(), userId: 'admin');

		$calculations = $this->schema->configuration['x-openregister-calculations'];
		$expected = (new LeadScoreCriteria())->expression(set: $this->submitted());
		$this->assertSame(expected: $expected, actual: $calculations['qualificationScore']['expression']);
		$this->assertSame(expected: 'kept', actual: $calculations['qualificationScore']['description']);
		$this->assertTrue(condition: $calculations['qualificationScore']['materialise']);
		$this->assertArrayHasKey(key: 'isFinished', array: $calculations);
		$this->assertCount(expectedCount: 1, haystack: $this->updated);

		$this->assertSame(expected: 30, actual: $service->current()['criteria'][1]['points']);
		$this->assertSame(expected: 10000, actual: $service->current()['valueThreshold']);

		$this->assertSame(expected: 'queued', actual: $saved['recalculation']);
		$this->assertSame(
			expected: ['ids' => null, 'filters' => ['status' => 'open'], 'actor' => 'admin', 'register' => 7, 'schema' => 12, 'dryRun' => false],
			actual: $this->queued[0]
		);
	}//end testSavingWritesTheCalculationStoresTheSetAndQueuesTheOpenLeads()

	/**
	 * An invalid set is refused with 400 and nothing changes.
	 *
	 * @return void
	 */
	public function testAnInvalidSetIsRefusedAndNothingChanges(): void {
		$set = $this->submitted();
		$set['criteria'][0]['points'] = 101;

		try {
			$this->service()->save(data: $set, userId: 'admin');
			$this->fail(message: 'expected a refusal');
		} catch (LeadScoreCriteriaException $e) {
			$this->assertSame(expected: 400, actual: $e->httpStatus);
		}

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertArrayNotHasKey(key: LeadScoreCriteria::KEY, array: $this->store);
	}//end testAnInvalidSetIsRefusedAndNothingChanges()

	/**
	 * The description criterion is refused with 409 when OpenRegister lacks `length`.
	 *
	 * @return void
	 */
	public function testTheDescriptionCriterionNeedsLengthInOpenRegister(): void {
		$set = $this->submitted();
		$set['criteria'][6]['enabled'] = true;

		try {
			$this->service(hasLength: false)->save(data: $set, userId: 'admin');
			$this->fail(message: 'expected a refusal');
		} catch (LeadScoreCriteriaException $e) {
			$this->assertSame(expected: 409, actual: $e->httpStatus);
		}

		$this->assertSame(expected: [], actual: $this->updated);

		$this->service(hasLength: true)->save(data: $set, userId: 'admin');
		$this->assertCount(expectedCount: 1, haystack: $this->updated);
	}//end testTheDescriptionCriterionNeedsLengthInOpenRegister()

	/**
	 * When the schema cannot be saved, nothing is stored and nothing is queued.
	 *
	 * @return void
	 */
	public function testAFailedSchemaSaveStoresNothing(): void {
		$this->mapperFails = true;

		try {
			$this->service()->save(data: $this->submitted(), userId: 'admin');
			$this->fail(message: 'expected a refusal');
		} catch (LeadScoreCriteriaException $e) {
			$this->assertSame(expected: 503, actual: $e->httpStatus);
		}

		$this->assertArrayNotHasKey(key: LeadScoreCriteria::KEY, array: $this->store);
		$this->assertSame(expected: [], actual: $this->queued);
	}//end testAFailedSchemaSaveStoresNothing()

	/**
	 * Without a configured lead schema the save is refused with 503.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredAppRefuses(): void {
		$this->store = [];

		$this->expectException(exception: LeadScoreCriteriaException::class);
		$this->expectExceptionMessage(message: 'The lead schema is not configured yet.');
		$this->service()->save(data: $this->submitted(), userId: 'admin');
	}//end testAnUnconfiguredAppRefuses()
}//end class
