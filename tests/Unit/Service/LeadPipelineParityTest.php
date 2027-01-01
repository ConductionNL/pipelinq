<?php

/**
 * Parity of the lead-pipeline template with the old lead pipeline report code.
 *
 * RapportageService (getStageValues, getSourcePerformance, getAgingBuckets and
 * getWinLossAnalysis) and the shipped `lead-pipeline` template run over one
 * fixture of leads. The engine is a fake that reads the template's sections the
 * way OpenRegister's engine did on the Nextcloud 35 stack; the template itself
 * is the one pipelinq ships.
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
 * @spec openspec/changes/lead-pipeline-report-template/specs/commercial-dashboard/spec.md#requirement-the-lead-pipeline-report-is-an-engine-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\RapportageService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The template gives the old figures (lead-pipeline-report-template).
 */
final class LeadPipelineParityTest extends TestCase {

	/**
	 * The period of the render, wide enough to hold every fixture lead.
	 *
	 * @var array{from: string, to: string}
	 */
	private const PERIOD = ['from' => '2020-01-01', 'to' => '2035-12-31'];

	/**
	 * Every figure of the template equals the old code's figure on the fixture.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheOldFigures(): void {
		$leads = self::leads();
		$new   = $this->templateFigures(leads: $leads, parameters: []);

		self::assertSame($this->oldFigures(leads: $leads, pipelineId: null), $new);
		self::assertSame(
			[
				['stage' => 'Intake', 'count' => 2, 'totalValue' => 3000.0, 'weightedValue' => 600.0],
				['stage' => 'Offer', 'count' => 3, 'totalValue' => 12000.0, 'weightedValue' => 4500.0],
			],
			$new['stageValues']
		);
		self::assertSame(['wonCount' => 2, 'lostCount' => 1, 'winRate' => 66.7, 'avgWonValue' => 4500.0, 'avgLostValue' => 3000.0, 'avgDaysToClose' => 18.3], $new['winLoss']);
	}//end testTheTemplateGivesTheOldFigures()

	/**
	 * With the pipeline parameter set, the stage values count only that pipeline in both.
	 *
	 * @return void
	 */
	public function testThePipelineParameterNarrowsTheStageValues(): void {
		$leads = self::leads();
		$new   = $this->templateFigures(leads: $leads, parameters: ['pipeline' => 'p2']);

		self::assertSame($this->oldFigures(leads: $leads, pipelineId: 'p2')['stageValues'], $new['stageValues']);
		self::assertSame([['stage' => 'Offer', 'count' => 1, 'totalValue' => 3000.0, 'weightedValue' => 300.0]], $new['stageValues']);
	}//end testThePipelineParameterNarrowsTheStageValues()

	/**
	 * The template ships in pipelinq's register configuration, owned by pipelinq.
	 *
	 * @return void
	 */
	public function testTheTemplateIsPipelinqsOwn(): void {
		$template = self::shippedTemplate();

		self::assertSame('pipelinq', $template['app']);
		self::assertSame(['register' => 'pipelinq', 'schema' => 'lead'], $template['dataSource']);
		self::assertSame(['register' => 'report-templates', 'schema' => 'report-templates', 'slug' => 'lead-pipeline'], $template['@self']);
	}//end testTheTemplateIsPipelinqsOwn()

	/**
	 * Leads across stages, pipelines, sources, statuses and ages.
	 *
	 * Each lead carries its dates twice: `_dateCreated` and `_dateModified`
	 * for the old code, `_created` and `@self.updated` for the engine.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function leads(): array {
		$spec = [
			['Intake', 'p1', 'website', 'open', 1000, 20, 3, 5],
			['Intake', 'p1', 'referral', 'open', 2000, 20, 10, 12],
			['Offer', 'p1', 'website', 'won', 5000, 60, 20, 40],
			['Offer', 'p1', 'referral', 'won', 4000, 30, 45, 60],
			['Offer', 'p2', 'website', 'lost', 3000, 10, 50, 70],
		];
		$leads = [];
		foreach ($spec as [$stage, $pipeline, $source, $status, $value, $score, $modifiedDaysAgo, $createdDaysAgo]) {
			$modified = date('Y-m-d', (time() - (86400 * $modifiedDaysAgo)));
			$created  = date('Y-m-d', (time() - (86400 * $createdDaysAgo)));
			$leads[]  = [
				'stage'              => $stage,
				'pipeline'           => $pipeline,
				'source'             => $source,
				'status'             => $status,
				'value'              => $value,
				'qualificationScore' => $score,
				'_dateModified'      => $modified,
				'_dateCreated'       => $created,
				'_created'           => $created,
				'@self'              => ['updated' => $modified, 'created' => $created],
			];
		}

		return $leads;
	}//end leads()

	/**
	 * The figures as the old code computes them.
	 *
	 * @param array<int, array<string, mixed>> $leads      The leads.
	 * @param string|null                      $pipelineId The pipeline filter of the stage values.
	 *
	 * @return array<string, mixed>
	 */
	private function oldFigures(array $leads, ?string $pipelineId): array {
		$service = $this->oldService(leads: $leads);
		$stages  = $service->getStageValues(pipelineId: $pipelineId);
		usort($stages, static fn (array $a, array $b): int => strcmp($a['stage'], $b['stage']));
		$sources = $service->getSourcePerformance(dateFrom: self::PERIOD['from'], dateTo: self::PERIOD['to']);
		usort($sources, static fn (array $a, array $b): int => strcmp($a['source'], $b['source']));

		return [
			'stageValues'       => array_map(static fn (array $row): array => ['stage' => $row['stage'], 'count' => $row['count'], 'totalValue' => round($row['totalValue'], 2), 'weightedValue' => round($row['weightedValue'], 2)], $stages),
			'sourcePerformance' => $sources,
			'agingCounts'       => array_values(array_map(static fn (array $bucket): int => $bucket['count'], $service->getAgingBuckets())),
			'winLoss'           => $service->getWinLossAnalysis(dateFrom: self::PERIOD['from'], dateTo: self::PERIOD['to']),
		];
	}//end oldFigures()

	/**
	 * The figures of the shipped template, rendered by the fake engine, in the old code's shapes.
	 *
	 * @param array<int, array<string, mixed>> $leads      The leads.
	 * @param array<string, mixed>             $parameters The template parameters that have a value.
	 *
	 * @return array<string, mixed>
	 */
	private function templateFigures(array $leads, array $parameters): array {
		$render = (new LeadPipelineTemplateEngineFake(rows: $leads, period: self::PERIOD, parameters: $parameters, today: time()))->render(template: self::shippedTemplate());

		$stages = [];
		foreach ($render['stageValues'] as $stage => $row) {
			$stages[] = ['stage' => (string) $stage, 'count' => $row['count'], 'totalValue' => round((float) $row['totalValue'], 2), 'weightedValue' => (float) $row['weightedValue']];
		}

		$sources = [];
		foreach ($render['sourcePerformance'] as $source => $row) {
			$sources[] = ['source' => (string) $source, 'total' => $row['total'], 'won' => (int) $row['won'], 'conversionRate' => (float) $row['conversionRate'], 'avgWonValue' => (float) ($row['avgWonValue'] ?? 0.0)];
		}

		return [
			'stageValues'       => $stages,
			'sourcePerformance' => $sources,
			'agingCounts'       => $render['agingBuckets'],
			'winLoss'           => [
				'wonCount'       => (int) $render['wonCount'],
				'lostCount'      => (int) $render['lostCount'],
				'winRate'        => (float) $render['winRate'],
				'avgWonValue'    => (float) $render['avgWonValue'],
				'avgLostValue'   => (float) $render['avgLostValue'],
				'avgDaysToClose' => (float) $render['daysToClose'],
			],
		];
	}//end templateFigures()

	/**
	 * The old report service over the leads.
	 *
	 * @param array<int, array<string, mixed>> $leads The leads.
	 *
	 * @return RapportageService
	 */
	private function oldService(array $leads): RapportageService {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ($key) {
				'register'   => 'pipelinq',
				'lead_schema' => 'lead',
				default      => $default,
			}
		);
		$objects = new class($leads) extends ObjectService {

			/**
			 * @param array<int, array<string, mixed>> $leads The leads.
			 */
			public function __construct(private array $leads) {
			}

			/**
			 * @param array<string, mixed> $config        The query configuration.
			 * @param bool                 $_rbac         Whether to enforce RBAC checks.
			 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(
				array $config = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				return $this->leads;
			}
		};

		return new RapportageService(
			appConfig: $appConfig,
			logger: $this->createStub(LoggerInterface::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end oldService()

	/**
	 * The template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/98-lead-pipeline-report.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach (($fragment['components']['objects'] ?? []) as $object) {
			if (($object['slug'] ?? null) === 'lead-pipeline') {
				return $object;
			}
		}

		self::fail('98-lead-pipeline-report.json ships no lead-pipeline template');
	}//end shippedTemplate()
}//end class
