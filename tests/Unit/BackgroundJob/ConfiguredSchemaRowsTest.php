<?php

/**
 * Unit tests for ConfiguredSchemaRows: which rows the configured schema yields.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-pos-end-of-day-bookkeeping-post/tasks.md#3.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\BackgroundJob\ConfiguredSchemaRows;
use OCA\Pipelinq\Tests\Unit\Service\Support\ConfigRegisterResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ConfiguredSchemaRows::class)]
class ConfiguredSchemaRowsTest extends TestCase {

	/**
	 * Build the subject over a configuration and an object service.
	 *
	 * @param array         $values  App-config values by key.
	 * @param ObjectService $objects The object service.
	 *
	 * @return ConfiguredSchemaRows
	 */
	private function subject(array $values, ObjectService $objects): ConfiguredSchemaRows {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $values[$key] ?? $default
		);

		return new ConfiguredSchemaRows($objects, $config, new ConfigRegisterResolver(appConfig: $config));
	}//end subject()

	/**
	 * Without a register or schema nothing is read.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterOrSchemaGivesNoRowsAndNoRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->subject(['posShift_schema' => 's1'], $objects)->rows('posShift_schema'));
		$this->assertSame([], $this->subject(['register' => 'r1'], $objects)->rows('posShift_schema'));
	}//end testUnconfiguredRegisterOrSchemaGivesNoRowsAndNoRead()

	/**
	 * The schema is read from the register through the key's value.
	 *
	 * @return void
	 */
	public function testReadsTheSchemaTheKeyNamesInTheRegister(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'r1', 'schema' => 's9']])
			->willReturn([['id' => 'a']]);

		$rows = $this->subject(['register' => 'r1', 'posShift_schema' => 's9'], $objects)->rows('posShift_schema');

		$this->assertSame([['id' => 'a']], $rows);
	}//end testReadsTheSchemaTheKeyNamesInTheRegister()

	/**
	 * A failing read is thrown to the job, not swallowed.
	 *
	 * @return void
	 */
	public function testAFailingReadIsThrownToTheCaller(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('down'));

		$this->expectException(RuntimeException::class);
		$this->subject(['register' => 'r1', 'posShift_schema' => 's9'], $objects)->rows('posShift_schema');
	}//end testAFailingReadIsThrownToTheCaller()
}//end class
