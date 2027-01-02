<?php

/**
 * The shipped `appointment-figures` template, rendered once for this week and
 * once for this month over one fixture of bookings, pinned to the figures the
 * removed service code gave. The engine is the same fake the contract figures use.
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
 * @spec openspec/changes/contract-figures-report-template/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * The template gives the service figures (contract-figures-report-template).
 */
final class AppointmentFiguresParityTest extends TestCase {

	/**
	 * This week and this month seen from Wednesday 11 November 2026.
	 *
	 * @var array<string, array{from: string, to: string}>
	 */
	private const PERIODS = [
		'week'  => ['from' => '2026-11-09', 'to' => '2026-11-15'],
		'month' => ['from' => '2026-11-01', 'to' => '2026-11-30'],
	];

	/**
	 * Bookings of the service in every status and around both windows, plus one of another service.
	 *
	 * Times carry no zone, so the local day and the stored day are the same.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const BOOKINGS = [
		['serviceId' => 'svc-1', 'status' => 'confirmed', 'startAt' => '2026-11-09T00:00:00'],
		['serviceId' => 'svc-1', 'status' => 'completed', 'startAt' => '2026-11-10T09:00:00'],
		['serviceId' => 'svc-1', 'status' => 'pending-deposit', 'startAt' => '2026-11-15T23:59:00'],
		['serviceId' => 'svc-1', 'status' => 'no-show', 'startAt' => '2026-11-12T14:00:00'],
		['serviceId' => 'svc-1', 'status' => 'no-show', 'startAt' => '2026-11-02T10:00:00'],
		['serviceId' => 'svc-1', 'status' => 'no-show', 'startAt' => '2026-10-31T10:00:00'],
		['serviceId' => 'svc-1', 'status' => 'confirmed', 'startAt' => '2026-11-16T00:00:00'],
		['serviceId' => 'svc-1', 'status' => 'cancelled-by-customer', 'startAt' => '2026-11-11T11:00:00'],
		['serviceId' => 'svc-1', 'status' => 'rescheduled', 'startAt' => '2026-11-11T12:00:00'],
		['serviceId' => 'svc-1', 'status' => 'confirmed'],
		['serviceId' => 'svc-2', 'status' => 'no-show', 'startAt' => '2026-11-11T10:00:00'],
	];

	/**
	 * Bookings this week and no-shows this month equal the figures pinned from the removed service code.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheServiceFigures(): void {
		$new = [
			'bookingsThisWeek' => $this->templateFigures(period: self::PERIODS['week'])['bookings'],
			'noShowsThisMonth' => $this->templateFigures(period: self::PERIODS['month'])['noShows'],
		];

		self::assertSame(['bookingsThisWeek' => 4, 'noShowsThisMonth' => 2], $new);
	}//end testTheTemplateGivesTheServiceFigures()

	/**
	 * The template is pipelinq's, over its bookings, bound to one service.
	 *
	 * @return void
	 */
	public function testTheTemplateIsBoundToOneService(): void {
		$template = self::shippedTemplate();

		self::assertSame('pipelinq', $template['app']);
		self::assertSame('startAt', $template['dateField']);
		self::assertSame(['serviceId' => ['$param' => 'serviceId']], $template['dataSource']['filters']);
		self::assertSame([['name' => 'serviceId', 'type' => 'string', 'required' => true]], $template['parameters']);
	}//end testTheTemplateIsBoundToOneService()

	/**
	 * The shipped template's figures for svc-1 over one period.
	 *
	 * @param array{from: string, to: string} $period The render period.
	 *
	 * @return array<string, int|float>
	 */
	private function templateFigures(array $period): array {
		return (new ContractFiguresTemplateEngineFake(rows: self::BOOKINGS, period: $period))
			->figures(template: self::shippedTemplate(), parameters: ['serviceId' => 'svc-1']);
	}//end templateFigures()

	/**
	 * The template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(): array {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/45-appointment-booking.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach (($fragment['components']['objects'] ?? []) as $object) {
			if (($object['slug'] ?? null) === 'appointment-figures') {
				return $object;
			}
		}

		self::fail('45-appointment-booking.json ships no appointment-figures template');
	}//end shippedTemplate()
}//end class
