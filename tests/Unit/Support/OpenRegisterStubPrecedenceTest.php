<?php

/**
 * The unit suite resolves its OpenRegister stub classes from tests/Stubs.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * ObjectService and ObjectEntity come from the suite's stubs, whether or not the
 * real OpenRegister app is autoloadable in the same process.
 *
 * @spec openspec/specs/test-harness/spec.md#requirement-deterministic-openregister-stub-precedence-in-the-unit-suite
 */
#[CoversNothing]
class OpenRegisterStubPrecedenceTest extends TestCase {

	/**
	 * Both stubbed classes resolve to their files under tests/Stubs.
	 *
	 * @return void
	 */
	public function testTheStubbedClassesResolveToTheStubFiles(): void {
		$stubs = realpath(path: __DIR__ . '/../../Stubs');

		$this->assertSame(
			expected: $stubs . '/Service/ObjectService.php',
			actual: (new ReflectionClass(objectOrClass: ObjectService::class))->getFileName()
		);
		$this->assertSame(
			expected: $stubs . '/Db/ObjectEntity.php',
			actual: (new ReflectionClass(objectOrClass: ObjectEntity::class))->getFileName()
		);
	}//end testTheStubbedClassesResolveToTheStubFiles()
}//end class
