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
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use RuntimeException;

/**
 * Reads the contract figures from the engine's render of the `contract-figures` template.
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/contract-renewal-tracking/spec.md
 */
class ContractFiguresReader {
	public const TEMPLATE_SLUG = 'contract-figures';

	/**
	 * The figures of the `recurringRevenue` section, in the order the template declares them.
	 */
	private const REVENUE_FIGURES = ['mrr', 'arr', 'activeCount', 'expiringCount'];

	/**
	 * The figures of the `renewals` section, in the order the template declares them.
	 */
	private const RENEWAL_FIGURES = ['renewed', 'churned', 'renewalRate', 'churnedMrr'];

	/**
	 * The template lookup, render and figure reading.
	 *
	 * @var EngineReportFigures
	 */
	private EngineReportFigures $figures;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 */
	public function __construct(
		ObjectServiceInterface $objectService,
		ReportTemplateGenerator $generator,
	) {
		$this->figures = new EngineReportFigures(objectService: $objectService, generator: $generator, slug: self::TEMPLATE_SLUG);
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
		$sections = $this->figures->sections(template: $this->figures->template(), period: $this->period(from: null, to: null));
		$values   = $this->figures->row(section: $this->figures->section(sections: $sections, key: 'recurringRevenue'), names: self::REVENUE_FIGURES);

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
		$sections = $this->figures->sections(template: $this->figures->template(), period: $this->period(from: $from, to: $to));
		$values   = $this->figures->row(section: $this->figures->section(sections: $sections, key: 'renewals'), names: self::RENEWAL_FIGURES);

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
}//end class
