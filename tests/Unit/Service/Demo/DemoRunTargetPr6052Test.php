<?php

/**
 * Unit tests for DemoRunTarget and DemoRunScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use Error;
use OCA\Pipelinq\Service\Demo\DemoRunScope;
use OCA\Pipelinq\Service\Demo\DemoRunTarget;
use PHPUnit\Framework\TestCase;

/**
 * A demo run target names the journey and the scope its runs are written in.
 */
class DemoRunTargetPr6052Test extends TestCase {

	/**
	 * The scope keeps the uuids in their order and the run schema.
	 *
	 * @return void
	 */
	public function testTheScopeKeepsTheUuidsAndTheRunSchema(): void {
		$scope = new DemoRunScope(uuids: ['lead-1' => 'u-1', 'lead-2' => 'u-2'], runSchema: 'journeyRun');

		$this->assertSame(expected: ['lead-1' => 'u-1', 'lead-2' => 'u-2'], actual: $scope->uuids);
		$this->assertSame(expected: 'journeyRun', actual: $scope->runSchema);
	}//end testTheScopeKeepsTheUuidsAndTheRunSchema()

	/**
	 * The target keeps the journey id and the very scope it was given.
	 *
	 * @return void
	 */
	public function testTheTargetKeepsTheJourneyAndTheScope(): void {
		$scope  = new DemoRunScope(uuids: [], runSchema: 'journeyRun');
		$target = new DemoRunTarget(journeyId: 'j-7', scope: $scope);

		$this->assertSame(expected: 'j-7', actual: $target->journeyId);
		$this->assertSame(expected: $scope, actual: $target->scope);
	}//end testTheTargetKeepsTheJourneyAndTheScope()

	/**
	 * Neither the scope's uuids nor the target's journey can be changed.
	 *
	 * @return void
	 */
	public function testTheScopeAndTheTargetCannotBeChanged(): void {
		$target = new DemoRunTarget(journeyId: 'j-7', scope: new DemoRunScope(uuids: [], runSchema: 'journeyRun'));

		try {
			$target->scope->uuids = ['x'];
			$this->fail(message: 'The uuids of a scope were changed.');
		} catch (Error) {
			// Expected: the uuids are readonly.
		}

		$this->expectException(exception: Error::class);
		$target->journeyId = 'j-8';
	}//end testTheScopeAndTheTargetCannotBeChanged()
}//end class
