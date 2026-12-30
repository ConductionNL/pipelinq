<?php

/**
 * Unit tests for the row saver of the UPL import.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Upl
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
 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Upl;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Upl\UplRowSaver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A saved row reports true; a refused one is logged with its URI and reports false.
 */
#[CoversClass(UplRowSaver::class)]
class UplRowSaverTest extends TestCase {
	/**
	 * A successful save passes the row with RBAC and multitenancy off.
	 *
	 * @return void
	 */
	public function testASavedRowReportsTrue(): void {
		$row = ['uri' => 'https://upl/1', 'name' => 'A', 'audience' => 'burger'];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with($this->equalTo($row), $this->anything(), false, false);
		$saver = new UplRowSaver(logger: $this->createMock(LoggerInterface::class));

		$this->assertTrue($saver->save(target: [$objects, 'reg', 'sch'], row: $row, existing: ['id' => 'u-1']));
	}//end testASavedRowReportsTrue()

	/**
	 * A failing save is logged with the row's URI and reports false.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndReportsFalse(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('denied'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('UplListImporter: could not save https://upl/2', ['exception' => 'denied']);
		$saver = new UplRowSaver(logger: $logger);

		$this->assertFalse($saver->save(target: [$objects, 'reg', 'sch'], row: ['uri' => 'https://upl/2'], existing: null));
	}//end testAFailedSaveIsLoggedAndReportsFalse()
}//end class
