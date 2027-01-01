<?php

/**
 * Pipelinq AppointmentFiguresReader.
 *
 * How busy one service is, read from OpenRegister's report engine: the template
 * `appointment-figures` that pipelinq ships in its register configuration counts
 * the bookings of a service in a period, and this class renders it for this week
 * and for this month and reads the figures out of the render.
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
 * @spec openspec/changes/contract-figures-report-engine/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;

/**
 * Reads a service's bookings this week and no-shows this month from the engine's render of `appointment-figures`.
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/appointment-booking/spec.md
 */
class AppointmentFiguresReader {
	public const TEMPLATE_SLUG = 'appointment-figures';

	/**
	 * The figures of the `bookings` section, in the order the template declares them.
	 */
	private const FIGURES = ['bookings', 'noShows'];

	/**
	 * The template lookup, render and figure reading.
	 *
	 * @var EngineReportFigures
	 */
	private EngineReportFigures $report;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param ReportParameters        $parameters    Binds the service into the template.
	 * @param ITimeFactory            $timeFactory   Gives today.
	 */
	public function __construct(
		ObjectServiceInterface $objectService,
		ReportTemplateGenerator $generator,
		private readonly ReportParameters $parameters,
		private readonly ITimeFactory $timeFactory,
	) {
		$this->report = new EngineReportFigures(objectService: $objectService, generator: $generator, slug: self::TEMPLATE_SLUG);
	}//end __construct()

	/**
	 * A service's bookings taking place this week and its no-shows this month.
	 *
	 * Cancelled and rescheduled bookings are left out by the template.
	 *
	 * @param string $serviceId The service id.
	 *
	 * @return array{bookingsThisWeek: int, noShowsThisMonth: int}
	 *
	 * @throws RuntimeException When the template is not installed or its render lacks the section.
	 *
	 * @spec openspec/changes/contract-figures-report-engine/specs/appointment-booking/spec.md
	 */
	public function serviceFigures(string $serviceId): array {
		$today = new DateTimeImmutable($this->timeFactory->now()->format('Y-m-d'));
		$monday = $today->modify('monday this week');
		$template = $this->parameters->bind(template: $this->report->template(), values: ['serviceId' => $serviceId]);

		$weekEnd    = $monday->modify('+6 days');
		$monthStart = $today->modify('first day of this month');
		$monthEnd   = $today->modify('last day of this month');

		$week  = $this->figures(template: $template, period: new ReportPeriod(from: $monday->format('Y-m-d'), to: $weekEnd->format('Y-m-d')));
		$month = $this->figures(template: $template, period: new ReportPeriod(from: $monthStart->format('Y-m-d'), to: $monthEnd->format('Y-m-d')));

		return ['bookingsThisWeek' => $week['bookings'], 'noShowsThisMonth' => $month['noShows']];
	}//end serviceFigures()

	/**
	 * The `bookings` section's figures over one period.
	 *
	 * @param array<string, mixed> $template The bound template.
	 * @param ReportPeriod         $period   The window.
	 *
	 * @return array{bookings: int, noShows: int}
	 *
	 * @throws RuntimeException When the render lacks the section.
	 */
	private function figures(array $template, ReportPeriod $period): array {
		$sections = $this->report->sections(template: $template, period: $period);
		$values   = $this->report->row(section: $this->report->section(sections: $sections, key: 'bookings'), names: self::FIGURES);

		return ['bookings' => (int) $values['bookings'], 'noShows' => (int) $values['noShows']];
	}//end figures()
}//end class
