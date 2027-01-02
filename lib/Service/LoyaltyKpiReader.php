<?php

/**
 * Pipelinq LoyaltyKpiReader.
 *
 * The figures of one loyalty programme, read from OpenRegister's report engine:
 * the template `loyalty` that pipelinq ships in its register configuration counts
 * the programme's accounts and sums its ledger, and this class binds the programme,
 * renders the template as json and reads the figures out of its sections.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use RuntimeException;

/**
 * Reads a loyalty programme's figures from the engine's render of the `loyalty` template.
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */
class LoyaltyKpiReader {
	use CastingPayloadToArray;

	public const TEMPLATE_SLUG = 'loyalty';

	private const TEMPLATES = 'report-templates';

	private const ALL_TIME_FROM = '1970-01-01';

	/**
	 * The key a tier distribution uses for accounts without a tier, as the old report did.
	 */
	public const NO_TIER = 'unassigned';

	/**
	 * The ledger figures of the `points` section, in the order the template declares them.
	 */
	public const POINT_FIGURES = ['pointsIssued', 'pointsRedeemed', 'pointsExpired', 'breakagePercent', 'redemptionRate'];

	/**
	 * The file formats the engine writes the report in.
	 */
	public const EXPORT_FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The object service, to read the installed template.
	 * @param ReportTemplateGenerator $generator The report engine.
	 * @param ReportParameters $parameters Binds the programme into the template.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly ReportParameters $parameters,
	) {
	}//end __construct()

	/**
	 * The programme's account and ledger figures for a period.
	 *
	 * @param array{programmeId: string, from?: string|null, to?: string|null, pointValue?: float} $query The programme and the period (Y-m-d):
	 *                                                                                                  null `from` is all time, null `to` is today;
	 *                                                                                                  `pointValue` prices the liability.
	 *
	 * @return array<string, mixed> activeAccounts, tierDistribution, outstandingPoints, estimatedLiability and the ledger figures.
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks a section.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
	 */
	public function figures(array $query): array {
		$sections = $this->renderedSections(query: $query);
		$outstanding = $this->metricValues(
			section: $this->section(sections: $sections, key: 'outstandingPoints'),
			names: ['outstandingPoints', 'estimatedLiability']
		);
		$points = $this->metricValues(section: $this->section(sections: $sections, key: 'points'), names: self::POINT_FIGURES);

		return [
			'activeAccounts' => (int)$this->totalValue(section: $this->section(sections: $sections, key: 'activeAccounts')),
			'tierDistribution' => $this->tierDistribution(section: $this->section(sections: $sections, key: 'tierDistribution')),
			'outstandingPoints' => (int)$outstanding['outstandingPoints'],
			'estimatedLiability' => round((float)$outstanding['estimatedLiability'], 2),
		] + $this->pointFigures(values: $points);
	}//end figures()

	/**
	 * The points and accounts of a programme that pass an inactivity cutoff, from the engine's render.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $cutoff The day (Y-m-d): accounts last active before it, holding points, count.
	 *
	 * @return array{points: int, accounts: int}
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks a section.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
	 */
	public function expiring(string $programmeId, string $cutoff): array {
		$template = $this->parameters->bind(template: $this->template(), values: ['programmeId' => $programmeId, 'expiryCutoff' => $cutoff]);
		$rendered = $this->generator->generate(template: $template, period: $this->period(query: []), format: 'json');
		$sections = $this->sectionsByKey(template: $template, document: json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
		$points = $this->metricValues(section: $this->section(sections: $sections, key: 'expiringPoints'), names: ['expiringPoints']);

		return [
			'points' => (int)$points['expiringPoints'],
			'accounts' => (int)$this->totalValue(section: $this->section(sections: $sections, key: 'expiringAccounts')),
		];
	}//end expiring()

	/**
	 * The programme's report as a file from the engine's own writer, for downloads and schedules.
	 *
	 * @param array{programmeId: string, from?: string|null, to?: string|null, pointValue?: float} $query The programme and the period, as for figures().
	 * @param string $format One of EXPORT_FORMATS.
	 *
	 * @return array{mime: string, filename: string, bytes: string} The rendered file.
	 *
	 * @throws InvalidArgumentException When the format is not one the engine writes as a file.
	 * @throws RuntimeException When the template is not installed.
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
	 */
	public function export(array $query, string $format): array {
		$format = strtolower($format);
		if (in_array($format, self::EXPORT_FORMATS, true) === false) {
			throw new InvalidArgumentException('Unknown loyalty report format: ' . $format);
		}

		$template = $this->boundTemplate(query: $query);

		return $this->generator->generate(template: $template, period: $this->period(query: $query), format: $format);
	}//end export()

	/**
	 * The template's rendered sections by key, for the programme and period.
	 *
	 * @param array{programmeId: string, from?: string|null, to?: string|null, pointValue?: float} $query The programme and the period.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function renderedSections(array $query): array {
		$template = $this->boundTemplate(query: $query);
		$rendered = $this->generator->generate(template: $template, period: $this->period(query: $query), format: 'json');

		return $this->sectionsByKey(template: $template, document: json_decode((string)$rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
	}//end renderedSections()

	/**
	 * A rendered document's sections by the key the template gives them.
	 *
	 * @param array<string, mixed> $template The bound template.
	 * @param array<string, mixed> $document The engine's json render.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function sectionsByKey(array $template, array $document): array {
		$templated = array_values((array)$template['sections']);
		$sections = [];
		foreach ((array)($document['sections'] ?? []) as $position => $section) {
			$sections[(string)($templated[$position]['key'] ?? ($section['key'] ?? ''))] = (array)$section;
		}

		return $sections;
	}//end sectionsByKey()

	/**
	 * The installed template with the programme bound into its data sources and, when given,
	 * the point value bound into the liability metric (the template's default otherwise).
	 *
	 * @param array{programmeId: string, pointValue?: float} $query The programme and its point value.
	 *
	 * @return array<string, mixed>
	 */
	private function boundTemplate(array $query): array {
		$values = ['programmeId' => $query['programmeId']];
		if (isset($query['pointValue']) === true) {
			$values['pointValue'] = (float)$query['pointValue'];
		}

		return $this->parameters->bind(template: $this->template(), values: $values);
	}//end boundTemplate()

	/**
	 * The report period: all time when no start is given, up to today when no end is given.
	 *
	 * @param array{from?: string|null, to?: string|null} $query The requested period.
	 *
	 * @return ReportPeriod
	 */
	private function period(array $query): ReportPeriod {
		return new ReportPeriod(
			from: ($query['from'] ?? self::ALL_TIME_FROM),
			to: ($query['to'] ?? (new DateTimeImmutable('now'))->format('Y-m-d'))
		);
	}//end period()

	/**
	 * The installed `loyalty` template.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When it is not installed.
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
	 * One rendered section by its key.
	 *
	 * @param array<string, array<string, mixed>> $sections The rendered sections by key.
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the render lacks it.
	 */
	private function section(array $sections, string $key): array {
		if (isset($sections[$key]) === false) {
			throw new RuntimeException('The report render of ' . self::TEMPLATE_SLUG . ' lacks the section ' . $key);
		}

		return $sections[$key];
	}//end section()

	/**
	 * The single figure of a total section.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 *
	 * @return float|int
	 */
	private function totalValue(array $section): float|int {
		return $this->number(value: ($section['groups'][0]['value'] ?? 0));
	}//end totalValue()

	/**
	 * Accounts per tier, with accounts without a tier under `unassigned`.
	 *
	 * @param array<string, mixed> $section The rendered grouped section.
	 *
	 * @return array<string, int>
	 */
	private function tierDistribution(array $section): array {
		$tiers = [];
		foreach ((array)($section['groups'] ?? []) as $group) {
			$key = (string)($group['key'] ?? '');
			if ($key === '') {
				$key = self::NO_TIER;
			}

			$tiers[$key] = (($tiers[$key] ?? 0) + (int)($group['value'] ?? 0));
		}

		return $tiers;
	}//end tierDistribution()

	/**
	 * The figures of a section with metrics, read from its table by column position.
	 *
	 * A total section's table has one row; a leading label cell, when present, is skipped.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 * @param array<int, string> $names The figures, in the template's metric order.
	 *
	 * @return array<string, float|int>
	 */
	private function metricValues(array $section, array $names): array {
		$cells = array_values((array)($section['table']['rows'][0] ?? []));
		$cells = array_slice($cells, max(0, (count($cells) - count($names))));
		$values = [];
		foreach ($names as $position => $name) {
			$values[$name] = $this->number(value: ($cells[$position] ?? 0));
		}

		return $values;
	}//end metricValues()

	/**
	 * The ledger figures, with both rates zero when nothing was issued, as the old report did.
	 *
	 * @param array<string, float|int> $values The `points` section's figures.
	 *
	 * @return array{pointsIssued: int, pointsRedeemed: int, pointsExpired: int, breakagePercent: float, redemptionRate: float}
	 */
	private function pointFigures(array $values): array {
		$issued = (int)$values['pointsIssued'];

		return [
			'pointsIssued' => $issued,
			'pointsRedeemed' => (int)$values['pointsRedeemed'],
			'pointsExpired' => (int)$values['pointsExpired'],
			'breakagePercent' => $this->rate(value: $values['breakagePercent'], issued: $issued),
			'redemptionRate' => $this->rate(value: $values['redemptionRate'], issued: $issued),
		];
	}//end pointFigures()

	/**
	 * A rate rounded to two places, zero when nothing was issued.
	 *
	 * @param float|int $value The rendered rate.
	 * @param int $issued The points issued.
	 *
	 * @return float
	 */
	private function rate(float|int $value, int $issued): float {
		if ($issued > 0) {
			return round((float)$value, 2);
		}

		return 0.0;
	}//end rate()

	/**
	 * A rendered cell as a number, zero when it is not numeric.
	 *
	 * @param mixed $value The cell.
	 *
	 * @return float|int
	 */
	private function number(mixed $value): float|int {
		if (is_int($value) === true) {
			return $value;
		}

		if (is_numeric($value) === false) {
			return 0;
		}

		if ((string)(int)$value === (string)$value) {
			return (int)$value;
		}

		return (float)$value;
	}//end number()
}//end class
