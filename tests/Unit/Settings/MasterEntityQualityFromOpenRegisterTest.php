<?php

/**
 * Behavioural tests for where a master entity's quality score comes from.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/master-data-management/spec.md#requirement-req-mdm-007-data-quality-score-per-master-entity
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The master entity's quality score is OpenRegister's materialised one; the app scores nothing itself.
 */
class MasterEntityQualityFromOpenRegisterTest extends TestCase {

	/**
	 * The masterEntity schema as the register fragment ships it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/90-master-data-management.json';
		$fragment = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['schemas']['masterEntity'];
	}//end schema()

	/**
	 * No class of the app scores master entities any more.
	 *
	 * @return void
	 */
	public function testThereIsNoAppSideQualityScorer(): void {
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (preg_match('/DataQualityScorer/i', $file->getFilename()) === 1) {
				$found[] = $file->getPathname();
			}
		}

		$this->assertSame([], $found);
	}//end testThereIsNoAppSideQualityScorer()

	/**
	 * The schema asks OpenRegister to materialise the score and exposes it, and nothing app-side has to fill the public field.
	 *
	 * @return void
	 */
	public function testTheScoreIsTheOnesOpenRegisterMaterialises(): void {
		$schema = $this->schema();

		$this->assertSame('qualityScore', $schema['x-openregister-quality']['field']);
		$this->assertArrayHasKey('qualityScore', $schema['properties']);
		$this->assertArrayHasKey('dataQualityScore', $schema['properties']);
		$this->assertStringContainsString('materialised', $schema['properties']['qualityScore']['description']);
		$this->assertStringContainsString('qualityScore', $schema['properties']['dataQualityScore']['description']);
		$this->assertNotContains('dataQualityScore', $schema['required']);
		$this->assertNotContains('qualityScore', $schema['required']);
	}//end testTheScoreIsTheOnesOpenRegisterMaterialises()
}//end class
