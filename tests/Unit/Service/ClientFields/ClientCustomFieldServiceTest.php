<?php

/**
 * Tests for ClientCustomFieldService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ClientFields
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
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\BackgroundJob\ClientCustomFieldPurgeJob;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Saving writes the client schema first; deleting counts, removes and queues the clearing.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
final class ClientCustomFieldServiceTest extends TestCase {

	/**
	 * The app config.
	 *
	 * @var array<string, string>
	 */
	private array $store = ['register' => '7', 'client_schema' => '3'];

	/**
	 * The client schema.
	 *
	 * @var object
	 */
	private object $schema;

	/**
	 * How often the schema was saved.
	 *
	 * @var integer
	 */
	private int $updates = 0;

	/**
	 * Whether the schema save fails.
	 *
	 * @var boolean
	 */
	private bool $mapperFails = false;

	/**
	 * The stored clients by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $clients = [];

	/**
	 * The jobs queued.
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $jobs = [];

	/**
	 * A client schema with two shipped properties.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schema = new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $properties = ['name' => ['type' => 'string'], 'email' => ['type' => 'string']];

			/**
			 * @return array<string, mixed>
			 */
			public function getProperties(): array {
				return $this->properties;
			}

			/**
			 * @param array<string, mixed> $properties The properties.
			 *
			 * @return void
			 */
			public function setProperties(array $properties): void {
				$this->properties = $properties;
			}
		};
	}//end setUp()

	/**
	 * The service over in-memory stand-ins for the app config, OpenRegister and the job list.
	 *
	 * @return ClientCustomFieldService
	 */
	private function service(): ClientCustomFieldService {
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

		$jobList = $this->createMock(originalClassName: IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function ($job, $argument = null): void {
				$this->jobs[] = [$job, $argument];
			}
		);

		$test = $this;
		$rematerialiser = new class ($this->schema) {
			/**
			 * @param object $schema The schema.
			 */
			public function __construct(private object $schema) {
			}

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object
			 */
			public function table(string $register, string $schema): object {
				return (object) ['schema' => $this->schema];
			}
		};
		$mapper = new class ($test) {
			/**
			 * @param ClientCustomFieldServiceTest $test The test.
			 */
			public function __construct(private ClientCustomFieldServiceTest $test) {
			}

			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				return $this->test->schemaSaved(schema: $schema);
			}
		};
		$objects = new class ($test) {
			/**
			 * @param ClientCustomFieldServiceTest $test The test.
			 */
			public function __construct(private ClientCustomFieldServiceTest $test) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return $this->test->page(config: $config);
			}

			/**
			 * @param array<string, mixed> $object  The client.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options): array {
				return $this->test->clientSaved(object: $object);
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match (true) {
				str_ends_with($id, 'CalculationRematerialiser') => $rematerialiser,
				str_ends_with($id, 'SchemaMapper') => $mapper,
				default => $objects,
			}
		);

		return new ClientCustomFieldService(
			appConfig: $appConfig,
			container: $container,
			jobList: $jobList,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * The mapper's update.
	 *
	 * @param object $schema The schema.
	 *
	 * @return object
	 */
	public function schemaSaved(object $schema): object {
		if ($this->mapperFails === true) {
			throw new RuntimeException('database down');
		}

		$this->updates++;
		return $schema;
	}//end schemaSaved()

	/**
	 * One page of clients, honouring limit and offset.
	 *
	 * @param array<string, mixed> $config The query.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function page(array $config): array {
		return array_slice(array_values($this->clients), (int) ($config['offset'] ?? 0), (int) $config['limit']);
	}//end page()

	/**
	 * The ObjectService's save.
	 *
	 * @param array<string, mixed> $object The client.
	 *
	 * @return array<string, mixed>
	 */
	public function clientSaved(array $object): array {
		$this->clients[(string) $object['id']] = $object;
		return $object;
	}//end clientSaved()

	/**
	 * Adding writes the property on the schema and stores the field.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAddingWritesTheSchemaAndStoresTheField(): void {
		$field = $this->service()->add(data: ['label' => 'Contractnummer', 'type' => 'text', 'maxLength' => 50]);

		$this->assertSame(expected: 'contractnummer', actual: $field['key']);
		$this->assertSame(
			expected: ['type' => 'string', 'title' => 'Contractnummer', 'maxLength' => 50],
			actual: $this->schema->properties['contractnummer']
		);
		$this->assertSame(expected: 1, actual: $this->updates);
		$this->assertSame(expected: [$field], actual: $this->service()->fields());
	}//end testAddingWritesTheSchemaAndStoresTheField()

	/**
	 * A key the schema already carries is refused and nothing changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAKeyTheSchemaUsesIsRefused(): void {
		try {
			$this->service()->add(data: ['label' => 'Email', 'type' => 'text']);
			$this->fail(message: 'A taken key must be refused.');
		} catch (ClientCustomFieldException $e) {
			$this->assertSame(expected: 409, actual: $e->httpStatus);
		}

		$this->assertSame(expected: 0, actual: $this->updates);
		$this->assertArrayNotHasKey(key: 'client_custom_fields', array: $this->store);
	}//end testAKeyTheSchemaUsesIsRefused()

	/**
	 * An invalid field is refused with 400.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAnInvalidFieldIsRefused(): void {
		$this->expectException(exception: ClientCustomFieldException::class);
		$this->expectExceptionCode(code: 400);
		$this->service()->add(data: ['label' => 'Niveau', 'type' => 'choice', 'options' => 'Alleen']);
	}//end testAnInvalidFieldIsRefused()

	/**
	 * When the schema cannot be saved nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testARefusedSchemaSaveStoresNothing(): void {
		$this->mapperFails = true;
		try {
			$this->service()->add(data: ['label' => 'Contractnummer', 'type' => 'text']);
			$this->fail(message: 'A failed schema save must be refused.');
		} catch (ClientCustomFieldException $e) {
			$this->assertSame(expected: 503, actual: $e->httpStatus);
		}

		$this->assertArrayNotHasKey(key: 'client_custom_fields', array: $this->store);
	}//end testARefusedSchemaSaveStoresNothing()

	/**
	 * Without a configured client schema the answer is 503.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAnUnconfiguredSchemaAnswers503(): void {
		$this->store = [];
		$this->expectException(exception: ClientCustomFieldException::class);
		$this->expectExceptionCode(code: 503);
		$this->service()->add(data: ['label' => 'Contractnummer', 'type' => 'text']);
	}//end testAnUnconfiguredSchemaAnswers503()

	/**
	 * Editing keeps the key, so stored values stay.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testEditingKeepsTheKey(): void {
		$this->service()->add(data: ['label' => 'Accountniveau', 'type' => 'choice', 'options' => 'Brons, Zilver']);
		$field = $this->service()->update(key: 'accountniveau', data: ['label' => 'Klantniveau', 'type' => 'choice', 'options' => 'Brons, Zilver, Goud']);

		$this->assertSame(expected: 'accountniveau', actual: $field['key']);
		$this->assertSame(expected: 'Klantniveau', actual: $this->schema->properties['accountniveau']['title']);
		$this->assertSame(expected: ['Brons', 'Zilver', 'Goud'], actual: $this->schema->properties['accountniveau']['enum']);
		$this->assertArrayNotHasKey(key: 'klantniveau', array: $this->schema->properties);
		$this->assertCount(expectedCount: 1, haystack: $this->service()->fields());
	}//end testEditingKeepsTheKey()

	/**
	 * An unknown field answers 404.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAnUnknownFieldAnswers404(): void {
		$this->expectException(exception: ClientCustomFieldException::class);
		$this->expectExceptionCode(code: 404);
		$this->service()->update(key: 'nope', data: ['label' => 'Nope', 'type' => 'text']);
	}//end testAnUnknownFieldAnswers404()

	/**
	 * Usage counts the clients with a value, across pages.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testUsageCountsTheClientsWithAValue(): void {
		$this->service()->add(data: ['label' => 'Oud ID', 'type' => 'text']);
		$this->seedClients(count: 450, everyNth: 15);

		$this->assertSame(expected: 30, actual: $this->service()->usage(key: 'oudId'));
	}//end testUsageCountsTheClientsWithAValue()

	/**
	 * Deleting removes the property and the field and queues the clearing as the administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testDeletingRemovesAndQueuesTheClearing(): void {
		$this->service()->add(data: ['label' => 'Oud ID', 'type' => 'text']);
		$result = $this->service()->remove(key: 'oudId', userId: 'anouk');

		$this->assertSame(expected: ['key' => 'oudId', 'purge' => 'queued'], actual: $result);
		$this->assertArrayNotHasKey(key: 'oudId', array: $this->schema->properties);
		$this->assertSame(expected: [], actual: $this->service()->fields());
		$this->assertSame(expected: [[ClientCustomFieldPurgeJob::class, ['key' => 'oudId', 'userId' => 'anouk']]], actual: $this->jobs);
	}//end testDeletingRemovesAndQueuesTheClearing()

	/**
	 * The clearing empties the field on every client that had it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testThePurgeEmptiesTheField(): void {
		$this->seedClients(count: 450, everyNth: 15);

		$this->assertSame(expected: 30, actual: $this->service()->purge(key: 'oudId'));
		foreach ($this->clients as $client) {
			$this->assertContains(needle: ($client['oudId'] ?? null), haystack: [null, '']);
		}
	}//end testThePurgeEmptiesTheField()

	/**
	 * A field added back before the job ran keeps its values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testAFieldAddedBackKeepsItsValues(): void {
		$this->service()->add(data: ['label' => 'Oud ID', 'type' => 'text']);
		$this->seedClients(count: 30, everyNth: 1);

		$this->assertSame(expected: 0, actual: $this->service()->purge(key: 'oudId'));
		$this->assertSame(expected: 'L-1', actual: $this->clients['c1']['oudId']);
	}//end testAFieldAddedBackKeepsItsValues()

	/**
	 * Seed clients; every nth one has a value in oudId.
	 *
	 * @param integer $count    How many clients.
	 * @param integer $everyNth Which ones carry a value.
	 *
	 * @return void
	 */
	private function seedClients(int $count, int $everyNth): void {
		for ($i = 1; $i <= $count; $i++) {
			$client = ['id' => 'c' . $i, 'name' => 'Client ' . $i];
			if ($i % $everyNth === 0 || $everyNth === 1) {
				$client['oudId'] = 'L-' . $i;
			} else if ($i % 7 === 0) {
				$client['oudId'] = '';
			}

			$this->clients['c' . $i] = $client;
		}
	}//end seedClients()
}//end class
