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

	/**
	 * Scenario: Jurisdiction values are data, not services.
	 *
	 * No class under lib/ declares a constant
	 * that holds an AVG data-subject-request deadline, denial ground or
	 * response period: those values come from OpenRegister's `dsarPolicyPack`.
	 * The repair step `MigrateAvgVerzoekenToOrDsar` is left out on purpose: it
	 * translates the retired records' stored codes into OpenRegister's
	 * vocabulary once, and resolves nothing at runtime. A plain RETENTION
	 * constant is not matched either, because the app keeps retention periods
	 * that are not about data-subject requests (the BSN audit log, call
	 * mirrors); one counts here only when its name says AVG, DSAR or GDPR.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-jurisdiction-values-are-data-not-services
	 *
	 * @return void
	 */
	public function testNoAvgJurisdictionValueIsHardCodedInTheApp(): void {
		$pattern = '/\bconst\s+([A-Z0-9_]*(?:AVG|DSAR|GDPR|INZAGE|DATA_SUBJECT|DEADLINE|DENIAL|RESPONSE_PERIOD)[A-Z0-9_]*)\s*=/';
		$read    = 0;
		$found   = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			$relative = substr($file->getPathname(), strlen($this->root()) + 1);
			if ($file->getExtension() !== 'php' || $relative === 'lib/Repair/MigrateAvgVerzoekenToOrDsar.php') {
				continue;
			}

			$read++;
			preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches);
			foreach ($matches[1] as $name) {
				$found[] = $relative . ': ' . $name;
			}
		}

		$this->assertGreaterThan(expected: 100, actual: $read, message: 'the classes under lib/ were read');
		$this->assertSame(expected: [], actual: $found, message: 'AVG jurisdiction values belong in the dsarPolicyPack data');
	}//end testNoAvgJurisdictionValueIsHardCodedInTheApp()

	/**
	 * The retired AVG and BRP monitor jobs.
	 */
	private const RETIRED_JOBS = [
		'AvgDeadlineTrackerJob',
		'AvgDpiaPatternDetectionJob',
		'AvgRetentionJob',
		'AvgCollectEvidenceJob',
		'BrpHealthCheckJob',
		'BrpMonitorJob',
	];

	/**
	 * The job classes named in appinfo/info.xml.
	 *
	 * @return array<int, string> The short class names.
	 */
	private function registeredJobs(): array {
		$xml = (string) file_get_contents($this->root() . '/appinfo/info.xml');
		preg_match_all('#<job>OCA\\\\Pipelinq\\\\BackgroundJob\\\\(\w+)</job>#', $xml, $matches);

		return $matches[1];
	}//end registeredJobs()

	/**
	 * Scenario: The AVG/BRP jobs and their registrations are removed.
	 *
	 * Each retired job class file is gone and info.xml registers none of
	 * them; every job that info.xml still registers has its class. The spec
	 * also names BrpRetentionJob, which is a live registered job today, so it
	 * is not asserted gone here.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-the-avgbrp-jobs-and-their-registrations-are-removed
	 *
	 * @return void
	 */
	public function testTheRetiredJobsAreNeitherClassesNorRegistered(): void {
		$registered = $this->registeredJobs();
		$this->assertGreaterThan(expected: 5, actual: count($registered), message: 'info.xml registers the live jobs');

		foreach (self::RETIRED_JOBS as $job) {
			$this->assertFileDoesNotExist(filename: $this->root() . '/lib/BackgroundJob/' . $job . '.php', message: $job . ' class is gone');
			$this->assertNotContains(needle: $job, haystack: $registered, message: $job . ' is not registered in info.xml');
		}

		foreach ($registered as $job) {
			$this->assertFileExists(filename: $this->root() . '/lib/BackgroundJob/' . $job . '.php', message: 'a registered job has its class: ' . $job);
		}
	}//end testTheRetiredJobsAreNeitherClassesNorRegistered()

	/**
	 * Scenario: Orphaned oc_jobs rows are cleaned on upgrade.
	 *
	 * The two repair steps that unregister the retired jobs are registered in
	 * info.xml, and between them they name every retired job, so the scheduler
	 * has no row left pointing at a missing class.
	 *
	 * @spec openspec/specs/avg-local-surface-retirement/spec.md#scenario-orphaned-ocjobs-rows-are-cleaned-on-upgrade
	 *
	 * @return void
	 */
	public function testEveryRetiredJobHasARepairStepThatUnregistersIt(): void {
		$xml = (string) file_get_contents($this->root() . '/appinfo/info.xml');
		$this->assertStringContainsString(needle: '<step>OCA\\Pipelinq\\Repair\\RemoveRetiredAvgJobs</step>', haystack: $xml);
		$this->assertStringContainsString(needle: '<step>OCA\\Pipelinq\\Repair\\RemoveBrpMonitorState</step>', haystack: $xml);

		$named = [];
		foreach ([\OCA\Pipelinq\Repair\RemoveRetiredAvgJobs::class, \OCA\Pipelinq\Repair\RemoveBrpMonitorState::class] as $step) {
			$jobs = (new \ReflectionClassConstant($step, 'RETIRED_JOBS'))->getValue();
			foreach ($jobs as $class) {
				$named[] = substr((string) strrchr($class, '\\'), 1);
			}
		}

		sort($named);
		$expected = self::RETIRED_JOBS;
		sort($expected);
		$this->assertSame(expected: $expected, actual: $named);
	}//end testEveryRetiredJobHasARepairStepThatUnregistersIt()
}//end class
