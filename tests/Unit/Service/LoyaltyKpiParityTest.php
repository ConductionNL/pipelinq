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
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\Pipelinq\Service\LoyaltyAccountService;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Service\LoyaltyReportingService;
use OCA\Pipelinq\Service\PointsLedgerService;
use OCA\Pipelinq\Service\ReportingService;
use OCA\Pipelinq\Service\TierService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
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
		$old = $this->oldService(accounts: self::ACCOUNTS, ledger: self::LEDGER)->getKpis(programmeId: self::PROGRAMME, from: '2026-01-01', to: '2026-12-31');
		$new = $this->reader(accounts: self::ACCOUNTS, ledger: self::LEDGER)->figures(programmeId: self::PROGRAMME, from: '2026-01-01', to: '2026-12-31');

		foreach (array_keys($new) as $figure) {
			self::assertSame($old[$figure], $new[$figure], 'figure ' . $figure);
		}

		self::assertSame(
			[
				'activeAccounts' => 4,
				'tierDistribution' => ['gold' => 2, 'silver' => 2, 'unassigned' => 1],
				'outstandingPoints' => 157,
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
	 * With nothing issued both rates are zero in the old and the new code.
	 *
	 * @return void
	 */
	public function testNothingIssuedGivesZeroRates(): void {
		$ledger = [['programmeId' => self::PROGRAMME, 'type' => 'expiry', 'count' => -3]];
		$old    = $this->oldService(accounts: [], ledger: $ledger)->getKpis(programmeId: self::PROGRAMME);
		$new    = $this->reader(accounts: [], ledger: $ledger)->figures(programmeId: self::PROGRAMME);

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
		$this->reader(accounts: [], ledger: [], engine: $engine)->figures(programmeId: self::PROGRAMME, from: '2026-03-01', to: '2026-03-31');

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
			->figures(programmeId: self::PROGRAMME);
	}//end testAMissingTemplateIsRefused()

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
	 * The old service over the same rows.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array<int, array<string, mixed>> $ledger   The programme's ledger.
	 *
	 * @return LoyaltyReportingService
	 */
	private function oldService(array $accounts, array $ledger): LoyaltyReportingService {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$accountService->method('listAccountsForProgramme')->willReturn($accounts);
		$ledgerService = $this->createMock(PointsLedgerService::class);
		$ledgerService->method('getLedgerEntriesForProgramme')->willReturnCallback(
			static fn (string $programmeId, string $type): array => array_values(array_filter($ledger, static fn (array $e): bool => $e['type'] === $type))
		);
		$programmes = $this->createMock(LoyaltyProgrammeService::class);
		$programmes->method('getProgramme')->willReturn(['pointValue' => 0.05]);
		$runner = $this->createStub(originalClassName: AggregationRunner::class);
		$runner->method('runAdhocByRef')->willReturn(['value' => null, 'backend' => 'stub', 'cached' => false]);

		return new LoyaltyReportingService(
			appConfig: $this->createMock(IAppConfig::class),
			accountService: $accountService,
			ledgerService: $ledgerService,
			programmeService: $programmes,
			logger: $this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
			aggregationRunner: $runner,
			tierService: $this->createMock(TierService::class),
			reportingService: $this->createMock(ReportingService::class)
		);
	}//end oldService()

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

		return new class($rows) extends ReportTemplateGenerator {
			public string $format = '';

			public ?ReportPeriod $period = null;

			public function __construct(private array $rows) {
			}

			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->format = $format;
				$this->period = $period;
				$sections     = [];
				foreach ($template['sections'] as $section) {
					$schema   = (string)($section['schema'] ?? $template['dataSource']['schema']);
					$filters  = ($section['schema'] ?? null) === null ? array_merge($template['dataSource']['filters'], ($section['filters'] ?? [])) : $section['filters'];
					$kept     = array_values(array_filter($this->rows[$schema], fn (array $row): bool => $this->matches(row: $row, filters: $filters)));
					$sections[] = ['key' => $section['key'], 'type' => $section['type']] + $this->rendered(section: $section, rows: $kept);
				}

				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => json_encode(['sections' => $sections], JSON_THROW_ON_ERROR)];
			}

			private function matches(array $row, array $filters): bool {
				foreach ($filters as $field => $wanted) {
					$ok = is_array($wanted) ? in_array($row[$field] ?? null, $wanted['in'], true) : (($row[$field] ?? null) === $wanted);
					if ($ok === false) {
						return false;
					}
				}

				return true;
			}

			private function rendered(array $section, array $rows): array {
				if (isset($section['metrics']) === true) {
					$cells = [];
					foreach ($section['metrics'] as $metric) {
						$cells[] = round($this->evaluate(expression: (string)$metric['expression'], rows: $rows), (int)$metric['decimals']);
					}

					return ['groups' => [], 'table' => ['columns' => array_column($section['metrics'], 'label'), 'rows' => [$cells]]];
				}

				if ($section['type'] === 'total') {
					return ['groups' => [['key' => $section['title'], 'value' => count($rows)]]];
				}

				$groups = [];
				foreach ($rows as $row) {
					$key          = (string)($row[$section['groupBy']] ?? '');
					$groups[$key] = (($groups[$key] ?? 0) + 1);
				}

				$out = [];
				foreach ($groups as $key => $value) {
					$out[] = ['key' => (string)$key, 'value' => $value];
				}

				return ['groups' => $out];
			}

			private function evaluate(string $expression, array $rows): float {
				$numeric = preg_replace_callback(
					"/SUM\\((\\w+), (\\w+)(=|>)'?([\\w.]+)'?\\)/",
					static function (array $m) use ($rows): string {
						$sum = 0.0;
						foreach ($rows as $row) {
							$value = $row[$m[2]] ?? null;
							$hit   = $m[3] === '=' ? ((string)$value === $m[4]) : ((float)$value > (float)$m[4]);
							$sum  += $hit ? (float)$row[$m[1]] : 0.0;
						}

						return '(' . $sum . ')';
					},
					$expression
				);
				if (preg_match('/^[0-9.\\s+\\-*\\/()]+$/', (string)$numeric) !== 1) {
					throw new \LogicException('The fake engine does not know ' . $expression);
				}

				if (preg_match('/\\/\\s*\\(0(\\.0)?\\)/', (string)$numeric) === 1) {
					return 0.0;
				}

				return (float)eval('return ' . $numeric . ';');
			}
		};
	}//end engine()
}//end class
