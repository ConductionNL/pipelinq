<?php

/**
 * DemoRecordSweeper: without a register nothing is looked up or removed.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\Demo\DemoRecordSweeper;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The sweeper on an install without a register.
 */
#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoRecordSweeper::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class DemoRecordSweeperTest extends TestCase {

	/**
	 * Without a register no slug is present and nothing is removed, and nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutARegisterNothingIsReadOrRemoved(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->never())->method($this->anything());
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method($this->anything());
		$sweeper = new DemoRecordSweeper(registerResolver: new RegisterResolverService(appConfig: $appConfig), schemaMapper: $schemas, objectService: $objects);
		$wanted  = [['@self' => ['schema' => 'client', 'slug' => 'demo-acme']]];

		$this->assertSame([], $sweeper->presentSlugs(objects: $wanted));
		$this->assertNull($sweeper->removeMatching(objects: $wanted));
	}//end testWithoutARegisterNothingIsReadOrRemoved()
}//end class
