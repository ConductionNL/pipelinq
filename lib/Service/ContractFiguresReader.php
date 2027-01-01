<?php

/**
 * Pipelinq ContractFiguresReader.
 *
 * The recurring revenue and the renewal figures of the contract book, read from
 * OpenRegister's report engine: the template `contract-figures` that pipelinq
 * ships in its register configuration computes them, and this class renders the
 * template as json and reads the figures out of its sections.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use RuntimeException;

/**
 * Reads the contract figures from the engine's render of the `contract-figures` template.
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */
class ContractFiguresReader {
	use CastingPayloadToArray;

	public const TEMPLATE_SLUG = 'contract-figures';

	private const TEMPLATES = 'report-templates';

	/**
	 * The figures of the `recurringRevenue` section, in the order the template declares them.
	 */
	private const REVENUE_FIGURES = ['mrr', 'arr', 'activeCount', 'expiringCount'];

	/**
	 * The figures of the `renewals` section, in the order the template declares them.
	 */
	private const RENEWAL_FIGURES = ['renewed', 'churned', 'renewalRate', 'churnedMrr'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
	) {
	}//end __construct()

	/**
	 * The recurring revenue of the contracts that earn it today.
	 *
	 * @return array{mrr: float, arr: float, activeCount: int, expiringCount: int}
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks the section.
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function summary(): array {
		$sections = $this->render(period: $this->period(from: null, to: null));
		$values   = $this->metricValues(section: $sections['recurringRevenue'], names: self::REVENUE_FIGURES);

		return [
			'mrr'           => (float) $values['mrr'],
			'arr'           => (float) $values['arr'],
			'activeCount'   => (int) $values['activeCount'],
			'expiringCount' => (int) $values['expiringCount'],
		];
	}//end summary()

	/**
	 * The renewal figures of the contracts whose end date falls in the period.
	 *
	 * @param string $from ISO date, inclusive.
	 * @param string $to   ISO date, inclusive.
	 *
	 * @return array{renewed: int, churned: int, renewalRate: float, churnedMrr: float}
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks the section.
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
	 */
	public function renewals(string $from, string $to): array {
		$sections = $this->render(period: $this->period(from: $from, to: $to));
		$values   = $this->metricValues(section: $sections['renewals'], names: self::RENEWAL_FIGURES);

		return [
			'renewed'     => (int) $values['renewed'],
			'churned'     => (int) $values['churned'],
			'renewalRate' => (float) $values['renewalRate'],
			'churnedMrr'  => (float) $values['churnedMrr'],
		];
	}//end renewals()

	/**
	 * The report period: three months back when no start is given, up to today when no end is given.
	 *
	 * @param string|null $from ISO date.
	 * @param string|null $to   ISO date.
	 *
	 * @return ReportPeriod
	 */
	private function period(?string $from, ?string $to): ReportPeriod {
		$today = new DateTimeImmutable('today');

		return new ReportPeriod(
			from: ($from ?? $today->modify('-3 months')->format('Y-m-d')),
			to: ($to ?? $today->format('Y-m-d'))
		);
	}//end period()

	/**
	 * The template rendered to json, its sections by key.
	 *
	 * @param ReportPeriod $period The window the renewals section reads.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks a section.
	 */
	private function render(ReportPeriod $period): array {
		$template = $this->template();
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string) $rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);
		$templated = array_values((array) $template['sections']);
		$sections = [];
		foreach ((array) ($document['sections'] ?? []) as $position => $section) {
			$sections[(string) ($templated[$position]['key'] ?? ($section['key'] ?? ''))] = (array) $section;
		}

		foreach (['recurringRevenue', 'renewals'] as $key) {
			if (isset($sections[$key]) === false) {
				throw new RuntimeException('The report render of ' . self::TEMPLATE_SLUG . ' lacks the section ' . $key);
			}
		}

		return $sections;
	}//end render()

	/**
	 * The installed `contract-figures` template.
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
		foreach ((array) $found as $object) {
			$template = $this->toArray(object: $object);
			if (($template['slug'] ?? null) === self::TEMPLATE_SLUG) {
				return $template;
			}
		}

		throw new RuntimeException('The report template ' . self::TEMPLATE_SLUG . ' is not installed');
	}//end template()

	/**
	 * The figures of a total section, read from its one table row by column position.
	 *
	 * A leading label cell, when present, is skipped.
	 *
	 * @param array<string, mixed> $section The rendered section.
	 * @param array<int, string>   $names   The figures, in the template's metric order.
	 *
	 * @return array<string, float|int>
	 */
	private function metricValues(array $section, array $names): array {
		$cells = array_values((array) ($section['table']['rows'][0] ?? []));
		$cells = array_slice($cells, max(0, (count($cells) - count($names))));
		$values = [];
		foreach ($names as $position => $name) {
			$cell = ($cells[$position] ?? 0);
			$values[$name] = 0;
			if (is_numeric($cell) === true) {
				$values[$name] = (float) $cell;
			}
		}

		return $values;
	}//end metricValues()
}//end class
