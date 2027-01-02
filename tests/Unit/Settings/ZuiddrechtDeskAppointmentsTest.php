<?php

/**
 * Example data for the desk appointments: two offices, their desks and staff, three services and a booking at each office.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/desk-appointments/specs/appointment-booking/spec.md#req-apt-desk-006
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Zuiddrecht set offers slots at both offices right after import.
 */
class ZuiddrechtDeskAppointmentsTest extends TestCase {

	/**
	 * The desk appointment objects of the set, by key.
	 *
	 * @return array<string, array<string, mixed>> The objects.
	 */
	private function objects(): array {
		$file = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/86-desk-appointments.json';
		$part = json_decode((string)file_get_contents($file), true);

		return array_column($part['objects'], null, 'key');
	}//end objects()

	/**
	 * The ids of the objects of one schema.
	 *
	 * @param array<string, array<string, mixed>> $objects The objects.
	 * @param string                              $schema  The schema.
	 *
	 * @return array<int, string> The keys.
	 */
	private function keysOf(array $objects, string $schema): array {
		$keys = [];
		foreach ($objects as $key => $object) {
			if ($object['schema'] === $schema) {
				$keys[] = $key;
			}
		}

		return $keys;
	}//end keysOf()

	/**
	 * Both offices are open on weekdays and each has a closing day.
	 *
	 * @return void
	 */
	public function testBothOfficesHaveOpeningHoursAndAClosingDay(): void {
		$objects = $this->objects();

		$this->assertSame(expected: ['locatie-stadskantoor', 'locatie-wijkpost-noord'], actual: $this->keysOf(objects: $objects, schema: 'appointmentLocation'));
		$this->assertSame(expected: 'Stadskantoor', actual: $objects['locatie-stadskantoor']['data']['name']);
		$this->assertSame(expected: 'Wijkpost Noord', actual: $objects['locatie-wijkpost-noord']['data']['name']);
		foreach (['locatie-stadskantoor', 'locatie-wijkpost-noord'] as $key) {
			$data = $objects[$key]['data'];
			$this->assertSame(expected: 'active', actual: $data['status']);
			$this->assertNotEmpty($data['openingHours']);
			$this->assertNotEmpty($data['closingDays']);
			foreach ($data['openingHours'] as $hours) {
				$this->assertNotContains($hours['day'], ['saturday', 'sunday']);
				$this->assertLessThan($hours['closeTime'], $hours['openTime']);
			}
		}
	}//end testBothOfficesHaveOpeningHoursAndAClosingDay()

	/**
	 * Each office has two desks and two members of staff, tied to it.
	 *
	 * @return void
	 */
	public function testEachOfficeHasTwoDesksAndTwoStaff(): void {
		$objects = $this->objects();
		$count   = [];
		foreach ($this->keysOf(objects: $objects, schema: 'appointmentResource') as $key) {
			$data = $objects[$key]['data'];
			$this->assertMatchesRegularExpression(pattern: '/^\{\{object:locatie-[a-z-]+\.id\}\}$/', string: $data['locationId']);
			$count[$data['locationId']][$data['type']] = (($count[$data['locationId']][$data['type']] ?? 0) + 1);
		}

		$this->assertSame(
			expected: [
				'{{object:locatie-stadskantoor.id}}' => ['room' => 2, 'staff' => 2],
				'{{object:locatie-wijkpost-noord.id}}' => ['room' => 2, 'staff' => 2],
			],
			actual: $count
		);
	}//end testEachOfficeHasTwoDesksAndTwoStaff()

	/**
	 * The three services are offered at both offices and carry their documents to bring.
	 *
	 * @return void
	 */
	public function testTheServicesListTheirDocumentsAndBothOffices(): void {
		$objects  = $this->objects();
		$services = $this->keysOf(objects: $objects, schema: 'appointmentService');

		$this->assertSame(
			expected: ['Paspoort aanvragen', 'Identiteitskaart aanvragen', 'Verhuizing doorgeven'],
			actual: array_map(callback: static fn (string $key): string => $objects[$key]['data']['name'], array: $services)
		);
		foreach ($services as $key) {
			$data = $objects[$key]['data'];
			$this->assertSame(expected: ['{{object:locatie-stadskantoor.id}}', '{{object:locatie-wijkpost-noord.id}}'], actual: $data['locationIds']);
			$this->assertNotEmpty($data['documentsToBring']);
			$this->assertGreaterThan(1, $data['maxPersons']);
			$this->assertGreaterThan(0, $data['minutesPerExtraPerson']);
		}
	}//end testTheServicesListTheirDocumentsAndBothOffices()

	/**
	 * Every booking names a desk and a member of staff of its own office.
	 *
	 * @return void
	 */
	public function testEachBookingUsesResourcesOfItsOwnOffice(): void {
		$objects  = $this->objects();
		$bookings = $this->keysOf(objects: $objects, schema: 'appointmentBooking');

		$this->assertCount(expectedCount: 3, haystack: $bookings);
		$offices = [];
		foreach ($bookings as $key) {
			$data      = $objects[$key]['data'];
			$offices[] = $data['locationId'];
			$this->assertCount(expectedCount: 2, haystack: $data['resourceAssignments']);
			foreach ($data['resourceAssignments'] as $assignment) {
				$resource = substr($assignment['resourceId'], strlen('{{object:'), -strlen('.id}}'));
				$this->assertSame(expected: $data['locationId'], actual: $objects[$resource]['data']['locationId']);
			}
		}

		$this->assertEqualsCanonicalizing(expected: ['{{object:locatie-stadskantoor.id}}', '{{object:locatie-wijkpost-noord.id}}'], actual: array_values(array_unique($offices)));
	}//end testEachBookingUsesResourcesOfItsOwnOffice()
}//end class
