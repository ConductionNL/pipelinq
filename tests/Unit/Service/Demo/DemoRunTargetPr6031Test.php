<?php

/**
 * Unit tests for DemoRunScope and DemoRunTarget.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\Demo\DemoRunScope;
use OCA\Pipelinq\Service\Demo\DemoRunTarget;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DemoRunScope and DemoRunTarget.
 *
 * @covers \OCA\Pipelinq\Service\Demo\DemoRunScope
 * @covers \OCA\Pipelinq\Service\Demo\DemoRunTarget
 */
class DemoRunTargetPr6031Test extends TestCase {

	/**
	 * A target holds its journey and the scope of records a demo run created.
	 *
	 * @return void
	 */
	public function testTargetHoldsJourneyAndScope(): void {
		$scope = new DemoRunScope(uuids: ['u1', 'u2'], runSchema: 'demo-run');
		$target = new DemoRunTarget(journeyId: 'j1', scope: $scope);

		$this->assertSame('j1', $target->journeyId);
		$this->assertSame($scope, $target->scope);
		$this->assertSame(['u1', 'u2'], $target->scope->uuids);
		$this->assertSame('demo-run', $target->scope->runSchema);
	}//end testTargetHoldsJourneyAndScope()

	/**
	 * A scope is read-only once built.
	 *
	 * @return void
	 */
	public function testScopeIsReadonly(): void {
		$scope = new DemoRunScope(uuids: [], runSchema: 's');

		$this->expectException(\Error::class);
		$scope->uuids = ['x'];
	}//end testScopeIsReadonly()
}//end class
