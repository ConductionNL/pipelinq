<?php

/**
 * Unit tests for the saver behind the contact channel backfill.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-existing-records-backfill-channel-arrays-on-upgrade
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Repair\Support\ChannelPatchSaver;
use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A saved record counts as fixed; a refused one is logged and counts as stuck.
 */
#[CoversClass(ChannelPatchSaver::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\SchemaWriteTarget::class)]
class ChannelPatchSaverTest extends TestCase {
	/**
	 * Build the write target over a mocked object service.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 *
	 * @return SchemaWriteTarget
	 */
	private function target(ObjectServiceInterface $objects): SchemaWriteTarget {
		return new SchemaWriteTarget(objectService: $objects, register: 'reg', schema: 'sch', actingAdmin: null);
	}//end target()

	/**
	 * A successful save is saved under the record's id, with RBAC off, and reports fixed.
	 *
	 * @return void
	 */
	public function testASavedRecordIsFixed(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			$this->equalTo(['id' => 'u-1', 'emails' => []]),
			$this->anything(),
			false,
			false
		);

		$saver = new ChannelPatchSaver(logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(expected: 'fixed', actual: $saver->save(target: $this->target($objects), record: ['id' => 'u-1', 'emails' => []]));
	}//end testASavedRecordIsFixed()

	/**
	 * A failing save is logged with the uuid and schema and reports stuck.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndStuck(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('denied'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'BackfillContactChannelArrays: failed to save record',
			['uuid' => 'u-2', 'schema' => 'sch', 'error' => 'denied']
		);

		$saver = new ChannelPatchSaver(logger: $logger);

		$this->assertSame(expected: 'stuck', actual: $saver->save(target: $this->target($objects), record: ['id' => 'u-2']));
	}//end testAFailedSaveIsLoggedAndStuck()
}//end class
