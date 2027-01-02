<?php

/**
 * pipelinq keeps no master-data engine of its own: no app-side dedup engine,
 * no match projections on masterEntity and no app-local MDM views.
 * OpenRegister owns duplicate detection and the steward surface.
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
 * @spec openspec/specs/master-data-management/spec.md#scenario-app-side-dedup-engine-and-match-projections-are-gone
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Reads lib/, the register fragment and src/ as files.
 */
#[CoversNothing]
class MdmLocalSurfaceRetirementTest extends TestCase {

	/**
	 * The app-local MDM views the OR steward surface replaced.
	 */
	private const RETIRED_VIEWS = [
		'MdmMasterEntityListView',
		'MdmDuplicateCandidatesDashboard',
		'MdmSyncQueueAdmin',
		'MdmDataQualitySection',
		'MdmGoldenRecordSection',
		'MdmConflictResolutionModal',
		'MdmMergeWizardModal',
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
	 * Every file under a directory with one of the given extensions.
	 *
	 * @param string   $dir        The directory.
	 * @param string[] $extensions The extensions to keep.
	 *
	 * @return string[]
	 */
	private function files(string $dir, array $extensions): array {
		$found    = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
		);
		foreach ($iterator as $file) {
			if (in_array(needle: $file->getExtension(), haystack: $extensions, strict: true) === true) {
				$found[] = $file->getPathname();
			}
		}

		return $found;
	}//end files()

	/**
	 * Scenario: App-side dedup engine and match projections are gone.
	 *
	 * @spec openspec/specs/master-data-management/spec.md#scenario-app-side-dedup-engine-and-match-projections-are-gone
	 *
	 * @return void
	 */
	public function testTheDedupEngineAndMatchProjectionsAreGone(): void {
		$names = array_map(callback: 'basename', array: $this->files(dir: 'lib', extensions: ['php']));
		$this->assertContains(needle: 'Application.php', haystack: $names, message: 'lib/ was read');
		$this->assertNotContains(needle: 'DuplicateDetectionService.php', haystack: $names);
		$this->assertNotContains(needle: 'StringSimilarity.php', haystack: $names);

		$fragment = json_decode(
			json: (string) file_get_contents($this->root() . '/lib/Settings/register.d/90-master-data-management.json'),
			associative: true
		);
		$properties = $fragment['components']['schemas']['masterEntity']['properties'] ?? null;
		$this->assertIsArray(actual: $properties, message: 'masterEntity is declared');
		$this->assertArrayHasKey(key: 'goldenRecord', array: $properties);

		foreach (['matchName', 'matchEmail', 'matchKvkNumber', 'matchPhone'] as $projection) {
			$this->assertArrayNotHasKey(key: $projection, array: $properties, message: 'masterEntity still declares ' . $projection);
		}
	}//end testTheDedupEngineAndMatchProjectionsAreGone()

	/**
	 * Scenario: App-local MDM views are removed.
	 *
	 * @spec openspec/specs/master-data-management/spec.md#scenario-app-local-mdm-views-are-removed
	 *
	 * @return void
	 */
	public function testTheAppLocalMdmViewsAreGone(): void {
		$sources = $this->files(dir: 'src', extensions: ['vue', 'js']);
		$this->assertNotEmpty(actual: $sources, message: 'src/ was read');

		foreach ($sources as $source) {
			$this->assertNotContains(
				needle: pathinfo($source, PATHINFO_FILENAME),
				haystack: self::RETIRED_VIEWS,
				message: 'Retired MDM view still exists: ' . $source
			);
		}

		$registry = (string) file_get_contents($this->root() . '/src/registry.js');
		$this->assertNotSame(expected: '', actual: $registry, message: 'src/registry.js was read');
		foreach (self::RETIRED_VIEWS as $view) {
			$this->assertStringNotContainsString(needle: $view, haystack: $registry, message: 'src/registry.js still names ' . $view);
		}
	}//end testTheAppLocalMdmViewsAreGone()
}//end class
