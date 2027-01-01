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
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * The data of a successful array response, and nothing from any other response.
 */
#[CoversTrait(\OCA\Pipelinq\Util\PlainResponseData::class)]
class PlainResponseDataTest extends TestCase {

	/**
	 * The data a response gives through the trait.
	 *
	 * @param DataResponse|JSONResponse $response The response.
	 *
	 * @return array<mixed>|null
	 */
	private function plain(DataResponse|JSONResponse $response): ?array {
		$host = new class {
			use PlainResponseData;

			/**
			 * The plain data of a response.
			 *
			 * @param DataResponse|JSONResponse $response The response.
			 *
			 * @return array<mixed>|null
			 */
			public function read(DataResponse|JSONResponse $response): ?array {
				return $this->plainData(response: $response);
			}
		};

		return $host->read(response: $response);
	}//end plain()

	/**
	 * A 200 response with an array gives that array, for both response kinds.
	 *
	 * @return void
	 */
	public function testAnOkResponseWithAnArrayGivesItsData(): void {
		$this->assertSame(expected: ['id' => 1], actual: $this->plain(response: new DataResponse(['id' => 1])));
		$this->assertSame(expected: ['id' => 2], actual: $this->plain(response: new JSONResponse(['id' => 2])));
	}//end testAnOkResponseWithAnArrayGivesItsData()

	/**
	 * A failed response, or one whose data is not an array, gives nothing.
	 *
	 * @return void
	 */
	public function testAFailedOrNonArrayResponseGivesNothing(): void {
		$this->assertNull(actual: $this->plain(response: new DataResponse(['id' => 1], Http::STATUS_NOT_FOUND)));
		$this->assertNull(actual: $this->plain(response: new JSONResponse('text')));
	}//end testAFailedOrNonArrayResponseGivesNothing()
}//end class
