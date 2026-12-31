<?php

/**
 * Pipelinq PosStaffReportService.
 *
 * The per-staff sales report (pos-staff-pin-permissions REQ-PSP-008), read from
 * OpenRegister's report engine: the template `pos-staff-sales` that pipelinq ships
 * in its register configuration groups the fiscally final posTransaction objects
 * by staffMemberId, and this service only nets the refunds and names the staff.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Kernel\Contracts\PosStaffReportServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use Override;
use RuntimeException;

/**
 * Renders the template `pos-staff-sales` as json and turns its one grouped
 * section into one row per staff member.
 *
 * The template nets the refunds itself, per staff member, with the engine's
 * conditional SUM in calculated columns, so this service only names the staff:
 *
 *   total    = SUM(total, status!='refunded')    - SUM(total, status='refunded')
 *   totalTax = SUM(totalTax, status!='refunded') - SUM(totalTax, status='refunded')
 *
 * @spec openspec/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
 */
class PosStaffReportService implements PosStaffReportServiceInterface {
	use CastingPayloadToArray;

	/**
	 * The slug of the template, in OpenRegister's report-templates register.
	 *
	 * @var string
	 */
	public const TEMPLATE_SLUG = 'pos-staff-sales';

	/**
	 * The register and schema slug of OpenRegister's report templates.
	 *
	 * @var string
	 */
	private const TEMPLATES = 'report-templates';

	/**
	 * The first day of the period the report counts: every transaction ever made.
	 *
	 * @var string
	 */
	private const ALL_TIME_FROM = '1970-01-01';

	/**
	 * The key of the template's one grouped section.
	 *
	 * @var string
	 */
	public const SECTION_KEY = 'staffSales';

	/**
	 * The calculated columns the section must list, by their `as` key.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = ['transactionCount', 'total', 'totalTax'];

	/**
	 * Constructor.
	 *
	 * @param PosStaffService $posStaffService The POS staff service (for name lookup).
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service, to load the template.
	 * @param ReportTemplateGenerator $generator OpenRegister's report engine.
	 */
	public function __construct(
		private PosStaffService $posStaffService,
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
	) {
	}//end __construct()

	/**
	 * Build the per-staff sales report from the engine's render of the template.
	 *
	 * @return array<int, array{staffMemberId: string, displayName: string, transactionCount: int, total: float, totalTax: float}> Per-staff rows.
	 *
	 * @throws RuntimeException When the template is not installed or the engine refuses the render.
	 *
	 * @spec openspec/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
	 */
	#[Override]
	public function staffSalesReport(): array {
		$template = $this->template();
		$period = new ReportPeriod(from: self::ALL_TIME_FROM, to: (new DateTimeImmutable('now'))->format('Y-m-d'));
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$groups = $this->sectionGroups(template: $template, sections: (array)($document['sections'] ?? []));
		return array_values($this->roundedToCents(byStaff: $this->withDisplayNames(byStaff: $this->staffRows(groups: $groups))));
	}//end staffSalesReport()

	/**
	 * The template object's data, read with the caller's rights.
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @throws RuntimeException When the template is not installed.
	 */
	private function template(): array {
		$found = $this->objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::TEMPLATES, schema: self::TEMPLATES),
			filters: ['slug' => self::TEMPLATE_SLUG]
		);

		foreach ((array)$found as $object) {
			$template = $this->toArray(object: $object);
			if (($template['slug'] ?? null) === self::TEMPLATE_SLUG) {
				return $template;
			}
		}

		throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' is not installed');
	}//end template()

	/**
	 * The groups the rendered staff section holds, each with its `values` by column.
	 *
	 * The engine writes the sections in the template's order, so the n-th rendered
	 * section belongs to the template's n-th section. A section with several columns
	 * reaches the json as `table.rows`: the group key first, then one cell per column.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<int, array<string, mixed>> $sections The rendered sections.
	 *
	 * @return array<int, array{key: string, values: array<string, mixed>}> The section's groups.
	 *
	 * @throws RuntimeException When the template lacks the section or a column, or the render does not hold the section.
	 */
	private function sectionGroups(array $template, array $sections): array {
		$position = $this->sectionPosition(template: $template);
		$section = (array)(array_values((array)$template['sections'])[$position]);

		$this->assertColumns(section: $section);
		if (isset($sections[$position]) === false) {
			throw new RuntimeException('The report render of ' . self::TEMPLATE_SLUG . ' lacks the section ' . self::SECTION_KEY);
		}

		return $this->groupsFromTable(columns: $this->columnKeys(section: $section), rows: (array)($sections[$position]['table']['rows'] ?? []));
	}//end sectionGroups()

	/**
	 * Where the staff section sits in the template.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return int The section's position.
	 *
	 * @throws RuntimeException When the template lacks the section.
	 */
	private function sectionPosition(array $template): int {
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			if ((string)($section['key'] ?? '') === self::SECTION_KEY) {
				return $position;
			}
		}

		throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' lacks the section ' . self::SECTION_KEY);
	}//end sectionPosition()

	/**
	 * The `as` keys of a section's columns, in the template's order.
	 *
	 * @param array<string, mixed> $section The template's section.
	 *
	 * @return array<int, string> The keys.
	 */
	private function columnKeys(array $section): array {
		$keys = [];
		foreach ((array)($section['metrics'] ?? []) as $metric) {
			$keys[] = (string)($metric['as'] ?? '');
		}

		return $keys;
	}//end columnKeys()

	/**
	 * Refuse a section that does not list the columns the report reads.
	 *
	 * @param array<string, mixed> $section The template's section.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a column is missing.
	 */
	private function assertColumns(array $section): void {
		$missing = array_diff(self::COLUMNS, $this->columnKeys(section: $section));
		if ($missing !== []) {
			throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' lacks the columns ' . implode(', ', $missing));
		}
	}//end assertColumns()

	/**
	 * The table's rows as groups: the key and a `column => cell` map.
	 *
	 * @param array<int, string> $columns The column keys, in order.
	 * @param array<int, mixed> $rows The table rows.
	 *
	 * @return array<int, array{key: string, values: array<string, mixed>}> The groups.
	 */
	private function groupsFromTable(array $columns, array $rows): array {
		$groups = [];
		foreach ($rows as $row) {
			$cells = array_values((array)$row);
			$cells = array_pad($cells, (count($columns) + 1), null);
			$groups[] = ['key' => (string)$cells[0], 'values' => array_combine($columns, array_slice($cells, 1, count($columns)))];
		}

		return $groups;
	}//end groupsFromTable()

	/**
	 * One row per staff member, from the section's groups.
	 *
	 * A group without a key, or with an empty one, is left out.
	 *
	 * @param array<int, mixed> $groups The section's groups: `key` and a `values` map by column.
	 *
	 * @return array<string, array{staffMemberId: string, displayName: string, transactionCount: int, total: float, totalTax: float}>
	 */
	private function staffRows(array $groups): array {
		$byStaff = [];
		foreach ($groups as $group) {
			$staffId = (string)($group['key'] ?? '');
			if ($staffId !== '') {
				$byStaff[$staffId] = $this->staffRow(staffId: $staffId, values: (array)($group['values'] ?? []));
			}
		}

		return $byStaff;
	}//end staffRows()

	/**
	 * One staff member's row from the group's column values.
	 *
	 * @param string $staffId The staff member id.
	 * @param array<string, mixed> $values The group's cells by column.
	 *
	 * @return array{staffMemberId: string, displayName: string, transactionCount: int, total: float, totalTax: float}
	 */
	private function staffRow(string $staffId, array $values): array {
		return [
			'staffMemberId' => $staffId,
			'displayName' => '',
			'transactionCount' => (int)($values['transactionCount'] ?? 0),
			'total' => (float)($values['total'] ?? 0.0),
			'totalTax' => (float)($values['totalTax'] ?? 0.0),
		];
	}//end staffRow()

	/**
	 * Resolve display names from posStaff. Failures fall back to the UUID.
	 *
	 * @param array<string, array<string, mixed>> $byStaff The per-staff rows.
	 *
	 * @return array<string, array<string, mixed>> The rows with their display names.
	 */
	private function withDisplayNames(array $byStaff): array {
		foreach (array_keys($byStaff) as $staffId) {
			try {
				$staff = $this->posStaffService->getStaff(id: (string)$staffId);
				$byStaff[$staffId]['displayName'] = (string)($staff['displayName'] ?? $staffId);
			} catch (\Throwable $e) {
				$byStaff[$staffId]['displayName'] = (string)$staffId;
			}
		}

		return $byStaff;
	}//end withDisplayNames()

	/**
	 * Round monetary values to cents (server-authoritative).
	 *
	 * @param array<string, array<string, mixed>> $byStaff The per-staff rows.
	 *
	 * @return array<string, array<string, mixed>> The rounded rows.
	 */
	private function roundedToCents(array $byStaff): array {
		foreach (array_keys($byStaff) as $staffId) {
			$byStaff[$staffId]['total'] = round($byStaff[$staffId]['total'], 2);
			$byStaff[$staffId]['totalTax'] = round($byStaff[$staffId]['totalTax'], 2);
		}

		return $byStaff;
	}//end roundedToCents()
}//end class
