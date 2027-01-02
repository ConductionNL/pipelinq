<?php

/**
 * DemoSeedValues: date placeholders and the list-entry reference links.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Service\Demo\DemoSeedMarker;
use OCA\Pipelinq\Service\Demo\DemoSeedValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Placeholders resolve at every depth; list entries link to seeded uuids.
 */
#[CoversClass(DemoSeedValues::class)]
class DemoSeedValuesTest extends TestCase {

	/**
	 * `@week:D` is a date in the seeded week, `@week:DTHH:MM` that day at
	 * that time, also inside nested lists.
	 *
	 * @return void
	 */
	public function testWeekPlaceholdersLandInTheSeededWeek(): void {
		$monday = (new DemoSeedValues())->weekMonday(today: new DateTimeImmutable());

		$data = (new DemoSeedValues())->resolvePlaceholders(
			data: [
				'startAt'             => '@week:2T09:30',
				'vacations'           => [['startDate' => '@week:0', 'endDate' => '@week:6']],
				'resourceAssignments' => [['startAt' => '@week:4T16:05']],
			]
		);

		self::assertSame(expected: $monday->modify('+2 days')->setTime(9, 30)->format(DateTimeInterface::ATOM), actual: $data['startAt']);
		self::assertSame(expected: $monday->format('Y-m-d'), actual: $data['vacations'][0]['startDate']);
		self::assertSame(expected: $monday->modify('+6 days')->format('Y-m-d'), actual: $data['vacations'][0]['endDate']);
		self::assertSame(
			expected: $monday->modify('+4 days')->setTime(16, 5)->format(DateTimeInterface::ATOM),
			actual: $data['resourceAssignments'][0]['startAt']
		);
	}//end testWeekPlaceholdersLandInTheSeededWeek()

	/**
	 * On a weekday the seeded week is the current ISO week; on a Saturday or
	 * Sunday it is the coming one, so the Bookings page's 'This week' (the
	 * coming seven days) holds the seeded bookings whatever day the seed ran.
	 *
	 * @return void
	 */
	public function testTheSeededWeekIsTheComingWeekOnAWeekend(): void {
		$values = new DemoSeedValues();

		$cases = [
			'2026-11-30 08:00' => '2026-11-30',
			'2026-12-02 15:00' => '2026-11-30',
			'2026-12-04 23:59' => '2026-11-30',
			'2026-12-05 10:00' => '2026-12-07',
			'2026-12-06 20:00' => '2026-12-07',
		];
		foreach ($cases as $today => $monday) {
			self::assertSame(
				expected: $monday.'T00:00:00',
				actual: $values->weekMonday(today: new DateTimeImmutable($today))->format('Y-m-d\TH:i:s'),
				message: $today
			);
		}
	}//end testTheSeededWeekIsTheComingWeekOnAWeekend()

	/**
	 * The day-offset placeholders keep their meaning; anything that is not
	 * exactly a placeholder is left alone.
	 *
	 * @return void
	 */
	public function testOtherValuesAreLeftAsTheyAre(): void {
		$data = (new DemoSeedValues())->resolvePlaceholders(
			data: [
				'due'      => '@days:3',
				'at'       => '@datetime:-1',
				'day7'     => '@week:7',
				'badClock' => '@week:1T24:00',
				'prose'    => 'see @week:1',
				'count'    => 4,
			]
		);

		self::assertSame(expected: (new DateTimeImmutable())->modify('+3 days')->format('Y-m-d'), actual: $data['due']);
		self::assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', string: $data['at']);
		self::assertSame(expected: '@week:7', actual: $data['day7']);
		self::assertSame(expected: '@week:1T24:00', actual: $data['badClock']);
		self::assertSame(expected: 'see @week:1', actual: $data['prose']);
		self::assertSame(expected: 4, actual: $data['count']);
	}//end testOtherValuesAreLeftAsTheyAre()

	/**
	 * Each list entry gets the uuid its key resolves to, and loses the key
	 * whether it resolves or not; entries without a key and non-list fields
	 * are untouched.
	 *
	 * @return void
	 */
	public function testListEntriesLinkToSeededUuids(): void {
		$values = new DemoSeedValues();
		$data   = $values->linkListReferences(
			data: [
				'resourceAssignments' => [
					['resourceKey' => 'res-fatma', 'startAt' => 'a'],
					['resourceKey' => 'res-unknown', 'startAt' => 'b'],
					['resourceId' => 'kept', 'startAt' => 'c'],
					'not-an-entry',
				],
			],
			listField: 'resourceAssignments',
			uuids: ['appointmentResources:res-fatma' => 'uuid-fatma'],
			link: ['resourceKey', 'appointmentResources', 'resourceId'],
		);

		self::assertSame(
			expected: [
				['startAt' => 'a', 'resourceId' => 'uuid-fatma'],
				['startAt' => 'b'],
				['resourceId' => 'kept', 'startAt' => 'c'],
				'not-an-entry',
			],
			actual: $data['resourceAssignments']
		);

		$plain = ['resourceAssignments' => 'none'];
		$link  = ['resourceKey', 'appointmentResources', 'resourceId'];
		self::assertSame(
			expected: $plain,
			actual: $values->linkListReferences(data: $plain, listField: 'resourceAssignments', uuids: [], link: $link)
		);
		self::assertSame(
			expected: [],
			actual: $values->linkListReferences(data: [], listField: 'resourceAssignments', uuids: [], link: $link)
		);
	}//end testListEntriesLinkToSeededUuids()

	/**
	 * A top-level field is set from the uuid map only when the definition names a key
	 * and that key has been seeded; otherwise the data is returned as it came.
	 *
	 * @return void
	 */
	public function testAReferenceFieldIsSetOnlyWhenItsKeyWasSeeded(): void {
		$values = new DemoSeedValues();
		$link   = ['clientKey', 'clients', 'clientId'];
		$uuids  = ['clients:acme' => 'uuid-acme'];

		self::assertSame(
			expected: ['title' => 'T', 'clientId' => 'uuid-acme'],
			actual: $values->linkReference(data: ['title' => 'T'], reference: ['definition' => ['clientKey' => 'acme'], 'uuids' => $uuids, 'link' => $link])
		);
		self::assertSame(
			expected: ['title' => 'T'],
			actual: $values->linkReference(data: ['title' => 'T'], reference: ['definition' => ['clientKey' => 'unseeded'], 'uuids' => $uuids, 'link' => $link])
		);
		self::assertSame(
			expected: ['title' => 'T'],
			actual: $values->linkReference(data: ['title' => 'T'], reference: ['definition' => [], 'uuids' => $uuids, 'link' => $link])
		);
	}//end testAReferenceFieldIsSetOnlyWhenItsKeyWasSeeded()

	/**
	 * The marker of a seeded object is `[Demo]`, and the old constant names the same value.
	 *
	 * @return void
	 */
	public function testTheSeedMarkerIsTheSameForEveryCaller(): void {
		self::assertSame(expected: '[Demo]', actual: DemoSeedMarker::PREFIX);
		self::assertSame(expected: DemoSeedMarker::PREFIX, actual: DemoSeedValues::DEMO_PREFIX);
	}//end testTheSeedMarkerIsTheSameForEveryCaller()
}//end class
