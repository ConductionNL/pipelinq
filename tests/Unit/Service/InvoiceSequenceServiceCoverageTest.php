<?php

/**
 * InvoiceSequenceService against a mocked query builder: the database reads and
 * writes of the counter, the year reset, seeding, and the retry budget.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\InvoiceSequenceService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The real service; every query goes through a recording query builder mock.
 */
#[CoversClass(\OCA\Pipelinq\Service\InvoiceSequenceService::class)]
class InvoiceSequenceServiceCoverageTest extends TestCase {

	/**
	 * Values the counter SELECTs return, in turn.
	 *
	 * @var list<mixed>
	 */
	private array $reads = [];

	/**
	 * Affected-row counts the UPDATEs return, in turn.
	 *
	 * @var list<int>
	 */
	private array $updates = [];

	/**
	 * Every query run: kind (select/update), the values set, and the named parameters.
	 *
	 * @var list<array{kind: string, set: array<string, mixed>, params: list<mixed>}>
	 */
	private array $queries = [];

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->db        = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
	}//end setUp()

	/**
	 * A fresh query builder that records what it was asked and answers from the queues.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$index                   = count($this->queries);
		$this->queries[$index]   = ['kind' => '', 'set' => [], 'params' => []];
		$qb   = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($x, $y): string => $x . '=' . $y);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value) use ($index): string {
				$this->queries[$index]['params'][] = $value;
				return ':p' . count($this->queries[$index]['params']);
			}
		);
		$qb->method('select')->willReturnCallback(
			function () use ($qb, $index): IQueryBuilder {
				$this->queries[$index]['kind'] = 'select';
				return $qb;
			}
		);
		$qb->method('update')->willReturnCallback(
			function (string $table) use ($qb, $index): IQueryBuilder {
				$this->queries[$index]['kind'] = 'update ' . $table;
				return $qb;
			}
		);
		$qb->method('set')->willReturnCallback(
			function (string $key, $value) use ($qb, $index): IQueryBuilder {
				$this->queries[$index]['set'][$key] = $value;
				return $qb;
			}
		);
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('executeQuery')->willReturnCallback(
			function (): IResult {
				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn(array_shift($this->reads));
				$result->expects(self::once())->method('closeCursor');
				return $result;
			}
		);
		$qb->method('executeStatement')->willReturnCallback(fn (): int => (int)array_shift($this->updates));
		return $qb;
	}//end queryBuilder()

	/**
	 * The service under test.
	 *
	 * @return InvoiceSequenceService
	 */
	private function service(): InvoiceSequenceService {
		return new InvoiceSequenceService(db: $this->db, appConfig: $this->appConfig, logger: $this->logger);
	}//end service()

	/**
	 * The current year.
	 *
	 * @return int
	 */
	private function year(): int {
		return (int)date('Y');
	}//end year()

	/**
	 * Same year: the counter is read from the table and claimed with a compare-and-set.
	 *
	 * @return void
	 */
	public function testIncrementsTheStoredCounterWithCompareAndSet(): void {
		$this->appConfig->method('getValueInt')->willReturn($this->year());
		$this->appConfig->expects(self::never())->method('setValueInt');
		$this->reads   = ['41'];
		$this->updates = [1];

		self::assertSame(sprintf('%04d-000042', $this->year()), $this->service()->next());

		self::assertCount(2, $this->queries);
		self::assertSame('select', $this->queries[0]['kind']);
		self::assertSame(['pipelinq', 'receipt_invoice_counter'], $this->queries[0]['params']);
		self::assertSame('update appconfig', $this->queries[1]['kind']);
		self::assertSame(['configvalue' => ':p1'], $this->queries[1]['set']);
		self::assertSame(['42', 'pipelinq', 'receipt_invoice_counter', '41'], $this->queries[1]['params']);
	}//end testIncrementsTheStoredCounterWithCompareAndSet()

	/**
	 * A new year stores the year, zeroes the counter row, and seeds 1 when there is no row.
	 *
	 * @return void
	 */
	public function testNewYearResetsAndSeedsTheCounter(): void {
		$this->appConfig->method('getValueInt')->willReturn($this->year() - 1);
		$set = [];
		$this->appConfig->expects(self::exactly(2))->method('setValueInt')->willReturnCallback(
			function (string $app, string $key, int $value) use (&$set): bool {
				$set[] = [$app, $key, $value];
				return true;
			}
		);
		$this->reads   = [false, null];
		$this->updates = [0];

		self::assertSame(sprintf('%04d-000001', $this->year()), $this->service()->next());

		self::assertSame(
			[
				['pipelinq', 'receipt_invoice_counter_year', $this->year()],
				['pipelinq', 'receipt_invoice_counter', 1],
			],
			$set
		);
		self::assertSame('update appconfig', $this->queries[0]['kind']);
		self::assertSame(['0', 'pipelinq', 'receipt_invoice_counter'], $this->queries[0]['params']);
		self::assertSame('select', $this->queries[1]['kind']);
		self::assertSame('select', $this->queries[2]['kind']);
	}//end testNewYearResetsAndSeedsTheCounter()

	/**
	 * When another caller seeds between the two reads, the seed is lost and the retry increments.
	 *
	 * @return void
	 */
	public function testLostSeedIsRetried(): void {
		$this->appConfig->method('getValueInt')->willReturn($this->year());
		$this->appConfig->expects(self::never())->method('setValueInt');
		$this->reads   = [null, '1', '1'];
		$this->updates = [1];

		self::assertSame(sprintf('%04d-000002', $this->year()), $this->service()->next());
	}//end testLostSeedIsRetried()

	/**
	 * Five lost races in a row give up without logging (a lost race is not an error).
	 *
	 * @return void
	 */
	public function testGivesUpAfterFiveLostRaces(): void {
		$this->appConfig->method('getValueInt')->willReturn($this->year());
		$this->reads   = ['7', '7', '7', '7', '7', '7'];
		$this->updates = [0, 0, 0, 0, 0, 1];
		$this->logger->expects(self::never())->method('warning');

		try {
			$this->service()->next();
			self::fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			self::assertSame('Could not allocate a unique invoice number.', $e->getMessage());
		}

		self::assertCount(10, $this->queries);
	}//end testGivesUpAfterFiveLostRaces()

	/**
	 * A failing query is logged with its attempt, retried, and the number still allocated.
	 *
	 * @return void
	 */
	public function testFailingAttemptIsLoggedAndRetried(): void {
		$calls = 0;
		$this->appConfig->method('getValueInt')->willReturnCallback(
			function () use (&$calls): int {
				$calls++;
				if ($calls <= 2) {
					throw new RuntimeException('db gone');
				}

				return $this->year();
			}
		);
		$logged = [];
		$this->logger->expects(self::exactly(2))->method('warning')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);
		$this->reads   = ['9'];
		$this->updates = [1];

		self::assertSame(sprintf('%04d-000010', $this->year()), $this->service()->next());
		self::assertSame(
			[
				['Pipelinq: invoice sequence allocation retry', ['attempt' => 1, 'exception' => 'db gone']],
				['Pipelinq: invoice sequence allocation retry', ['attempt' => 2, 'exception' => 'db gone']],
			],
			$logged
		);
	}//end testFailingAttemptIsLoggedAndRetried()

	/**
	 * A failed attempt is rolled back to its own savepoint, so the save's transaction stays usable for the retry.
	 *
	 * @return void
	 */
	public function testAFailedAttemptIsRolledBackAloneAndTheRetryCommits(): void {
		$calls = [];
		$this->db->method('beginTransaction')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'begin';
		});
		$this->db->method('commit')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'commit';
		});
		$this->db->method('rollBack')->willReturnCallback(static function () use (&$calls): void {
			$calls[] = 'rollBack';
		});
		$attempt = 0;
		$this->appConfig->method('getValueInt')->willReturnCallback(
			function () use (&$attempt): int {
				$attempt++;
				if ($attempt === 1) {
					throw new RuntimeException('duplicate key value violates unique constraint');
				}

				return $this->year();
			}
		);
		$this->reads   = ['9'];
		$this->updates = [1];

		self::assertSame(sprintf('%04d-000010', $this->year()), $this->service()->next());
		self::assertSame(['begin', 'rollBack', 'begin', 'commit'], $calls);
	}//end testAFailedAttemptIsRolledBackAloneAndTheRetryCommits()

	/**
	 * Five failing attempts are each logged, then the allocation gives up.
	 *
	 * @return void
	 */
	public function testGivesUpAfterFiveFailures(): void {
		$this->appConfig->method('getValueInt')->willThrowException(new RuntimeException('db gone'));
		$this->logger->expects(self::exactly(5))->method('warning');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not allocate a unique invoice number.');
		$this->service()->next();
	}//end testGivesUpAfterFiveFailures()
}//end class
