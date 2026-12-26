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
 * @spec openspec/changes/pos-staff-sales-template/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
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
use RuntimeException;

/**
 * Renders the template `pos-staff-sales` as json and turns its five grouped
 * sections into one row per staff member.
 *
 * The engine's calculated metric is one value per period, not one per group, so
 * it cannot subtract the refunds per staff member. The template therefore gives
 * the sales and the refunds as separate grouped sums, and the net is taken here:
 *
 *   total(staff)    = SUM(total | confirmed,settled)    - SUM(total | refunded)
 *   totalTax(staff) = SUM(totalTax | confirmed,settled) - SUM(totalTax | refunded)
 *
 * @spec openspec/changes/pos-staff-sales-template/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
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
	 * The section keys the template must carry.
	 *
	 * @var array<int, string>
	 */
	public const SECTION_KEYS = ['transactionCount', 'positiveTotal', 'refundedTotal', 'positiveTax', 'refundedTax'];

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
	 * @spec openspec/changes/pos-staff-sales-template/specs/pos-staff-sales-report/spec.md#requirement-the-pos-staff-sales-report-is-a-report-template-on-openregisters-engine
	 */
	public function staffSalesReport(): array {
		$template = $this->template();
		$period = new ReportPeriod(from: self::ALL_TIME_FROM, to: (new DateTimeImmutable('now'))->format('Y-m-d'));
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);

		$maps = $this->sectionMaps(template: $template, sections: (array)($document['sections'] ?? []));
		return array_values($this->roundedToCents(byStaff: $this->withDisplayNames(byStaff: $this->staffRows(maps: $maps))));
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
	 * Each section's `staffMemberId => value` map, by the section key the template gives it.
	 *
	 * The engine writes the sections in the template's order, so the n-th rendered
	 * section belongs to the template's n-th section.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<int, array<string, mixed>> $sections The rendered sections.
	 *
	 * @return array<string, array<string, float|int>> The maps.
	 *
	 * @throws RuntimeException When the render does not hold every section the report needs.
	 */
	private function sectionMaps(array $template, array $sections): array {
		$maps = [];
		foreach (array_values((array)($template['sections'] ?? [])) as $position => $section) {
			$key = (string)($section['key'] ?? '');
			if (in_array($key, self::SECTION_KEYS, true) === false) {
				continue;
			}

			$maps[$key] = $this->valuesByKey(groups: (array)($sections[$position]['groups'] ?? []));
		}

		$missing = array_diff(self::SECTION_KEYS, array_keys($maps));
		if ($missing !== []) {
			throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' lacks the sections ' . implode(', ', $missing));
		}

		return $maps;
	}//end sectionMaps()

	/**
	 * The groups as a `key => value` map, leaving out groups without a key or with an empty one.
	 *
	 * @param array<int, mixed> $groups The section's groups.
	 *
	 * @return array<string, float|int> The map.
	 */
	private function valuesByKey(array $groups): array {
		$map = [];
		foreach ($groups as $group) {
			$key = (string)($group['key'] ?? '');
			if ($key === '') {
				continue;
			}

			$map[$key] = ($group['value'] ?? 0);
		}

		return $map;
	}//end valuesByKey()

	/**
	 * Combine the grouped sections into one row per staff member.
	 *
	 * @param array<string, array<string, float|int>> $maps Each section's staffMemberId => value map.
	 *
	 * @return array<string, array{staffMemberId: string, displayName: string, transactionCount: int, total: float, totalTax: float}>
	 */
	private function staffRows(array $maps): array {
		$all = [];
		foreach ($maps as $map) {
			$all += $map;
		}

		$byStaff = [];
		foreach (array_keys($all) as $staffId) {
			$byStaff[(string)$staffId] = $this->staffRow(staffId: (string)$staffId, maps: $maps);
		}

		return $byStaff;
	}//end staffRows()

	/**
	 * One staff member's row: the transaction count and the refund-netted totals.
	 *
	 * @param string $staffId The staff member id.
	 * @param array<string, array<string, float|int>> $maps Each section's staffMemberId => value map.
	 *
	 * @return array{staffMemberId: string, displayName: string, transactionCount: int, total: float, totalTax: float}
	 */
	private function staffRow(string $staffId, array $maps): array {
		return [
			'staffMemberId' => $staffId,
			'displayName' => '',
			'transactionCount' => (int)($maps['transactionCount'][$staffId] ?? 0),
			'total' => ((float)($maps['positiveTotal'][$staffId] ?? 0.0) - (float)($maps['refundedTotal'][$staffId] ?? 0.0)),
			'totalTax' => ((float)($maps['positiveTax'][$staffId] ?? 0.0) - (float)($maps['refundedTax'][$staffId] ?? 0.0)),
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
