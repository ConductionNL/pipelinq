<?php

/**
 * Unit tests for Seam 1, Batch 2 query pushdown.
 *
 * Each test pins the refactored, OpenRegister-aggregation-backed money/reporting
 * path to the SAME numeric result the prior fetch-all-then-PHP-reduce produced
 * over the identical rows. The pushed-down aggregation is driven by an in-memory
 * {@see FakeAggregationRunner} that mirrors OpenRegister's count/sum (grouped +
 * ungrouped) filter semantics, so the assertion is a true behaviour-preservation
 * guard rather than a tautology against a hand-rolled expectation.
 *
 * Covered candidates:
 *  - PointsLedgerService::getAccountBalance       (SUM aantal, ungrouped)
 *  - CashShiftService::sumConfirmedSales          (SUM total, status IN + date range) — see CashShiftServiceTest
 *  - LoyaltyReportingService::getTierReport       (grouped COUNT by tier, unassigned default)
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\LoyaltyAccountService;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\Pipelinq\Service\LoyaltyReportingService;
use OCA\Pipelinq\Service\PointsLedgerService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\ReportingService;
use OCA\Pipelinq\Service\TierService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

// The Tests namespace has no PSR-4 mapping and PHPUnit only auto-loads files
// whose name ends in `Test.php`, so the shared fake is required explicitly —
// the same pattern CashShiftServiceTest and QueryPushdownBatch3Test use.
require_once __DIR__ . '/FakeAggregationRunner.php';

/**
 * Behaviour-preservation tests for the Batch-2 aggregation pushdown.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires the services + fakes each pushdown exercises.
 */
class QueryPushdownBatch2Test extends TestCase {
	/**
	 * Build an IAppConfig stub mapping every *_schema key to itself and
	 * `register` to a stable id.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') {
				if ($key === 'register') {
					return 'reg';
				}

				return $key;
			}
		);

		return $appConfig;
	}//end appConfig()

	/**
	 * getAccountBalance pushes a SUM(aantal) down and returns the same integer
	 * the prior PHP sum-over-history produced.
	 *
	 * @return void
	 */
	public function testGetAccountBalanceMatchesPhpSum(): void {
		$rows = [
			['accountId' => 'a1', 'count' => 100],
			['accountId' => 'a1', 'count' => -30],
			['accountId' => 'a1', 'count' => 50],
			['accountId' => 'a2', 'count' => 9999],
		];

		// Oracle: prior PHP path summed signed aantal over the account history.
		$phpBalance = 0;
		foreach ($rows as $r) {
			if ($r['accountId'] === 'a1') {
				$phpBalance += (int)$r['count'];
			}
		}

		$runner = new FakeAggregationRunner($rows);
		$service = new PointsLedgerService(
			appConfig: $this->appConfig(),
			accountService: $this->createMock(LoyaltyAccountService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
			aggregationRunner: $runner,
			locking: new \OCA\Pipelinq\Tests\Unit\Support\InMemoryLockingProvider(),
		);

		self::assertSame(120, $phpBalance);
		self::assertSame($phpBalance, $service->getAccountBalance(accountId: 'a1'));
	}//end testGetAccountBalanceMatchesPhpSum()

	/**
	 * An account with no ledger entries balances to 0 (runner returns null →
	 * cast to 0), matching the prior empty-history sum.
	 *
	 * @return void
	 */
	public function testGetAccountBalanceEmptyIsZero(): void {
		$runner = new FakeAggregationRunner([]);
		$service = new PointsLedgerService(
			appConfig: $this->appConfig(),
			accountService: $this->createMock(LoyaltyAccountService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
			aggregationRunner: $runner,
			locking: new \OCA\Pipelinq\Tests\Unit\Support\InMemoryLockingProvider(),
		);

		self::assertSame(0, $service->getAccountBalance(accountId: 'nobody'));
	}//end testGetAccountBalanceEmptyIsZero()

	/**
	 * getTierReport pushes a grouped COUNT and reproduces the prior per-tier
	 * bucket counts, folding a missing currentTierId into `unassigned`.
	 *
	 * @return void
	 */
	public function testGetTierReportMatchesPhpBuckets(): void {
		$accounts = [
			['programmeId' => 'p1', 'currentTierId' => 'gold'],
			['programmeId' => 'p1', 'currentTierId' => 'gold'],
			['programmeId' => 'p1', 'currentTierId' => 'silver'],
			['programmeId' => 'p1'],
			// No currentTierId -> unassigned.
			['programmeId' => 'p1', 'currentTierId' => ''],
			// Empty -> unassigned.
			['programmeId' => 'other', 'currentTierId' => 'gold'],
			// Different programme, excluded.
		];

		// Oracle: prior PHP path bucketed by (currentTierId ?? 'unassigned').
		$phpByTier = [];
		foreach ($accounts as $a) {
			if (($a['programmeId'] ?? '') !== 'p1') {
				continue;
			}

			$tier = (string)($a['currentTierId'] ?? 'unassigned');
			if ($tier === '') {
				$tier = 'unassigned';
			}

			$phpByTier[$tier] = ($phpByTier[$tier] ?? 0) + 1;
		}

		$templates = $this->createMock(ObjectServiceInterface::class);
		$templates->method('searchObjectsBySlug')->willReturn([LoyaltyTemplateEngineFake::shippedTemplate()]);
		$runner = new FakeAggregationRunner($accounts);
		$service = new LoyaltyReportingService(
			appConfig: $this->appConfig(),
			accountService: $this->createMock(LoyaltyAccountService::class),
			ledgerService: $this->createMock(PointsLedgerService::class),
			programmeService: $this->createMock(LoyaltyProgrammeService::class),
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
			aggregationRunner: $runner,
			tierService: $this->createMock(TierService::class),
			reportingService: $this->createMock(ReportingService::class),
			kpiReader: new LoyaltyKpiReader(
				objectService: $templates,
				generator: LoyaltyTemplateEngineFake::forProgramme(programmeId: 'p1', accounts: $accounts, entriesByType: []),
				parameters: new ReportParameters()
			),
		);

		$report = $service->getTierReport(programmeId: 'p1');

		// Flatten the report back to a tier => count map for comparison.
		$aggByTier = [];
		foreach ($report as $row) {
			$aggByTier[(string)$row['tierId']] = (int)$row['accountCount'];
		}

		self::assertSame(['gold' => 2, 'silver' => 1, 'unassigned' => 2], $phpByTier);
		self::assertEqualsCanonicalizing($phpByTier, $aggByTier);
	}//end testGetTierReportMatchesPhpBuckets()
}//end class
