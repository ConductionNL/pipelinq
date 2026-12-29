<?php

/**
 * Tests for the stored-enum-value migration.
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Repair
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\RenameDutchPipelinqValues;
use OCP\DB\IPreparedStatement;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The value migration, driven through a mocked connection.
 *
 * PHPUnit assertions take positional arguments; the named-parameter sniff does
 * not apply to them.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Pipelinq\Repair\RenameDutchPipelinqValues::class)]
final class RenameDutchPipelinqValuesTest extends TestCase {

	/**
	 * The step under test.
	 *
	 * @var RenameDutchPipelinqValues
	 */
	private RenameDutchPipelinqValues $step;

	/**
	 * Mocked database connection.
	 *
	 * @var IDBConnection
	 */
	private $db;

	/**
	 * Build the step with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->step = new RenameDutchPipelinqValues($this->db, $this->createMock(LoggerInterface::class));

	}//end setUp()

	/**
	 * Invoke a private method on the step.
	 *
	 * @param string       $name Method name.
	 * @param array<mixed> $args Positional arguments.
	 *
	 * @return mixed
	 */
	private function call(string $name, array $args) {
		$m = new ReflectionMethod(RenameDutchPipelinqValues::class, $name);
		$m->setAccessible(true);
		return $m->invokeArgs($this->step, $args);

	}//end call()

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testStepNamesItself(): void {
		self::assertStringContainsString('value', strtolower($this->step->getName()));

	}//end testStepNamesItself()

	/**
	 * Property names snake down to the columns MagicMapper materialised.
	 *
	 * MagicMapper applies ONLY the ([a-z0-9])([A-Z]) boundary — no acronym rule.
	 * A column name spelled any other way matches nothing, and the migration is
	 * a silent no-op rather than an error.
	 *
	 * @return void
	 */
	public function testColumnForMirrorsMagicMapper(): void {
		self::assertSame('response_status', $this->call('columnFor', ['responseStatus']));
		self::assertSame('vat_class', $this->call('columnFor', ['vatClass']));
		self::assertSame('status', $this->call('columnFor', ['status']));
		self::assertSame('ticket_type', $this->call('columnFor', ['ticketType']));

		foreach (array_keys(RenameDutchPipelinqValues::VALUE_MAP) as $property) {
			self::assertMatchesRegularExpression(
				'/^[a-z][a-z0-9_]*$/',
				(string)$this->call('columnFor', [$property]),
				$property
			);
		}

	}//end testColumnForMirrorsMagicMapper()

	/**
	 * Every mapped value actually changes, and no target is also a source.
	 *
	 * A target that is also somebody's source means the ORDER of the map decides
	 * the result — and a value mapping to itself is a migration that runs an
	 * UPDATE for nothing.
	 *
	 * @return void
	 */
	public function testMapEntriesChangeSomethingAndDoNotChain(): void {
		$map = RenameDutchPipelinqValues::VALUE_MAP;
		self::assertNotSame([], $map);

		foreach ($map as $property => $values) {
			$sources = array_keys($values);
			foreach ($values as $old => $new) {
				self::assertNotSame($old, $new, "`$old` on `$property` maps to itself");
				self::assertNotContains($new,
					$sources,
					sprintf("target '%s' on '%s' is also a source, so map order would decide the result", $new, $property)
				);
			}
		}

	}//end testMapEntriesChangeSomethingAndDoNotChain()

	/**
	 * The adapter schemas' values are NOT in the map.
	 *
	 * `zgwResourceType` and `actorType` belong to the ZGW and VNG
	 * Klantinteracties mappings. A mapping is configuration, and the standard's
	 * vocabulary stays in the standard's language — renaming VNG Klantinteracties
	 * names has already caused a live break in this programme.
	 *
	 * @return void
	 */
	public function testAdapterVocabularyIsNotMigrated(): void {
		$map = RenameDutchPipelinqValues::VALUE_MAP;

		self::assertArrayNotHasKey('zgwResourceType', $map);
		self::assertArrayNotHasKey('actorType', $map);

		$allSources = [];
		foreach ($map as $values) {
			$allSources = array_merge($allSources, array_keys($values));
		}

		foreach (['zaak', 'besluit', 'informatieobject', 'medewerker', 'organisatorischeEenheid'] as $wire) {
			self::assertNotContains($wire, $allSources, sprintf("'%s' is standard vocabulary and must not be migrated", $wire));
		}

	}//end testAdapterVocabularyIsNotMigrated()

	/**
	 * With no shard tables the step reports it and touches nothing.
	 *
	 * @return void
	 */
	public function testNoShardTablesIsANoOp(): void {
		$this->db->method('prepare')->willThrowException(new \RuntimeException('no information_schema'));
		$this->db->expects(self::never())->method('executeStatement');

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')
			->with(self::stringContains('nothing to do'));

		$this->step->run($output);

	}//end testNoShardTablesIsANoOp()

	/**
	 * The map covers every property the value pass translated.
	 *
	 * The schema edit and this migration are two halves of one change; if the
	 * map loses a property, rows keep the Dutch string while the schema no
	 * longer declares it.
	 *
	 * @return void
	 */
	public function testMapCoversTheTranslatedProperties(): void {
		$map = RenameDutchPipelinqValues::VALUE_MAP;

		foreach (['status', 'vatClass', 'priority', 'outcome', 'ticketType', 'gender'] as $property) {
			self::assertArrayHasKey($property, $map, $property);
			self::assertNotSame([], $map[$property]);
		}

	}//end testMapCoversTheTranslatedProperties()

	/**
	 * The class is a repair step.
	 *
	 * @return void
	 */
	public function testIsARepairStep(): void {
		self::assertTrue(
			(new ReflectionClass(RenameDutchPipelinqValues::class))->implementsInterface(\OCP\Migration\IRepairStep::class)
		);

	}//end testIsARepairStep()

	/**
	 * The happy path issues one UPDATE per mapped value on a matching column.
	 *
	 * Asserting the UPDATE actually fires matters more than it looks. A mocked
	 * prepared statement that THROWS gets caught by the step's own try/catch and
	 * the run reports "0 translated" — a broken migration that reads as a clean
	 * no-op. This test fails loudly in that case instead.
	 *
	 * @return void
	 */
	public function testRewritesEveryMappedValueOnAMatchingColumn(): void {
		$tables = $this->createMock(IPreparedStatement::class);
		$tables->method('fetchAll')->willReturn([['table_name' => 'oc_openregister_table_1_2']]);

		$columns = $this->createMock(IPreparedStatement::class);
		$columns->method('fetchAll')->willReturn([['column_name' => 'vat_class']]);

		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willReturnOnConsecutiveCalls($tables, $columns);

		$platform = new class {
			/**
			 * Quote an identifier.
			 *
			 * @param string $identifier Identifier.
			 *
			 * @return string
			 */
			public function quoteSingleIdentifier(string $identifier): string {
				return '"' . $identifier . '"';
			}
		};
		$db->method('getDatabasePlatform')->willReturn($platform);

		// One UPDATE per value mapped onto `vatClass`, and none for any other
		// property, because the table declares only that column.
		$expected = count(RenameDutchPipelinqValues::VALUE_MAP['vatClass']);
		$db->expects(self::exactly($expected))->method('executeStatement')->willReturn(1);

		$step = new RenameDutchPipelinqValues($db, $this->createMock(LoggerInterface::class));

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')
			->with(self::stringContains((string)$expected . ' row value(s)'));

		$step->run($output);

	}//end testRewritesEveryMappedValueOnAMatchingColumn()

	/**
	 * A stored Dutch status becomes its English value in the same column and nothing else is touched.
	 *
	 * @return void
	 */
	public function testAStoredDutchStatusIsRewrittenToItsEnglishValueInPlace(): void {
		$db = $this->connection([
			$this->rows([['table_name' => 'oc_openregister_table_1_2']]),
			$this->rows([['column_name' => 'status']]),
		]);
		$calls = [];
		$db->method('executeStatement')->willReturnCallback(
			static function (string $sql, array $params) use (&$calls): int {
				$calls[] = [$sql, $params];
				return 1;
			}
		);

		(new RenameDutchPipelinqValues($db, $this->createMock(LoggerInterface::class)))->run($this->createMock(IOutput::class));

		$sql = 'UPDATE "oc_openregister_table_1_2" SET "status" = ? WHERE "status" = ?';
		self::assertCount(count(RenameDutchPipelinqValues::VALUE_MAP['status']), $calls);
		foreach ($calls as [$statement, $params]) {
			self::assertSame($sql, $statement);
		}

		$pairs = array_map(static fn (array $call): array => $call[1], $calls);
		self::assertContains(['in_progress', 'in_behandeling'], $pairs);
		self::assertContains(['completed', 'afgerond'], $pairs);
	}//end testAStoredDutchStatusIsRewrittenToItsEnglishValueInPlace()

	/**
	 * A connection over the given prepared statements, quoting identifiers in double quotes.
	 *
	 * @param array<int, IPreparedStatement|\Throwable> $statements What each prepare() returns or throws, in order.
	 *
	 * @return IDBConnection&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function connection(array $statements) {
		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			static function () use (&$statements) {
				$next = array_shift($statements);
				if ($next instanceof \Throwable) {
					throw $next;
				}

				return $next;
			}
		);
		$db->method('getDatabasePlatform')->willReturn(
			new class {
				/**
				 * Quote an identifier.
				 *
				 * @param string $identifier Identifier.
				 *
				 * @return string
				 */
				public function quoteSingleIdentifier(string $identifier): string {
					return '"' . $identifier . '"';
				}
			}
		);

		return $db;

	}//end connection()

	/**
	 * A prepared statement returning these rows.
	 *
	 * @param array<int, array<string, string>> $rows The rows.
	 *
	 * @return IPreparedStatement
	 */
	private function rows(array $rows): IPreparedStatement {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('fetchAll')->willReturn($rows);
		return $statement;

	}//end rows()

	/**
	 * An UPDATE that fails is logged with its table and column, counts as no
	 * rows, and the other values are still rewritten.
	 *
	 * @return void
	 */
	public function testAFailingRewriteIsLoggedAndTheRestStillRun(): void {
		$db = $this->connection([
			$this->rows([['table_name' => 'oc_openregister_table_1_2']]),
			$this->rows([['column_name' => 'vat_class']]),
		]);
		$expected = count(RenameDutchPipelinqValues::VALUE_MAP['vatClass']);
		self::assertGreaterThan(1, $expected, 'The test needs more than one mapped value');

		$calls = 0;
		$db->expects(self::exactly($expected))->method('executeStatement')->willReturnCallback(
			static function (string $sql, array $params) use (&$calls): int {
				$calls++;
				self::assertSame('UPDATE "oc_openregister_table_1_2" SET "vat_class" = ? WHERE "vat_class" = ?', $sql);
				if ($calls === 1) {
					throw new \OCP\DB\Exception('deadlock');
				}

				return 2;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'RenameDutchPipelinqValues: value rewrite failed.',
			['table' => 'oc_openregister_table_1_2', 'column' => 'vat_class', 'exception' => 'deadlock']
		);

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')
			->with('RenameDutchPipelinqValues: ' . (2 * ($expected - 1)) . ' row value(s) translated.');

		(new RenameDutchPipelinqValues($db, $logger))->run($output);

	}//end testAFailingRewriteIsLoggedAndTheRestStillRun()

	/**
	 * A table whose columns cannot be read is skipped with a warning; the next table is still migrated.
	 *
	 * @return void
	 */
	public function testATableWhoseColumnsCannotBeReadIsSkipped(): void {
		$db = $this->connection([
			$this->rows([['table_name' => 'oc_openregister_table_1_2'], ['table_name' => 'oc_openregister_table_1_3']]),
			new \RuntimeException('permission denied'),
			$this->rows([['column_name' => 'vat_class']]),
		]);
		$expected = count(RenameDutchPipelinqValues::VALUE_MAP['vatClass']);
		$db->expects(self::exactly($expected))->method('executeStatement')->willReturnCallback(
			static function (string $sql): int {
				self::assertStringStartsWith('UPDATE "oc_openregister_table_1_3"', $sql);
				return 1;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'RenameDutchPipelinqValues: could not read columns; skipping table.',
			['table' => 'oc_openregister_table_1_2', 'exception' => 'permission denied']
		);

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('info')
			->with('RenameDutchPipelinqValues: ' . $expected . ' row value(s) translated.');

		(new RenameDutchPipelinqValues($db, $logger))->run($output);

	}//end testATableWhoseColumnsCannotBeReadIsSkipped()
}//end class
