<?php

/**
 * Parity test for the POS staff sales report on OpenRegister's report engine.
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
 * Renders the template pipelinq ships over one fixture, with a fake engine that
 * applies each section's filters, metric and grouping, and compares the report
 * with the figures the old PHP reduce gave for the same fixture.
 */
class PosStaffReportGoldenTest extends TestCase {
	/**
	 * Transactions over three staff members, a draft, an empty staff id and a null one.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['staffMemberId' => 's2', 'status' => 'confirmed', 'total' => 200.004, 'totalTax' => 42.001],
		['staffMemberId' => 's1', 'status' => 'confirmed', 'total' => 100.00, 'totalTax' => 21.00],
		['staffMemberId' => 's1', 'status' => 'settled', 'total' => 50.00, 'totalTax' => 10.50],
		['staffMemberId' => 's1', 'status' => 'refunded', 'total' => 30.00, 'totalTax' => 6.30],
		['staffMemberId' => 's3', 'status' => 'refunded', 'total' => 12.50, 'totalTax' => 2.10],
		['staffMemberId' => 's2', 'status' => 'draft', 'total' => 9.00, 'totalTax' => 1.00],
		['staffMemberId' => '', 'status' => 'confirmed', 'total' => 5.00, 'totalTax' => 1.00],
		['staffMemberId' => null, 'status' => 'confirmed', 'total' => 7.00, 'totalTax' => 1.00],
	];

	/**
	 * The template rendered by the engine gives the same figures as the old reduce.
	 *
	 * @return void
	 */
	public function testTemplateGivesTheOldFigures(): void {
		$engine = $this->engine();
		$report = $this->service(engine: $engine, template: self::shippedTemplate())->staffSalesReport();

		$byStaff = [];
		foreach ($report as $row) {
			$byStaff[$row['staffMemberId']] = [$row['transactionCount'], $row['total'], $row['totalTax']];
		}

		ksort($byStaff);
		$this->assertSame(self::oldReduce(rows: self::ROWS), $byStaff);
		$this->assertSame('json', $engine->format);
		$this->assertSame('1970-01-01', $engine->period->from);
	}//end testTemplateGivesTheOldFigures()

	/**
	 * The exact rows, in the engine's group order as before: names from posStaff, the id when the lookup fails, rounded to cents.
	 *
	 * @return void
	 */
	public function testReportRows(): void {
		$report = $this->service(engine: $this->engine(), template: self::shippedTemplate())->staffSalesReport();

		$this->assertSame(
			[
				['staffMemberId' => 's2', 'displayName' => 'Name-s2', 'transactionCount' => 1, 'total' => 200.0, 'totalTax' => 42.0],
				['staffMemberId' => 's1', 'displayName' => 'Name-s1', 'transactionCount' => 3, 'total' => 120.0, 'totalTax' => 25.2],
				['staffMemberId' => 's3', 'displayName' => 's3', 'transactionCount' => 1, 'total' => -12.5, 'totalTax' => -2.1],
			],
			$report
		);
	}//end testReportRows()

	/**
	 * Without the template installed the report is refused, not guessed.
	 *
	 * @return void
	 */
	public function testMissingTemplateIsRefused(): void {
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('pos-staff-sales is not installed');

		$this->service(engine: $this->engine(), template: null)->staffSalesReport();
	}//end testMissingTemplateIsRefused()

	/**
	 * A template that lost its grouped section is refused.
	 *
	 * @return void
	 */
	public function testTemplateWithoutTheSectionIsRefused(): void {
		$template = self::shippedTemplate();
		$template['sections'] = [];

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('lacks the section staffSales');

		$this->service(engine: $this->engine(), template: $template)->staffSalesReport();
	}//end testTemplateWithoutTheSectionIsRefused()

	/**
	 * A section that lost a calculated column is refused.
	 *
	 * @return void
	 */
	public function testTemplateWithoutAColumnIsRefused(): void {
		$template = self::shippedTemplate();
		array_pop($template['sections'][0]['metrics']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('lacks the columns totalTax');

		$this->service(engine: $this->engine(), template: $template)->staffSalesReport();
	}//end testTemplateWithoutAColumnIsRefused()

	/**
	 * The shipped template is one grouped section with the engine's own net columns, no separate refund sums.
	 *
	 * @return void
	 */
	public function testTheTemplateNetsTheRefundsItself(): void {
		$sections = self::shippedTemplate()['sections'];

		$this->assertCount(1, $sections);
		$this->assertSame('grouped', $sections[0]['type']);
		$this->assertSame(['transactionCount', 'total', 'totalTax'], array_column($sections[0]['metrics'], 'as'));
		$this->assertSame("SUM(total, status!='refunded') - SUM(total, status='refunded')", $sections[0]['metrics'][1]['expression']);
		$this->assertSame(2, $sections[0]['metrics'][1]['decimals']);
	}//end testTheTemplateNetsTheRefundsItself()

	/**
	 * The template as pipelinq ships it in its register configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/pipelinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($register['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? null) === 'report-templates' && ($object['slug'] ?? null) === PosStaffReportService::TEMPLATE_SLUG) {
				return $object;
			}
		}

		self::fail('pipelinq_register.json ships no pos-staff-sales template');
	}//end shippedTemplate()

	/**
	 * The figures the old PHP reduce gave: per non-empty staff id, the count of final
	 * transactions and the totals with refunds subtracted, rounded to cents.
	 *
	 * @param array<int, array<string, mixed>> $rows The transactions.
	 *
	 * @return array<string, array{0: int, 1: float, 2: float}>
	 */
	private static function oldReduce(array $rows): array {
		$out = [];
		foreach ($rows as $tx) {
			$staffId = (string)($tx['staffMemberId'] ?? '');
			if ($staffId === '' || in_array($tx['status'], ['confirmed', 'settled', 'refunded'], true) === false) {
				continue;
			}

			$sign = ($tx['status'] === 'refunded') ? -1.0 : 1.0;
			$out[$staffId] ??= [0, 0.0, 0.0];
			$out[$staffId][0]++;
			$out[$staffId][1] += ($sign * (float)$tx['total']);
			$out[$staffId][2] += ($sign * (float)$tx['totalTax']);
		}

		foreach (array_keys($out) as $staffId) {
			$out[$staffId][1] = round($out[$staffId][1], 2);
			$out[$staffId][2] = round($out[$staffId][2], 2);
		}

		ksort($out);
		return $out;
	}//end oldReduce()

	/**
	 * A fake engine: each grouped section's metric over the fixture rows its filters keep.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function engine(): ReportTemplateGenerator {
		return new class(self::ROWS) extends ReportTemplateGenerator {
			/**
			 * The format asked for.
			 *
			 * @var string
			 */
			public string $format = '';

			/**
			 * The period asked for.
			 *
			 * @var ReportPeriod|null
			 */
			public ?ReportPeriod $period = null;

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows The fixture.
			 */
			public function __construct(
				private array $rows,
			) {
			}

			/**
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod $period The period.
			 * @param string $format The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->format = $format;
				$this->period = $period;
				$sections = [];
				foreach ($template['sections'] as $section) {
					$sections[] = $this->rendered(section: $section);
				}

				return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => json_encode(['sections' => $sections], JSON_THROW_ON_ERROR)];
			}

			/**
			 * A section as OpenRegister's JsonReportWriter writes a multi-column grouped section:
			 * `groups` with only the first column's `value`, and a `table` with one row per group,
			 * the key first and then one cell per column.
			 *
			 * @param array<string, mixed> $section The section.
			 *
			 * @return array<string, mixed>
			 */
			private function rendered(array $section): array {
				$groups = $this->groups(section: $section);
				$first = (string)$section['metrics'][0]['as'];
				$columns = [$section['groupBy']];
				foreach ($section['metrics'] as $metric) {
					$columns[] = $metric['label'];
				}

				$rows = [];
				$firstValues = [];
				foreach ($groups as $group) {
					$row = [$group['key']];
					foreach ($section['metrics'] as $metric) {
						$row[] = $group['values'][$metric['as']];
					}

					$rows[] = $row;
					$firstValues[] = ['key' => $group['key'], 'value' => $group['values'][$first]];
				}

				return [
					'title' => $section['title'],
					'type' => $section['type'],
					'groups' => $firstValues,
					'table' => ['columns' => $columns, 'rows' => $rows],
				];
			}

			/**
			 * The section's groups: one `values` map by column, each column as the engine computes it.
			 *
			 * @param array<string, mixed> $section The section.
			 *
			 * @return array<int, array{key: string, values: array<string, float|int>}>
			 */
			private function groups(array $section): array {
				$groups = [];
				foreach ($this->rows as $row) {
					if ($this->kept(row: $row, filters: ($section['filters'] ?? [])) === false) {
						continue;
					}

					$key = (string)$row[$section['groupBy']];
					$groups[$key] ??= ['key' => $key, 'values' => []];
					foreach ($section['metrics'] as $metric) {
						$column = (string)$metric['as'];
						$groups[$key]['values'][$column] = (($groups[$key]['values'][$column] ?? 0) + $this->contribution(metric: $metric, row: $row));
					}
				}

				return array_values($groups);
			}

			/**
			 * What one row adds to a column: 1 for a count, and for the net expression the signed field.
			 *
			 * @param array<string, mixed> $metric The column.
			 * @param array<string, mixed> $row The row.
			 *
			 * @return float|int
			 */
			private function contribution(array $metric, array $row): float|int {
				if (($metric['metric'] ?? '') === 'count') {
					return 1;
				}

				$matched = preg_match("/^SUM\\((\\w+), status!='refunded'\\) - SUM\\(\\1, status='refunded'\\)$/", (string)$metric['expression'], $found);
				if ($matched !== 1) {
					throw new \LogicException('The fake engine does not know ' . $metric['expression']);
				}

				return ((($row['status'] === 'refunded') ? -1.0 : 1.0) * (float)$row[$found[1]]);
			}

			/**
			 * @param array<string, mixed> $row The row.
			 * @param array<string, mixed> $filters Equality or `in` filters.
			 *
			 * @return bool
			 */
			private function kept(array $row, array $filters): bool {
				foreach ($filters as $field => $wanted) {
					$allowed = is_array($wanted) ? $wanted['in'] : [$wanted];
					if (in_array($row[$field] ?? null, $allowed, true) === false) {
						return false;
					}
				}

				return true;
			}
		};
	}//end engine()

	/**
	 * A service on the fake engine; the template store holds the given template; s3's name lookup fails.
	 *
	 * @param ReportTemplateGenerator $engine The engine.
	 * @param array<string, mixed>|null $template The installed template, or null for none.
	 *
	 * @return PosStaffReportService
	 */
	private function service(ReportTemplateGenerator $engine, ?array $template): PosStaffReportService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (RegisterSchemaSlugs $target, array $filters) use ($template): array {
				self::assertSame(['report-templates', 'report-templates'], [$target->register, $target->schema]);
				self::assertSame(['slug' => 'pos-staff-sales'], $filters);
				return ($template === null) ? [] : [$template];
			}
		);
		$staff = $this->createMock(PosStaffService::class);
		$staff->method('getStaff')->willReturnCallback(
			static function (string $id): array {
				if ($id === 's3') {
					throw new \RuntimeException('gone');
				}

				return ['displayName' => 'Name-' . $id];
			}
		);

		return new PosStaffReportService(posStaffService: $staff, objectService: $objects, generator: $engine);
	}//end service()
}//end class
