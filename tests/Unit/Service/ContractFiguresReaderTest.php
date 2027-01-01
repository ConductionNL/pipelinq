<?php

/**
 * Tests for ContractFiguresReader.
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
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\ContractFiguresReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The reader turns the engine's render of `contract-figures` into the figures the routes answer.
 */
final class ContractFiguresReaderTest extends TestCase {

	/**
	 * The summary reads the recurring revenue row of the render.
	 *
	 * @return void
	 */
	public function testSummaryReadsTheRecurringRevenueRow(): void {
		$reader = $this->reader(engine: $this->engine());

		self::assertSame(['mrr' => 750.5, 'arr' => 9006.0, 'activeCount' => 3, 'expiringCount' => 1], $reader->summary());
	}//end testSummaryReadsTheRecurringRevenueRow()

	/**
	 * The renewals are rendered over the asked period and read from their own row.
	 *
	 * @return void
	 */
	public function testRenewalsAreRenderedOverTheAskedPeriod(): void {
		$engine = $this->engine();
		$reader = $this->reader(engine: $engine);

		self::assertSame(['renewed' => 2, 'churned' => 1, 'renewalRate' => 66.7, 'churnedMrr' => 200.0], $reader->renewals(from: '2026-01-01', to: '2026-12-31'));
		self::assertSame('2026-01-01', $engine->period?->from);
		self::assertSame('2026-12-31', $engine->period?->to);
		self::assertSame('json', $engine->format);
	}//end testRenewalsAreRenderedOverTheAskedPeriod()

	/**
	 * A render that lacks a section is an error, never a row of zeros.
	 *
	 * @return void
	 */
	public function testARenderWithoutASectionFails(): void {
		$engine = $this->engine();
		$engine->document = ['sections' => [$engine->document['sections'][0]]];

		$this->expectException(RuntimeException::class);
		$this->reader(engine: $engine)->summary();
	}//end testARenderWithoutASectionFails()

	/**
	 * A template that is not installed is an error.
	 *
	 * @return void
	 */
	public function testAMissingTemplateFails(): void {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn([]);

		$this->expectException(RuntimeException::class);
		(new ContractFiguresReader(objectService: $objects, generator: $this->engine()))->summary();
	}//end testAMissingTemplateFails()

	/**
	 * A reader over a template that names the two sections and the given engine.
	 *
	 * @param ReportTemplateGenerator $engine The fake engine.
	 *
	 * @return ContractFiguresReader
	 */
	private function reader(ReportTemplateGenerator $engine): ContractFiguresReader {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn(
			[
				[
					'slug'     => 'contract-figures',
					'sections' => [['key' => 'recurringRevenue'], ['key' => 'renewals']],
				],
			]
		);

		return new ContractFiguresReader(objectService: $objects, generator: $engine);
	}//end reader()

	/**
	 * An engine that answers a fixed render and remembers what it was asked.
	 *
	 * @return ReportTemplateGenerator&object{document: array<string, mixed>, format: ?string, period: ?ReportPeriod}
	 */
	private function engine(): ReportTemplateGenerator {
		return new class extends ReportTemplateGenerator {
			/**
			 * The json document the engine answers.
			 *
			 * @var array<string, mixed>
			 */
			public array $document = [
				'sections' => [
					['table' => ['rows' => [['Recurring revenue', 750.5, 9006.0, 3, 1]]]],
					['table' => ['rows' => [['Renewals', 2, 1, 66.7, 200.0]]]],
				],
			];

			/**
			 * The last format asked.
			 *
			 * @var string|null
			 */
			public ?string $format = null;

			/**
			 * The last period asked.
			 *
			 * @var ReportPeriod|null
			 */
			public ?ReportPeriod $period = null;

			/**
			 * No engine dependencies are needed.
			 */
			public function __construct() {
			}

			/**
			 * Answer the fixed document.
			 *
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->format = $format;
				$this->period = $period;

				return ['mime' => 'application/json', 'filename' => 'contract-figures.' . $format, 'bytes' => json_encode($this->document, JSON_THROW_ON_ERROR)];
			}
		};
	}//end engine()
}//end class
