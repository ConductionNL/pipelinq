<?php

/**
 * Unit tests for the Pipelinq DemoRunTarget.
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
use OCA\Pipelinq\Service\Demo\DemoRunTarget;
use PHPUnit\Framework\TestCase;

/**
 * The target pairs a journey id with the scope the seed runs in.
 */
class DemoRunTargetTest extends TestCase {
	/**
	 * The journey id and the very same scope come back.
	 *
	 * @return void
	 */
	public function testKeepsJourneyIdAndScope(): void {
		$scope  = new DemoRunScope(uuids: ['a' => 'b'], runSchema: 'run');
		$target = new DemoRunTarget(journeyId: 'j-9', scope: $scope);

		$this->assertSame('j-9', $target->journeyId);
		$this->assertSame($scope, $target->scope);
	}//end testKeepsJourneyIdAndScope()
}//end class
