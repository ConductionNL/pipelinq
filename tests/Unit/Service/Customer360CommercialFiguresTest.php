<?php

/**
 * Unit tests for Customer360CommercialFigures.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\Customer360CommercialFigures;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The commercial figures are the engine's render of the commercial sections, weighed and combined as the old overview did.
 */
class Customer360CommercialFiguresTest extends TestCase {

	/**
	 * The commercial section keys, in template order.
	 *
	 * @var array<int, string>
	 */
	private const KEYS = ['closedLeadsByStatus', 'closedLeadValueByStatus', 'settledSalesTotal', 'confirmedSalesTotal', 'openLeadValue', 'openLeadCount', 'openLeadWeights'];

	/**
	 * A whole overview: realised figures for both windows, the weighted open pipeline, the share and the cover.
	 *
	 * @return void
	 */
	public function testCommercialCombinesTheSections(): void {
		$render = self::render(groups: [
			'closedLeadsByStatus' => [['key' => 'won', 'value' => 1], ['key' => 'lost', 'value' => 3]],
			'closedLeadValueByStatus' => [['key' => 'won', 'value' => 2000]],
			'settledSalesTotal' => [['key' => 'settled', 'value' => 100]],
			'confirmedSalesTotal' => [],
			'openLeadValue' => [['key' => 'open', 'value' => 8000]],
			'openLeadCount' => [['key' => 'open', 'value' => 2]],
		], rows: [[6000, '', 'p1', 'deal'], [2000, 40, 'p1', 'offer'], ['Showing the first 2 of 3 open leads (limit 2).']]);

		// 6000 has no score, so its deal stage weighs it at 60%; 2000 is weighed by its score of 40.
		$figures = $this->figures(documents: [$render, $render, $render], target: 5000)->commercial(template: self::template(), scope: ['period' => 'quarter', 'leadFilter' => []]);

		$this->assertSame(
			[2100.0, 2000.0, 25.0, 2000.0, 1, 3, 4400.0, 8000.0, 2, 1, 25, 3000.0, 2.7],
			[
				$figures['revenue'],
				$figures['wonValue'],
				$figures['winRate'],
				$figures['avgDealSize'],
				$figures['wonCount'],
				$figures['lostCount'],
				$figures['weightedForecast'],
				$figures['openPipelineValue'],
				$figures['openCount'],
				$figures['scoredOpenCount'],
				$figures['wonShareOfOpen'],
				$figures['targetRemaining'],
				$figures['pipelineCover'],
			]
		);
		$this->assertSame(2100.0, $figures['previousPeriod']['revenue']);
	}//end testCommercialCombinesTheSections()

	/**
	 * An unknown period and a template without the rows section are refused.
	 *
	 * @return void
	 */
	public function testUnknownPeriodAndMissingRowsSectionAreRefused(): void {
		try {
			$this->figures(documents: [], target: 0)->realisedCommercial(template: self::template(), period: 'decade');
			$this->fail('An unknown period is refused');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Invalid period', $e->getMessage());
		}

		$template = self::template();
		array_pop($template['sections']);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('openLeadWeights');
		$this->figures(documents: [self::render(groups: [], rows: [])], target: 0)->openPipeline(template: $template, leadFilter: []);
	}//end testUnknownPeriodAndMissingRowsSectionAreRefused()

	/**
	 * The figures over a fake engine answering the documents in turn, a pipeline p1 whose deal stage has a 60% chance, and a target.
	 *
	 * @param array<int, array<string, mixed>> $documents The json renders.
	 * @param integer                          $target    The pipeline target.
	 *
	 * @return Customer360CommercialFigures
	 */
	private function figures(array $documents, int $target): Customer360CommercialFigures {
		$pipeline = $this->createMock(ObjectEntityInterface::class);
		$pipeline->method('getObject')->willReturn(['stages' => [['name' => 'deal', 'probability' => 60], ['name' => 'offer', 'probability' => 10]]]);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(static fn(int|string $id): ?ObjectEntityInterface => ($id === 'p1' ? $pipeline : null));

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturnCallback(static fn(): DateTime => new DateTime('2026-12-30 00:00:00'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn($target);

		$engine = new class($documents) extends ReportTemplateGenerator {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $documents The answers.
			 */
			public function __construct(private array $documents) {
			}

			/**
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => (string)json_encode(array_shift($this->documents))];
			}
		};

		return new Customer360CommercialFigures(objectService: $objects, generator: $engine, clock: $clock, appConfig: $appConfig);
	}//end figures()

	/**
	 * The commercial sections of the template.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return ['slug' => 'customer-360', 'sections' => array_map(static fn(string $key): array => ['key' => $key, 'type' => 'grouped'], self::KEYS)];
	}//end template()

	/**
	 * A json render with the given groups per section and the rows of the weights table.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $groups Groups by section key.
	 * @param array<int, array<int, mixed>>                   $rows   The weights table's rows.
	 *
	 * @return array<string, mixed>
	 */
	private static function render(array $groups, array $rows): array {
		$sections = [];
		foreach (self::KEYS as $key) {
			$sections[] = ['key' => $key, 'groups' => ($groups[$key] ?? []), 'table' => ['rows' => ($key === 'openLeadWeights' ? $rows : [])]];
		}

		return ['sections' => $sections];
	}//end render()
}//end class
