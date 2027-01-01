<?php

/**
 * Parity of the contract-figures template with the old recurring revenue code.
 *
 * RecurringRevenueService (computeMrr, computeArr, the status counts of
 * getSummary and computeRenewalMetrics) and the shipped `contract-figures`
 * template run over one fixture of contracts. The engine is a fake that reads
 * the template's sections and expressions; the template itself is the one
 * pipelinq ships.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contract-figures-report-template/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\RecurringRevenueService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The template gives the old figures (contract-figures-report-template).
 */
final class ContractFiguresParityTest extends TestCase {

	/**
	 * The period of the renewal figures.
	 *
	 * @var array{from: string, to: string}
	 */
	private const PERIOD = ['from' => '2026-01-01', 'to' => '2026-12-31'];

	/**
	 * Contracts in every status, interval and end date the figures tell apart.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const CONTRACTS = [
		['status' => 'active', 'billingInterval' => 'monthly', 'valuePerInterval' => 250.5, 'endDate' => '2027-06-30'],
		['status' => 'active', 'billingInterval' => 'quarterly', 'valuePerInterval' => 900, 'endDate' => '2026-03-31'],
		['status' => 'active', 'billingInterval' => 'one-off', 'valuePerInterval' => 5000],
		['status' => 'expiring', 'billingInterval' => 'annual', 'valuePerInterval' => 2400, 'endDate' => '2026-11-30'],
		['status' => 'draft', 'billingInterval' => 'monthly', 'valuePerInterval' => 999],
		['status' => 'cancelled', 'billingInterval' => 'monthly', 'valuePerInterval' => 111, 'endDate' => '2026-05-01'],
		['status' => 'renewed', 'billingInterval' => 'monthly', 'valuePerInterval' => 100, 'endDate' => '2026-02-28'],
		['status' => 'renewed', 'billingInterval' => 'annual', 'valuePerInterval' => 1200, 'endDate' => '2026-12-31'],
		['status' => 'renewed', 'billingInterval' => 'monthly', 'valuePerInterval' => 100, 'endDate' => '2025-12-31'],
		['status' => 'churned', 'billingInterval' => 'quarterly', 'valuePerInterval' => 600, 'endDate' => '2026-01-01'],
		['status' => 'churned', 'billingInterval' => 'monthly', 'valuePerInterval' => 75, 'endDate' => '2027-01-01'],
		['status' => 'churned', 'billingInterval' => 'monthly', 'valuePerInterval' => 80],
	];

	/**
	 * Every figure of the template equals the old code's figure on the fixture.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldFigures(): void {
		$new = $this->templateFigures(contracts: self::CONTRACTS);

		self::assertSame($this->oldFigures(contracts: self::CONTRACTS), $new);
		self::assertSame(
			[
				'mrr'           => 750.5,
				'arr'           => 9006.0,
				'activeCount'   => 3,
				'expiringCount' => 1,
				'renewed'       => 2,
				'churned'       => 1,
				'renewalRate'   => 66.7,
				'churnedMrr'    => 200.0,
			],
			$new
		);
	}//end testTheTemplateGivesTheOldFigures()

	/**
	 * With no contract ending in the period the renewal figures are zero in both.
	 *
	 * @return void
	 */
	public function testAnEmptyPeriodGivesZeroRenewals(): void {
		$contracts = [['status' => 'active', 'billingInterval' => 'monthly', 'valuePerInterval' => 10, 'endDate' => '2030-01-01']];
		$new       = $this->templateFigures(contracts: $contracts);

		self::assertSame($this->oldFigures(contracts: $contracts), $new);
		self::assertSame(0.0, $new['renewalRate']);
		self::assertSame(0, $new['renewed']);
	}//end testAnEmptyPeriodGivesZeroRenewals()

	/**
	 * The one deliberate difference: the template annualises the unrounded MRR.
	 *
	 * The old code rounds MRR to the cent before multiplying by 12, so a
	 * quarterly 100 gives 33.33 x 12 = 399.96; the template gives 400.00.
	 *
	 * @return void
	 */
	public function testArrIsAnnualisedFromTheUnroundedMonthlyFigure(): void {
		$contracts = [['status' => 'active', 'billingInterval' => 'quarterly', 'valuePerInterval' => 100]];

		self::assertSame(399.96, $this->oldFigures(contracts: $contracts)['arr']);
		self::assertSame(400.0, $this->templateFigures(contracts: $contracts)['arr']);
		self::assertSame(33.33, $this->templateFigures(contracts: $contracts)['mrr']);
	}//end testArrIsAnnualisedFromTheUnroundedMonthlyFigure()

	/**
	 * The template ships in pipelinq's register configuration, owned by pipelinq.
	 *
	 * @return void
	 */
	public function testTheTemplateIsPipelinqsOwn(): void {
		$template = self::shippedTemplate();

		self::assertSame('pipelinq', $template['app']);
		self::assertSame(['register' => 'pipelinq', 'schema' => 'salesContract'], $template['dataSource']);
		self::assertSame(['register' => 'report-templates', 'schema' => 'report-templates', 'slug' => 'contract-figures'], $template['@self']);
	}//end testTheTemplateIsPipelinqsOwn()

	/**
	 * The figures as the old code computes them.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 *
	 * @return array<string, int|float>
	 */
	private function oldFigures(array $contracts): array {
		$appConfig = $this->createStub(IAppConfig::class);
		$service   = new RecurringRevenueService(
			appConfig: $appConfig,
			container: $this->createStub(ContainerInterface::class),
			logger: $this->createStub(LoggerInterface::class),
			registerResolver: new RegisterResolverService($appConfig)
		);
		$statuses  = array_count_values(array_map(static fn (array $contract): string => (string) ($contract['status'] ?? ''), $contracts));

		return [
			'mrr'           => $service->computeMrr(contracts: $contracts),
			'arr'           => $service->computeArr(contracts: $contracts),
			'activeCount'   => ($statuses['active'] ?? 0),
			'expiringCount' => ($statuses['expiring'] ?? 0),
		] + $service->computeRenewalMetrics(contracts: $contracts, periodFrom: self::PERIOD['from'], periodTo: self::PERIOD['to']);
	}//end oldFigures()

	/**
	 * The figures of the shipped template, rendered by the fake engine.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 *
	 * @return array<string, int|float>
	 */
	private function templateFigures(array $contracts): array {
		return (new ContractFiguresTemplateEngineFake(rows: $contracts, period: self::PERIOD))->figures(template: self::shippedTemplate());
	}//end templateFigures()

	/**
	 * The template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/96-contract-renewal.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach (($fragment['components']['objects'] ?? []) as $object) {
			if (($object['slug'] ?? null) === 'contract-figures') {
				return $object;
			}
		}

		self::fail('96-contract-renewal.json ships no contract-figures template');
	}//end shippedTemplate()
}//end class
