<?php

/**
 * Unit tests for the busy ranges OwnCalendar reads.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BookingLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use DateTimeImmutable;
use OCA\Pipelinq\Service\BookingLink\BookingLinkConfirmation;
use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCA\Pipelinq\Service\BookingLink\OwnCalendar;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\IManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Deleted calendars, events without a start and non-text properties in busy().
 */
#[CoversClass(\OCA\Pipelinq\Service\BookingLink\OwnCalendar::class)]
class OwnCalendarBusyTest extends TestCase {

	/**
	 * A calendar double.
	 *
	 * @param string $uri     The calendar uri.
	 * @param bool   $deleted Whether it is in the trash bin.
	 *
	 * @return ICalendar The calendar.
	 */
	private function calendar(string $uri, bool $deleted): ICalendar {
		$calendar = $this->createMock(ICalendar::class);
		$calendar->method('getUri')->willReturn($uri);
		$calendar->method('isDeleted')->willReturn($deleted);

		return $calendar;
	}//end calendar()

	/**
	 * A deleted calendar is not searched, an event without DTSTART blocks nothing, and a
	 * TRANSP that is not text does not make a busy event free.
	 *
	 * @return void
	 */
	public function testBusySkipsDeletedCalendarsAndStartlessEvents(): void {
		$start = new DateTimeImmutable('2026-11-24T09:00:00+00:00');
		$end   = new DateTimeImmutable('2026-11-24T10:00:00+00:00');

		$query = $this->createMock(ICalendarQuery::class);
		$query->expects($this->once())->method('addSearchCalendar')->with('personal');

		$manager = $this->createMock(IManager::class);
		$manager->expects($this->once())->method('getCalendarsForPrincipal')->with('principals/users/daan')->willReturn(
			[$this->calendar(uri: 'trashed', deleted: true), $this->calendar(uri: 'personal', deleted: false)]
		);
		$manager->method('newQuery')->willReturn($query);
		$manager->method('searchForPrincipal')->willReturn(
			[
				[
					'objects' => [
						['DTSTART' => [[$start, []]], 'DTEND' => [[$end, []]], 'TRANSP' => [[['TRANSPARENT'], []]]],
						['DTEND' => [[$end, []]], 'SUMMARY' => [['No start', []]]],
					],
				],
			]
		);

		$calendar = new OwnCalendar(
			calendars: $manager,
			log: $this->createMock(BookingLinkLog::class),
			confirmation: $this->createMock(BookingLinkConfirmation::class)
		);

		$busy = $calendar->busy(userId: 'daan', from: $start, until: $end);

		$this->assertSame([[$start->getTimestamp(), $end->getTimestamp()]], $busy);
	}//end testBusySkipsDeletedCalendarsAndStartlessEvents()
}//end class
