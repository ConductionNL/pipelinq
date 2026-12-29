<?php

/**
 * SchemaMapService: unreadable settings give an empty map, logged once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SchemaMapService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\SchemaMapService::class)]
class SchemaMapServiceCoverageTest extends TestCase {

	/**
	 * A config read that throws is logged once and resolves nothing.
	 *
	 * @return void
	 */
	public function testUnreadableSettingsResolveNothing(): void {
		$settings = $this->createMock(originalClassName: IAppConfig::class);
		$settings->expects($this->once())->method('getValueString')->willThrowException(new RuntimeException('no config'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Failed to build Pipelinq schema map', ['exception' => 'no config']);

		$service = new SchemaMapService(appConfig: $settings, logger: $logger);
		self::assertNull(actual: $service->resolveEntityType(schemaId: '12'));
		self::assertNull(actual: $service->resolveEntityType(schemaId: '13'));
	}//end testUnreadableSettingsResolveNothing()
}//end class
