<?php

/**
 * Behavioural tests for the PlainResponseData trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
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

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\PlainResponseData;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * Only a 200 response carrying an array gives its data.
 *
 * @covers \OCA\Pipelinq\Util\PlainResponseData
 */
class PlainResponseDataTest extends TestCase {

	/**
	 * Read the data of a response through the trait.
	 *
	 * @param DataResponse|JSONResponse $response The response to read.
	 *
	 * @return array|null The data, or null.
	 */
	private function read(DataResponse|JSONResponse $response): ?array {
		$host = new class {
			use PlainResponseData;

			public function run(DataResponse|JSONResponse $response): ?array {
				return $this->plainData(response: $response);
			}
		};

		return $host->run(response: $response);
	}//end read()

	/**
	 * A 200 data response gives its array.
	 *
	 * @return void
	 */
	public function testOkDataResponseGivesData(): void {
		$this->assertSame(['a' => 1], $this->read(response: new DataResponse(['a' => 1], Http::STATUS_OK)));
	}//end testOkDataResponseGivesData()

	/**
	 * A 200 JSON response gives its array too.
	 *
	 * @return void
	 */
	public function testOkJsonResponseGivesData(): void {
		$this->assertSame(['b' => 2], $this->read(response: new JSONResponse(['b' => 2], Http::STATUS_OK)));
	}//end testOkJsonResponseGivesData()

	/**
	 * A non-200 status gives null even when it carries an array.
	 *
	 * @return void
	 */
	public function testErrorStatusGivesNull(): void {
		$this->assertNull($this->read(response: new DataResponse(['a' => 1], Http::STATUS_NOT_FOUND)));
	}//end testErrorStatusGivesNull()

	/**
	 * A 200 response whose data is not an array gives null.
	 *
	 * @return void
	 */
	public function testNonArrayDataGivesNull(): void {
		$this->assertNull($this->read(response: new DataResponse('text', Http::STATUS_OK)));
	}//end testNonArrayDataGivesNull()
}//end class
