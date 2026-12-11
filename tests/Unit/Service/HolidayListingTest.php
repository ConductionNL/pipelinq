<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCA\Pipelinq\Service\HolidayListing;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * The coming twelve months: national holidays by name and own closing days.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */
#[CoversClass(HolidayListing::class)]
#[CoversClass(HolidayCalendarService::class)]
#[UsesClass(\OCA\Pipelinq\Service\CalendarYear::class)]
class HolidayListingTest extends TestCase {

	/**
	 * A listing over the given app config values.
	 *
	 * @param array<string, string> $values Key => value.
	 *
	 * @return HolidayListing
	 */
	private function listing(array $values): HolidayListing {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		return new HolidayListing(
			holidays: new HolidayCalendarService($config, $this->createMock(LoggerInterface::class)),
			appConfig: $config,
		);
	}//end listing()

	/**
	 * National days by name, the own day marked own, in date order, within a year.
	 *
	 * @return void
	 */
	public function testTheComingYearInDateOrder(): void {
		$overrides = json_encode(['*' => [['date' => '2027-05-14', 'name' => 'Zuiddrechtse Dag'], ['date' => '12-24', 'name' => 'Kerstavond']]]);
		$result = $this->listing(['sla_tenant_holiday_overrides' => (string) $overrides])->upcoming(from: new DateTimeImmutable('2026-12-07'));

		$this->assertSame('nl-feestdagen-rijksoverheid', $result['calendar']);
		$this->assertSame(
			[
				['2026-12-24', 'Kerstavond', 'own'],
				['2026-12-25', 'Eerste Kerstdag', 'national'],
				['2026-12-26', 'Tweede Kerstdag', 'national'],
				['2027-01-01', 'Nieuwjaarsdag', 'national'],
				['2027-03-26', 'Goede Vrijdag', 'national'],
				['2027-03-28', 'Pasen (Eerste)', 'national'],
				['2027-03-29', 'Tweede Paasdag', 'national'],
				['2027-04-27', 'Koningsdag', 'national'],
				['2027-05-06', 'Hemelvaartsdag', 'national'],
				['2027-05-14', 'Zuiddrechtse Dag', 'own'],
				['2027-05-16', 'Pinksteren (Eerste)', 'national'],
				['2027-05-17', 'Tweede Pinksterdag', 'national'],
			],
			array_map(static fn (array $day): array => [$day['date'], $day['name'], $day['kind']], $result['days'])
		);
	}//end testTheComingYearInDateOrder()

	/**
	 * With no national calendar only the own days are listed.
	 *
	 * @return void
	 */
	public function testNoNationalCalendarListsOnlyOwnDays(): void {
		$overrides = json_encode(['*' => [['date' => '2027-05-14', 'name' => 'Zuiddrechtse Dag']]]);
		$result = $this->listing(
			['sla_default_holiday_calendar' => 'none', 'sla_tenant_holiday_overrides' => (string) $overrides]
		)->upcoming(from: new DateTimeImmutable('2026-12-07'));

		$this->assertSame('none', $result['calendar']);
		$this->assertSame([['date' => '2027-05-14', 'name' => 'Zuiddrechtse Dag', 'kind' => 'own']], $result['days']);
	}//end testNoNationalCalendarListsOnlyOwnDays()
}//end class
