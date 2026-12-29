<?php

/**
 * The GL mapping and outbound journal schemas moved to shillinq and are no longer registered here.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped register and its fragments as the importer does.
 */
class PosBookkeepingSchemaRetirementTest extends TestCase {

	/**
	 * The schemas the bookkeeping move retired.
	 */
	private const RETIRED_SCHEMAS = ['glAccountMapping', 'posJournalEntryOutbound'];

	/**
	 * The schema keys of one register file.
	 *
	 * @param string $path The file path.
	 *
	 * @return string[] The schema keys.
	 */
	private function schemaKeys(string $path): array {
		$register = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return array_keys($register['components']['schemas'] ?? []);
	}//end schemaKeys()

	/**
	 * Scenario: GL chart and outbound journal schema are no longer registered.
	 *
	 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#scenario-gl-chart-and-outbound-journal-schema-are-no-longer-registered
	 *
	 * @return void
	 */
	public function testNoRegisterFileRegistersTheRetiredBookkeepingSchemas(): void {
		$settings = dirname(__DIR__, 2) . '/lib/Settings';
		$files = array_merge([$settings . '/pipelinq_register.json'], glob($settings . '/register.d/*.json'));
		$this->assertGreaterThan(10, count($files), 'the register and its fragments were found');

		$registered = [];
		foreach ($files as $file) {
			$registered = array_merge($registered, $this->schemaKeys($file));
		}

		$this->assertContains('posZReport', $registered, 'the schemas were read');
		$this->assertSame([], array_values(array_intersect(self::RETIRED_SCHEMAS, $registered)));
		$this->assertSame(['posZReport'], $this->schemaKeys($settings . '/register.d/50-pos-end-of-day-bookkeeping.json'));
	}//end testNoRegisterFileRegistersTheRetiredBookkeepingSchemas()
}//end class
