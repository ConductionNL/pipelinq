<?php

/**
 * pipelinq keeps no local AVG/DSAR case surface: no AVG case route, no
 * lib/Service/Avg engine and no AVG views or avgApi.js. OpenRegister owns it.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/avg-local-surface-retirement/spec.md#requirement-pipelinq-removes-its-local-avg-case-controllers-and-routes-breaking
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Reads appinfo/routes.php, lib/ and src/ as files, the way Nextcloud's router
 * and the bundler see them.
 */
#[CoversNothing]
class AvgLocalSurfaceRetirementTest extends TestCase {

	/**
	 * The controller prefixes of the retired AVG case API.
	 */
	private const RETIRED_ROUTE_PREFIXES = [
		'avgVerzoek',
		'avgEvidence',
		'avgDenial',
		'avgBundle',
		'avgRedaction',
		'mdmAvgWorkflow',
		'loyaltyGdpr',
	];

	/**
	 * The app root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 2);
	}//end root()

	/**
	 * Every route name declared in appinfo/routes.php (comments are skipped,
	 * because only a `'name' => '...'` entry registers a route).
	 *
	 * @return string[]
	 */
	private function routeNames(): array {
		$source = (string) file_get_contents($this->root() . '/appinfo/routes.php');
		preg_match_all("/'name'\\s*=>\\s*'([^']+)'/", $source, $matches);
		return $matches[1];
	}//end routeNames()

	/**
	 * Scenario: No local AVG case API remains.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-no-local-avg-case-api-remains
	 *
	 * @return void
	 */
	public function testNoRouteTargetsARetiredAvgCaseController(): void {
		$names = $this->routeNames();
		$this->assertGreaterThan(expected: 100, actual: count($names), message: 'routes.php was read');

		foreach ($names as $name) {
			$controller = strtok($name, '#');
			$this->assertNotContains(needle: $controller, haystack: self::RETIRED_ROUTE_PREFIXES, message: 'Retired AVG case route still declared: ' . $name);
		}

		foreach (self::RETIRED_ROUTE_PREFIXES as $prefix) {
			$class = ucfirst($prefix) . 'Controller.php';
			$this->assertFileDoesNotExist(filename: $this->root() . '/lib/Controller/' . $class);
		}
	}//end testNoRouteTargetsARetiredAvgCaseController()

	/**
	 * Scenario: The lib/Service/Avg directory is removed.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-the-libserviceavg-directory-is-removed
	 *
	 * @return void
	 */
	public function testTheAvgServiceDirectoryIsGone(): void {
		$this->assertDirectoryExists(directory: $this->root() . '/lib/Service');
		$this->assertDirectoryDoesNotExist(directory: $this->root() . '/lib/Service/Avg');

		$bridges = glob($this->root() . '/lib/Service/{,*/}OrGdprBridge.php', GLOB_BRACE);
		$this->assertSame(expected: [], actual: $bridges, message: 'OrGdprBridge is retired');

		$namespaced = [];
		$iterator   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			if (str_contains((string) file_get_contents($file->getPathname()), 'namespace OCA\\Pipelinq\\Service\\Avg;') === true) {
				$namespaced[] = $file->getPathname();
			}
		}

		$this->assertSame(expected: [], actual: $namespaced, message: 'No class lives in the retired Service\\Avg namespace');
	}//end testTheAvgServiceDirectoryIsGone()

	/**
	 * Scenario: The AVG views and avgApi are removed.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-the-avg-views-and-avgapi-are-removed
	 *
	 * @return void
	 */
	public function testTheAvgViewsAndApiClientAreGone(): void {
		$root = $this->root();
		$this->assertFileDoesNotExist(filename: $root . '/src/views/avg/AvgDashboard.vue');
		$this->assertFileDoesNotExist(filename: $root . '/src/views/avg/AvgIntakeView.vue');
		$this->assertFileDoesNotExist(filename: $root . '/src/views/avg/AvgRequestDetail.vue');
		$this->assertFileDoesNotExist(filename: $root . '/src/services/avgApi.js');

		$fragments = glob($root . '/src/manifest.d/*.json');
		$this->assertNotEmpty(actual: $fragments, message: 'manifest fragments were read');
		$fragments[] = $root . '/src/manifest.json';

		foreach ($fragments as $fragment) {
			$manifest = (string) file_get_contents($fragment);
			foreach (['AvgRequests', 'AvgIntake', 'AvgRequestDetail'] as $component) {
				$this->assertStringNotContainsString(
					needle: '"' . $component . '"',
					haystack: $manifest,
					message: basename($fragment) . ' declares ' . $component
				);
			}
		}
	}//end testTheAvgViewsAndApiClientAreGone()
}//end class
