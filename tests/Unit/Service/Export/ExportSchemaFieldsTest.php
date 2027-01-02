<?php

/**
 * Unit tests for ExportSchemaFields and the extract that uses it.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\Export\ExportSchemaFields;
use OCA\Pipelinq\Service\Export\SchemaEvolutionService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A field that left its schema is exported empty and reported as removed;
 * a field the schema has keeps its value.
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
 */
#[CoversClass(\OCA\Pipelinq\Service\Export\ExportSchemaFields::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingFiguresService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\AbstractExportService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\ExportDataService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\SchemaEvolutionService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\SchemaExtractRun::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\OptionalPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class ExportSchemaFieldsTest extends TestCase {

	/**
	 * Two stored tickets; the first still holds `legacy_field`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['id' => '1', 'name' => 'Lekkage', 'email' => 'henk@example.org', 'legacy_field' => 'oud', '@self' => ['id' => '1'], '_deleted' => false],
		['id' => '2', 'name' => 'Paspoort', 'email' => 'anna@example.org'],
	];

	/**
	 * The columns of the rows the schema no longer has; id, `@self` and
	 * markers such as `_deleted` are never among them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function testTheColumnsThatLeftTheSchemaAreFound(): void {
		$this->assertSame(expected: ['legacy_field'], actual: $this->fields(properties: null)->leftSchema(rows: self::ROWS, fields: ['name', 'email']));
		$this->assertSame(expected: [], actual: $this->fields(properties: null)->leftSchema(rows: self::ROWS, fields: ['name', 'email', 'legacy_field']));
	}//end testTheColumnsThatLeftTheSchemaAreFound()

	/**
	 * Emptying keeps the column on the rows that have it and changes nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function testALeftColumnIsEmptiedNotDropped(): void {
		$rows = $this->fields(properties: null)->emptied(rows: self::ROWS, left: ['legacy_field']);

		$this->assertArrayHasKey(key: 'legacy_field', array: $rows[0]);
		$this->assertNull(actual: $rows[0]['legacy_field']);
		$this->assertSame(expected: 'Lekkage', actual: $rows[0]['name']);
		$this->assertSame(expected: self::ROWS[1], actual: $rows[1]);
	}//end testALeftColumnIsEmptiedNotDropped()

	/**
	 * The fields come from OpenRegister's schema mapper; an unreadable or
	 * empty schema gives none, so the extract stays as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function testTheFieldsAreReadFromTheSchema(): void {
		$this->assertSame(expected: ['name', 'email'], actual: $this->fields(properties: ['name' => [], 'email' => []])->fieldsOf(schemaId: '166'));
		$this->assertNull(actual: $this->fields(properties: [])->fieldsOf(schemaId: '166'));
		$this->assertNull(actual: $this->fields(properties: null)->fieldsOf(schemaId: '166'));
	}//end testTheFieldsAreReadFromTheSchema()

	/**
	 * A mapper answer that is not a schema with properties gives no fields.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutPropertiesGivesNoFields(): void {
		foreach ([new \stdClass(), 'schema-166'] as $answer) {
			$mapper = new class($answer) {
				/**
				 * @param mixed $answer What find answers.
				 */
				public function __construct(private mixed $answer) {
				}

				/**
				 * @param string $id            The schema id.
				 * @param bool   $_rbac         Access rules.
				 * @param bool   $_multitenancy Organisation filter.
				 *
				 * @return mixed
				 */
				public function find(string $id, bool $_rbac = true, bool $_multitenancy = true): mixed {
					return $this->answer;
				}
			};
			$container = $this->createMock(type: ContainerInterface::class);
			$container->method('get')->willReturn($mapper);

			$this->assertNull(actual: (new ExportSchemaFields(container: $container))->fieldsOf(schemaId: '166'));
		}
	}//end testAnAnswerWithoutPropertiesGivesNoFields()

	/**
	 * Scenario "A field is removed": the extract writes `legacy_field` empty,
	 * leaves it out of the column definitions, and the comparison with the
	 * previous snapshot records `removed: legacy_field`. "A field is added":
	 * `phone`, new on the schema, is exported and recorded as added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function testAnExtractEmptiesAndReportsARemovedFieldAndReportsAnAddedOne(): void {
		$rows = [
			['id' => '1', 'name' => 'Lekkage', 'phone' => '0612345678', 'legacy_field' => 'oud'],
			['id' => '2', 'name' => 'Paspoort', 'phone' => null],
		];
		$file = $this->service(rows: $rows, properties: ['name' => [], 'phone' => []])
			->extractSchema(job: ['mode' => 'full', 'format' => 'csv'], schemaSlug: 'ticket');

		$lines = explode("\n", trim((string)$file['contents']));
		$this->assertStringContainsString(needle: 'legacy_field', haystack: $lines[0]);
		$this->assertStringNotContainsString(needle: 'oud', haystack: (string)$file['contents']);
		$this->assertStringContainsString(needle: '0612345678', haystack: (string)$file['contents']);
		$this->assertArrayNotHasKey(key: 'legacy_field', array: $file['column_definitions']);

		$previous = ['columnDefinitionsJson' => ['id' => 'string', 'name' => 'string', 'legacy_field' => 'string']];
		$changes  = (new SchemaEvolutionService())->compareToSnapshot(current: $file['column_definitions'], previous: $previous);
		$this->assertContains(needle: 'removed: legacy_field', haystack: $changes);
		$this->assertContains(needle: 'added: phone', haystack: $changes);
	}//end testAnExtractEmptiesAndReportsARemovedFieldAndReportsAnAddedOne()

	/**
	 * When the schema cannot be read, the extract keeps every value, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-an-export-keeps-working-when-a-field-is-added-or-removed
	 */
	public function testAnUnreadableSchemaLeavesTheExtractAsItWas(): void {
		$file = $this->service(rows: [['id' => '1', 'legacy_field' => 'oud']], properties: null)
			->extractSchema(job: ['mode' => 'full', 'format' => 'csv'], schemaSlug: 'ticket');

		$this->assertStringContainsString(needle: 'oud', haystack: (string)$file['contents']);
		$this->assertArrayHasKey(key: 'legacy_field', array: $file['column_definitions']);
	}//end testAnUnreadableSchemaLeavesTheExtractAsItWas()

	/**
	 * The field reader over a schema mapper answering these properties.
	 *
	 * @param array<string, mixed>|null $properties The properties, or null for a mapper that throws.
	 *
	 * @return ExportSchemaFields
	 */
	private function fields(?array $properties): ExportSchemaFields {
		return new ExportSchemaFields(container: $this->container(properties: $properties));
	}//end fields()

	/**
	 * The export data service over these stored rows and schema properties.
	 *
	 * @param array<int, array<string, mixed>> $rows       The stored objects.
	 * @param array<string, mixed>|null        $properties The schema's properties, or null when unreadable.
	 *
	 * @return ExportDataService
	 */
	private function service(array $rows, ?array $properties): ExportDataService {
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['register' => '28', 'ticket_schema' => '166'][$key] ?? $default)
		);

		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn($rows);

		return new ExportDataService(container: $this->container(properties: $properties), appConfig: $appConfig, objectService: $objects, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end service()

	/**
	 * A container whose schema mapper answers a schema with these properties.
	 *
	 * @param array<string, mixed>|null $properties The properties, or null for a mapper that throws.
	 *
	 * @return ContainerInterface
	 */
	private function container(?array $properties): ContainerInterface {
		$mapper = new class($properties) {
			/**
			 * @param array<string, mixed>|null $properties The properties.
			 */
			public function __construct(private ?array $properties) {
			}

			/**
			 * @param string $id            The schema id.
			 * @param bool   $_rbac         Access rules.
			 * @param bool   $_multitenancy Organisation filter.
			 *
			 * @return object The schema.
			 */
			public function find(string $id, bool $_rbac = true, bool $_multitenancy = true): object {
				if ($this->properties === null) {
					throw new RuntimeException('no schema ' . $id);
				}

				return new class($this->properties) {
					/**
					 * @param array<string, mixed> $properties The properties.
					 */
					public function __construct(private array $properties) {
					}

					/**
					 * @return array<string, mixed> The properties.
					 */
					public function getProperties(): array {
						return $this->properties;
					}
				};
			}
		};

		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): mixed => $id === 'OCA\\OpenRegister\\Db\\SchemaMapper' ? $mapper : null
		);
		return $container;
	}//end container()
}//end class
