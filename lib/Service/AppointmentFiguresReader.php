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
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;

/**
 * Reads a service's bookings this week and no-shows this month from the engine's render of `appointment-figures`.
 *
 * @spec openspec/changes/contract-figures-report-engine/specs/appointment-booking/spec.md
 */
class AppointmentFiguresReader {
	use CastingPayloadToArray;

	public const TEMPLATE_SLUG = 'appointment-figures';

	private const TEMPLATES = 'report-templates';

	/**
	 * The figures of the `bookings` section, in the order the template declares them.
	 */
	private const FIGURES = ['bookings', 'noShows'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface  $objectService Reads the installed template.
	 * @param ReportTemplateGenerator $generator     The report engine.
	 * @param ReportParameters        $parameters    Binds the service into the template.
	 * @param ITimeFactory            $timeFactory   Gives today.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ReportTemplateGenerator $generator,
		private readonly ReportParameters $parameters,
		private readonly ITimeFactory $timeFactory,
	) {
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
		$template = $this->parameters->bind(template: $this->template(), values: ['serviceId' => $serviceId]);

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
		$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string) $rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);
		$templated = array_values((array) $template['sections']);
		$section = null;
		foreach ((array) ($document['sections'] ?? []) as $position => $candidate) {
			if (($templated[$position]['key'] ?? ($candidate['key'] ?? null)) === 'bookings') {
				$section = (array) $candidate;
			}
		}

		if ($section === null) {
			throw new RuntimeException('The report render of ' . self::TEMPLATE_SLUG . ' lacks the section bookings');
		}

		$cells = array_values((array) ($section['table']['rows'][0] ?? []));
		$cells = array_slice($cells, max(0, (count($cells) - count(self::FIGURES))));
		$values = [];
		foreach (self::FIGURES as $position => $name) {
			$cell = ($cells[$position] ?? 0);
			$values[$name] = 0;
			if (is_numeric($cell) === true) {
				$values[$name] = (int) $cell;
			}
		}

		return ['bookings' => $values['bookings'], 'noShows' => $values['noShows']];
	}//end figures()

	/**
	 * The installed `appointment-figures` template.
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
}//end class
