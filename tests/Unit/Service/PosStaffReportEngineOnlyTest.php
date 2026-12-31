<?php

/**
 * The POS staff sales report keeps no aggregation of its own.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\PosStaffReportService;
use OCA\Pipelinq\Service\PosStaffService;
use PHPUnit\Framework\TestCase;

/**
 * The service reads only the template and answers with the figures the engine rendered.
 */
class PosStaffReportEngineOnlyTest extends TestCase {

	/**
	 * The report reads no transactions and returns the render's figures unchanged.
	 *
	 * The engine below renders figures no transaction could add up to. The object
	 * service is asked once, for the template, and for nothing else, so the only
	 * source the figures can come from is the render.
	 *
	 * @return void
	 */
	public function testTheReportComesFromTheRenderAndReadsNoTransactions(): void {
		$template = [
			'slug' => PosStaffReportService::TEMPLATE_SLUG,
			'sections' => [
				[
					'key' => PosStaffReportService::SECTION_KEY,
					'type' => 'grouped',
					'groupBy' => 'staffMemberId',
					'metrics' => [
						['as' => 'transactionCount', 'label' => 'Transactions'],
						['as' => 'total', 'label' => 'Net sales'],
						['as' => 'totalTax', 'label' => 'Net tax'],
					],
				],
			],
		];

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturnCallback(
			static function (RegisterSchemaSlugs $target) use ($template): array {
				self::assertSame(expected: ['report-templates', 'report-templates'], actual: [$target->register, $target->schema]);
				return [$template];
			}
		);
		$objects->expects($this->never())->method($this->logicalNot(constraint: $this->equalTo(value: 'searchObjectsBySlug')));

		$staff = $this->createMock(originalClassName: PosStaffService::class);
		$staff->method('getStaff')->willReturnCallback(
			static fn (string $id): array => ['displayName' => 'Name-' . $id]
		);

		$engine = new class extends ReportTemplateGenerator {
			/**
			 * Constructor without the engine's own dependencies.
			 */
			public function __construct() {
			}

			/**
			 * A render with fixed figures.
			 *
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod $period The period.
			 * @param string $format The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$table = [
					'columns' => ['staffMemberId', 'Transactions', 'Net sales', 'Net tax'],
					'rows' => [['s7', 4, 1234.567, 259.261], ['s9', 2, -80.0, -16.8]],
				];

				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => json_encode(['sections' => [['table' => $table]]], JSON_THROW_ON_ERROR)];
			}
		};

		$service = new PosStaffReportService(posStaffService: $staff, objectService: $objects, generator: $engine);

		$this->assertSame(
			expected: [
				['staffMemberId' => 's7', 'displayName' => 'Name-s7', 'transactionCount' => 4, 'total' => 1234.57, 'totalTax' => 259.26],
				['staffMemberId' => 's9', 'displayName' => 'Name-s9', 'transactionCount' => 2, 'total' => -80.0, 'totalTax' => -16.8],
			],
			actual: $service->staffSalesReport()
		);
	}//end testTheReportComesFromTheRenderAndReadsNoTransactions()
}//end class
