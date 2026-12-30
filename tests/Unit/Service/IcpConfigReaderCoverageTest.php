<?php

/**
 * Coverage tests for IcpConfigReader's sensitive and JSON-array writers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\IcpConfigReader;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Coverage tests for IcpConfigReader.
 */
#[CoversClass(\OCA\Pipelinq\Service\IcpConfigReader::class)]
class IcpConfigReaderCoverageTest extends TestCase {
	/**
	 * A sensitive value is stored sensitive and lazy.
	 *
	 * @return void
	 */
	public function testSetSensitiveString(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('setValueString')
			->with('pipelinq', 'icp_api_key', 'secret', true, true);

		(new IcpConfigReader($appConfig))->setSensitiveString('icp_api_key', 'secret');
	}//end testSetSensitiveString()

	/**
	 * An array is stored as JSON; anything else as an empty JSON array.
	 *
	 * @return void
	 */
	public function testSetJsonArray(): void {
		$stored = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->exactly(2))->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[] = [$app, $key, $value];
				return true;
			}
		);
		$reader = new IcpConfigReader($appConfig);

		$reader->setJsonArray('icp_sectors', ['retail', 'events']);
		$reader->setJsonArray('icp_sectors', 'not-an-array');

		$this->assertSame(
			[['pipelinq', 'icp_sectors', '["retail","events"]'], ['pipelinq', 'icp_sectors', '[]']],
			$stored
		);
	}//end testSetJsonArray()
}//end class
