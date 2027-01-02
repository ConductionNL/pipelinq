<?php

/**
 * The desk appointment locations and their new optional properties are in the shipped register.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/desk-appointments/specs/appointment-booking/spec.md#requirement-an-office-is-a-location-with-its-own-opening-hours-req-apt-desk-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The register as the import composes it carries the location schema and the optional
 * location and persons properties on services, resources and bookings.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class DeskAppointmentsSchemaTest extends TestCase {

	/**
	 * The register as the import composes it.
	 *
	 * @return array<string, mixed> The register configuration.
	 */
	private function register(): array {
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		return (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
	}//end register()

	/**
	 * One schema of the composed register.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(string $slug): array {
		$schema = ($this->register()['components']['schemas'][$slug] ?? null);
		$this->assertIsArray($schema, 'The '.$slug.' schema was not read.');

		return $schema;
	}//end schema()

	/**
	 * A municipality adds an office without code: the location schema is registered with its fields.
	 *
	 * @return void
	 */
	public function testTheLocationSchemaCarriesAddressHoursClosingDaysAndStatus(): void {
		$schema = $this->schema('appointmentLocation');

		$this->assertSame(
			['name', 'address', 'timeZone', 'openingHours', 'closingDays', 'status'],
			array_keys($schema['properties'])
		);
		$this->assertSame(['name', 'status'], $schema['required']);
		$this->assertSame('Europe/Amsterdam', $schema['properties']['timeZone']['default']);
		$this->assertSame(['active', 'inactive'], $schema['properties']['status']['enum']);
		$this->assertSame(
			['day', 'openTime', 'closeTime'],
			array_keys($schema['properties']['openingHours']['items']['properties'])
		);
		$this->assertSame(
			['date', 'reason'],
			array_keys($schema['properties']['closingDays']['items']['properties'])
		);

		$this->assertContains(
			'appointmentLocation',
			$this->register()['components']['registers']['pipelinq']['schemas']
		);
	}//end testTheLocationSchemaCarriesAddressHoursClosingDaysAndStatus()

	/**
	 * A service names its offices, its person limit and the documents to bring, all optional.
	 *
	 * @return void
	 */
	public function testAServiceNamesItsLocationsAndPersonLimits(): void {
		$schema = $this->schema('appointmentService');

		foreach (['locationIds', 'maxPersons', 'minutesPerExtraPerson', 'documentsToBring', 'productReference'] as $property) {
			$this->assertArrayHasKey($property, $schema['properties']);
			$this->assertNotContains($property, $schema['required']);
		}

		$this->assertSame(1, $schema['properties']['maxPersons']['default']);
		$this->assertSame(0, $schema['properties']['minutesPerExtraPerson']['default']);
		$this->assertSame('array', $schema['properties']['locationIds']['type']);
		$this->assertArrayHasKey('durationMinutes', $schema['properties'], 'The existing properties are kept.');
	}//end testAServiceNamesItsLocationsAndPersonLimits()

	/**
	 * Existing bookings stay valid: the new booking and resource properties are optional with defaults.
	 *
	 * @return void
	 */
	public function testExistingBookingsAndResourcesStayValid(): void {
		$booking = $this->schema('appointmentBooking');
		$resource = $this->schema('appointmentResource');

		$this->assertArrayHasKey('locationId', $booking['properties']);
		$this->assertSame(1, $booking['properties']['persons']['default']);
		$this->assertArrayHasKey('locationId', $resource['properties']);

		$this->assertSame(['customerId', 'serviceId', 'startAt', 'endAt', 'status'], $booking['required']);
		$this->assertSame(['name', 'type', 'status'], $resource['required']);
		$this->assertArrayHasKey('startAt', $booking['properties'], 'The existing properties are kept.');
	}//end testExistingBookingsAndResourcesStayValid()
}//end class
