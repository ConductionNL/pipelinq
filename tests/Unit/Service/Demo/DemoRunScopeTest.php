<?php

/**
 * Unit tests for the Pipelinq DemoRunScope.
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
 *
 * @spec openspec/specs/first-time-setup/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\Demo\DemoRunScope;
use PHPUnit\Framework\TestCase;

/**
 * The scope keeps the uuid map and run schema it was given, and refuses writes.
 */
class DemoRunScopeTest extends TestCase {
	/**
	 * The values come back as given.
	 *
	 * @return void
	 */
	public function testKeepsUuidMapAndRunSchema(): void {
		$scope = new DemoRunScope(uuids: ['journey' => 'u-1'], runSchema: 'journey_run');

		$this->assertSame(['journey' => 'u-1'], $scope->uuids);
		$this->assertSame('journey_run', $scope->runSchema);
	}//end testKeepsUuidMapAndRunSchema()

	/**
	 * The scope is read-only once built.
	 *
	 * @return void
	 */
	public function testScopeIsReadOnly(): void {
		$scope = new DemoRunScope(uuids: [], runSchema: 'run');

		$this->expectException(\Error::class);
		$scope->runSchema = 'other'; // @phpstan-ignore-line
	}//end testScopeIsReadOnly()
}//end class
