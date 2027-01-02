<?php

/**
 * Tests for AppointmentFiguresReader.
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
 * @spec openspec/changes/contract-figures-report-engine/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\Pipelinq\Service\AppointmentFiguresReader;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The reader renders `appointment-figures` for this week and this month.
 */
final class AppointmentFiguresReaderTest extends TestCase {

	/**
	 * Bookings come from the week's render and no-shows from the month's.
	 *
	 * @return void
	 */
	public function testBookingsComeFromTheWeekAndNoShowsFromTheMonth(): void {
		$periods = [];
		$engine  = $this->engine(periods: $periods);

		$figures = $this->reader(engine: $engine)->serviceFigures(serviceId: 'svc-1');

		self::assertSame(['bookingsThisWeek' => 4, 'noShowsThisMonth' => 2], $figures);
		self::assertSame(['2026-11-09..2026-11-15', '2026-11-01..2026-11-30'], $periods);
	}//end testBookingsComeFromTheWeekAndNoShowsFromTheMonth()

	/**
	 * A render without the bookings section is an error, never zeros.
	 *
	 * @return void
	 */
	public function testARenderWithoutTheSectionFails(): void {
		$periods = [];
		$engine  = $this->engine(periods: $periods, sections: []);

		$this->expectException(RuntimeException::class);
		$this->reader(engine: $engine)->serviceFigures(serviceId: 'svc-1');
	}//end testARenderWithoutTheSectionFails()

	/**
	 * A reader over the template and the given engine, on Wednesday 11 November 2026.
	 *
	 * @param ReportTemplateGenerator $engine The fake engine.
	 *
	 * @return AppointmentFiguresReader
	 */
	private function reader(ReportTemplateGenerator $engine): AppointmentFiguresReader {
		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn(
			[['slug' => 'appointment-figures', 'parameters' => [['name' => 'serviceId', 'type' => 'string', 'required' => true]], 'sections' => [['key' => 'bookings']], 'dataSource' => ['filters' => ['serviceId' => ['$param' => 'serviceId']]]]]
		);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-11-11T10:00:00'));

		return new AppointmentFiguresReader(objectService: $objects, generator: $engine, parameters: new ReportParameters(), timeFactory: $time);
	}//end reader()

	/**
	 * An engine that answers the week with 4 bookings and the month with 2 no-shows, and records the periods.
	 *
	 * @param array<int, string>               $periods  Filled with the asked periods.
	 * @param array<int, array<string, mixed>>|null $sections The sections to answer, or the default.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function engine(array &$periods, ?array $sections=null): ReportTemplateGenerator {
		return new class($periods, $sections) extends ReportTemplateGenerator {
			/**
			 * Remember where to record the periods.
			 *
			 * @param array<int, string>                    $periods  The record.
			 * @param array<int, array<string, mixed>>|null $sections The answer.
			 */
			public function __construct(private array &$periods, private ?array $sections) {
			}

			/**
			 * Answer by the length of the period.
			 *
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->periods[] = $period->from . '..' . $period->to;
				$isWeek   = ($period->from === '2026-11-09');
				$sections = ($this->sections ?? [['table' => ['rows' => [['Bookings', ($isWeek === true) ? 4 : 19, ($isWeek === true) ? 1 : 2]]]]]);

				return ['mime' => 'application/json', 'filename' => 'appointment-figures.json', 'bytes' => json_encode(['sections' => $sections], JSON_THROW_ON_ERROR)];
			}
		};
	}//end engine()
}//end class
