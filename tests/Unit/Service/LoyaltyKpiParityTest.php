<?php

/**
 * Parity of the loyalty template with the old loyalty KPI code.
 *
 * The old LoyaltyReportingService::getKpis() and the new LoyaltyKpiReader run over
 * one fixture of accounts and ledger entries. The engine is a fake that evaluates
 * the shipped `loyalty` template over the same rows, the way OpenRegister's engine
 * reads its sections; the template, the parameter binding and the reader are real.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/loyalty-report-template/specs/loyalty-program/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The template gives the old figures (loyalty-report-template, scenario "The template gives the same figures").
 */
class LoyaltyKpiParityTest extends TestCase {

	private const PROGRAMME = 'prog-1';

	/**
	 * The programme's accounts; the engine also sees one account of another programme.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ACCOUNTS = [
		['programmeId' => self::PROGRAMME, 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 120],
		['programmeId' => self::PROGRAMME, 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 30],
		['programmeId' => self::PROGRAMME, 'status' => 'active', 'currentTierId' => 'silver', 'currentBalance' => -5],
		['programmeId' => self::PROGRAMME, 'status' => 'closed', 'currentTierId' => 'silver', 'currentBalance' => 0],
		['programmeId' => self::PROGRAMME, 'status' => 'active', 'currentTierId' => null, 'currentBalance' => 7],
	];

	/**
	 * The programme's ledger; debits and expiries are stored negative, as PointsLedgerService writes them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const LEDGER = [
		['programmeId' => self::PROGRAMME, 'type' => 'credit', 'count' => 200],
		['programmeId' => self::PROGRAMME, 'type' => 'credit', 'count' => 100],
		['programmeId' => self::PROGRAMME, 'type' => 'debit', 'count' => -45],
		['programmeId' => self::PROGRAMME, 'type' => 'debit', 'count' => -5],
		['programmeId' => self::PROGRAMME, 'type' => 'expiry', 'count' => -20],
		['programmeId' => self::PROGRAMME, 'type' => 'adjustment', 'count' => 999],
	];

	/**
	 * Rows of another programme, which the bound template must leave out.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private const OTHER_PROGRAMME = [
		'customerLoyaltyAccount' => [['programmeId' => 'prog-2', 'status' => 'active', 'currentTierId' => 'gold', 'currentBalance' => 1000]],
		'pointsLedgerEntry' => [['programmeId' => 'prog-2', 'type' => 'credit', 'count' => 5000]],
	];

	/**
	 * Every figure the template carries equals the old getKpis() figure.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldFigures(): void {
		$old = self::oldFigures(accounts: self::ACCOUNTS, ledger: self::LEDGER);
		$new = $this->reader(accounts: self::ACCOUNTS, ledger: self::LEDGER)->figures(query: ['programmeId' => self::PROGRAMME, 'from' => '2026-01-01', 'to' => '2026-12-31']);

		foreach (array_keys($new) as $figure) {
			self::assertSame($old[$figure], $new[$figure], 'figure ' . $figure);
		}

		self::assertSame(
			[
				'activeAccounts' => 4,
				'tierDistribution' => ['gold' => 2, 'silver' => 2, 'unassigned' => 1],
				'outstandingPoints' => 157,
				'estimatedLiability' => 1.57,
				'pointsIssued' => 300,
				'pointsRedeemed' => 50,
				'pointsExpired' => 20,
				'breakagePercent' => 6.67,
				'redemptionRate' => 16.67,
			],
			$new
		);
	}//end testTheTemplateGivesTheOldFigures()

	/**
	 * A programme's point value is bound into the template and prices the liability as the old route did.
	 *
	 * @return void
	 */
	public function testThePointValuePricesTheLiability(): void {
		$old = self::oldFigures(accounts: self::ACCOUNTS, ledger: self::LEDGER, pointValue: 0.05);
		$new = $this->reader(accounts: self::ACCOUNTS, ledger: self::LEDGER)->figures(query: ['programmeId' => self::PROGRAMME, 'pointValue' => 0.05]);

		self::assertSame($old['estimatedLiability'], $new['estimatedLiability']);
		self::assertSame(7.85, $new['estimatedLiability']);
	}//end testThePointValuePricesTheLiability()

	/**
	 * With nothing issued both rates are zero in the old and the new code.
	 *
	 * @return void
	 */
	public function testNothingIssuedGivesZeroRates(): void {
		$ledger = [['programmeId' => self::PROGRAMME, 'type' => 'expiry', 'count' => -3]];
		$old    = self::oldFigures(accounts: [], ledger: $ledger);
		$new    = $this->reader(accounts: [], ledger: $ledger)->figures(query: ['programmeId' => self::PROGRAMME]);

		foreach (array_keys($new) as $figure) {
			self::assertSame($old[$figure], $new[$figure], 'figure ' . $figure);
		}

		self::assertSame(0.0, $new['breakagePercent']);
		self::assertSame(0, $new['activeAccounts']);
	}//end testNothingIssuedGivesZeroRates()

	/**
	 * The engine is asked for json over the requested period.
	 *
	 * @return void
	 */
	public function testThePeriodReachesTheEngine(): void {
		$engine = $this->engine(accounts: self::ACCOUNTS, ledger: self::LEDGER);
		$this->reader(accounts: [], ledger: [], engine: $engine)->figures(query: ['programmeId' => self::PROGRAMME, 'from' => '2026-03-01', 'to' => '2026-03-31']);

		self::assertSame('json', $engine->format);
		self::assertSame('2026-03-01', $engine->period->from);
		self::assertSame('2026-03-31', $engine->period->to);
	}//end testThePeriodReachesTheEngine()

	/**
	 * A missing template is refused, not answered with zeros.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('loyalty is not installed');

		(new LoyaltyKpiReader(objectService: $objects, generator: $this->engine(accounts: [], ledger: []), parameters: new ReportParameters()))
			->figures(query: ['programmeId' => self::PROGRAMME]);
	}//end testAMissingTemplateIsRefused()

	/**
	 * The figures as the old LoyaltyReportingService computed them, kept here as the parity baseline.
	 *
	 * A copy of accountTotals() and ledgerPoints() from before the report moved onto the engine,
	 * so the parity holds after getKpis() itself reads the engine and the old code is removed.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array<int, array<string, mixed>> $ledger   The programme's ledger.
	 *
	 * @return array<string, mixed>
	 */
	private static function oldFigures(array $accounts, array $ledger, float $pointValue=0.01): array {
		$active = 0;
		$tiers  = [];
		$outstanding = 0;
		foreach ($accounts as $a) {
			if ((string)($a['status'] ?? '') === 'active') {
				$active++;
			}

			$tierId = (string)($a['currentTierId'] ?? 'unassigned');
			$tiers[$tierId] = (($tiers[$tierId] ?? 0) + 1);
			$outstanding   += max(0, (int)($a['currentBalance'] ?? 0));
		}

		$sum = static function (string $type, bool $absolute) use ($ledger): int {
			$total = 0;
			foreach ($ledger as $entry) {
				if ($entry['type'] === $type) {
					$count  = (int)($entry['count'] ?? 0);
					$total += ($absolute === true) ? abs($count) : $count;
				}
			}

			return $total;
		};
		$issued   = $sum('credit', false);
		$redeemed = $sum('debit', true);
		$expired  = $sum('expiry', true);
		$percent  = static fn (int $part): float => ($issued > 0) ? round((float)$part / (float)$issued * 100.0, 2) : 0.0;

		return [
			'activeAccounts' => $active,
			'tierDistribution' => $tiers,
			'outstandingPoints' => $outstanding,
			'estimatedLiability' => round((float)$outstanding * $pointValue, 2),
			'pointsIssued' => $issued,
			'pointsRedeemed' => $redeemed,
			'pointsExpired' => $expired,
			'breakagePercent' => $percent($expired),
			'redemptionRate' => $percent($redeemed),
		];
	}//end oldFigures()

	/**
	 * The template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/pipelinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($register['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === LoyaltyKpiReader::TEMPLATE_SLUG) {
				return $object;
			}
		}

		self::fail('pipelinq_register.json ships no loyalty template');
	}//end shippedTemplate()

	/**
	 * The reader over the shipped template and a fake engine.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array<int, array<string, mixed>> $ledger   The programme's ledger.
	 * @param ReportTemplateGenerator|null     $engine   The engine, or a fake over the rows.
	 *
	 * @return LoyaltyKpiReader
	 */
	private function reader(array $accounts, array $ledger, ?ReportTemplateGenerator $engine=null): LoyaltyKpiReader {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([self::shippedTemplate()]);

		return new LoyaltyKpiReader(
			objectService: $objects,
			generator: ($engine ?? $this->engine(accounts: $accounts, ledger: $ledger)),
			parameters: new ReportParameters()
		);
	}//end reader()

	/**
	 * A fake engine that evaluates the template's sections over rows, with the other programme's rows mixed in.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array<int, array<string, mixed>> $ledger   The programme's ledger.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function engine(array $accounts, array $ledger): ReportTemplateGenerator {
		$rows = [
			'customerLoyaltyAccount' => array_merge($accounts, self::OTHER_PROGRAMME['customerLoyaltyAccount']),
			'pointsLedgerEntry' => array_merge($ledger, self::OTHER_PROGRAMME['pointsLedgerEntry']),
		];

		return new LoyaltyTemplateEngineFake(rows: $rows);
	}//end engine()
}//end class
