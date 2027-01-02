<?php

/**
 * The services and resources page lets staff manage offices (REQ-APT-DESK-005, task 5.2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/desk-appointments/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The manifest declares an editable Locations page on the appointmentLocation schema, reachable from the menu and the page tabs.
 */
class LocationManagementPageTest extends TestCase {

	/**
	 * The appointment booking admin fragment, decoded.
	 *
	 * @return array<string, mixed> The fragment.
	 */
	private function fragment(): array {
		$json = file_get_contents(dirname(__DIR__, 3).'/src/manifest.d/80-appointment-booking-admin.json');
		$this->assertIsString($json);

		return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
	}//end fragment()

	/**
	 * One page of the fragment.
	 *
	 * @param string $id The page id.
	 *
	 * @return array<string, mixed> The page.
	 */
	private function page(string $id): array {
		foreach ($this->fragment()['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page;
			}
		}

		$this->fail('The '.$id.' page is not in the fragment.');
	}//end page()

	/**
	 * An office is added and edited on the Locations page, which stores appointmentLocation objects.
	 *
	 * @return void
	 */
	public function testTheLocationsPageAddsAndEditsOffices(): void {
		$config = $this->page('Locations')['config'];

		$this->assertSame('appointmentLocation', $config['schema']);
		$this->assertSame('pipelinq', $config['register']);
		$this->assertTrue($config['showAdd']);
		$this->assertTrue($config['showFormDialog']);
		$this->assertTrue($config['showEditAction']);
		$this->assertTrue($config['showDeleteAction']);
	}//end testTheLocationsPageAddsAndEditsOffices()

	/**
	 * The three pages of the services and resources area all show the same three tabs, Locations included.
	 *
	 * @return void
	 */
	public function testEveryPageOfTheAreaOffersTheLocationsTab(): void {
		foreach (['Services', 'Resources', 'Locations'] as $id) {
			$routes = array_column($this->page($id)['config']['pageTabs'], 'route');

			$this->assertSame(['Services', 'Resources', 'Locations'], $routes, 'The '.$id.' page tabs.');
		}
	}//end testEveryPageOfTheAreaOffersTheLocationsTab()

	/**
	 * The appointments menu links to the Locations page.
	 *
	 * @return void
	 */
	public function testTheAppointmentsMenuLinksToTheLocationsPage(): void {
		$children = $this->fragment()['menu'][0]['children'];

		$this->assertContains('Locations', array_column($children, 'route'));
	}//end testTheAppointmentsMenuLinksToTheLocationsPage()
}//end class
