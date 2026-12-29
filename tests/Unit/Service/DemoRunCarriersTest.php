<?php

/**
 * Unit tests for the demo run and forms answer carriers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Listener\FormsAnswer;
use OCA\Pipelinq\Service\Demo\DemoRunScope;
use OCA\Pipelinq\Service\Demo\DemoRunTarget;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the carriers DemoRunScope, DemoRunTarget and FormsAnswer.
 */
class DemoRunCarriersTest extends TestCase {

	/**
	 * A run scope keeps the uuids it may touch and the schema its runs are written to.
	 *
	 * @return void
	 */
	public function testAScopeKeepsItsUuidsAndRunSchema(): void {
		$scope = new DemoRunScope(uuids: ['u-1', 'u-2'], runSchema: 'demo-run');

		$this->assertSame(expected: ['u-1', 'u-2'], actual: $scope->uuids);
		$this->assertSame(expected: 'demo-run', actual: $scope->runSchema);
	}//end testAScopeKeepsItsUuidsAndRunSchema()

	/**
	 * A run target keeps its journey and the very scope it was given, and the scope cannot be swapped.
	 *
	 * @return void
	 */
	public function testATargetKeepsItsJourneyAndScope(): void {
		$scope  = new DemoRunScope(uuids: [], runSchema: 'demo-run');
		$target = new DemoRunTarget(journeyId: 'journey-3', scope: $scope);

		$this->assertSame(expected: 'journey-3', actual: $target->journeyId);
		$this->assertSame(expected: $scope, actual: $target->scope);

		$this->expectException(exception: Error::class);
		$target->scope = new DemoRunScope(uuids: ['x'], runSchema: 'other');
	}//end testATargetKeepsItsJourneyAndScope()

	/**
	 * A forms answer keeps the form and submission numbers as integers, and cannot be changed.
	 *
	 * @return void
	 */
	public function testAFormsAnswerKeepsTheFormAndSubmissionNumbers(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 345);

		$this->assertSame(expected: 12, actual: $answer->formId);
		$this->assertSame(expected: 345, actual: $answer->submissionId);

		$this->expectException(exception: Error::class);
		$answer->formId = 13;
	}//end testAFormsAnswerKeepsTheFormAndSubmissionNumbers()
}//end class
