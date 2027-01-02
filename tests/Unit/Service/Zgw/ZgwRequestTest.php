<?php

/**
 * ZgwRequest: the request a ZGW component call carries.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Service\Zgw\ZgwRequest;
use PHPUnit\Framework\TestCase;

/**
 * The request keeps what it was given and defaults the optional parts to none.
 */
class ZgwRequestTest extends TestCase {
	/**
	 * A request with only a target has no body, no extra headers and no query.
	 *
	 * @return void
	 */
	public function testTheOptionalPartsDefaultToNone(): void {
		$request = new ZgwRequest(componentUrl: 'https://zrc.example', method: 'GET', path: '/zaken');

		$this->assertSame(expected: 'https://zrc.example', actual: $request->componentUrl);
		$this->assertSame(expected: 'GET', actual: $request->method);
		$this->assertSame(expected: '/zaken', actual: $request->path);
		$this->assertNull(actual: $request->body);
		$this->assertSame(expected: [], actual: $request->extraHeaders);
		$this->assertSame(expected: [], actual: $request->query);
	}//end testTheOptionalPartsDefaultToNone()

	/**
	 * A request keeps its body, extra headers and query exactly as given.
	 *
	 * @return void
	 */
	public function testTheGivenPartsAreKept(): void {
		$request = new ZgwRequest(
			componentUrl: 'https://zrc.example',
			method: 'POST',
			path: '/rollen',
			body: ['zaak' => 'https://zrc.example/zaken/1'],
			extraHeaders: ['If-Match' => '"abc"'],
			query: ['page' => 2]
		);

		$this->assertSame(expected: ['zaak' => 'https://zrc.example/zaken/1'], actual: $request->body);
		$this->assertSame(expected: ['If-Match' => '"abc"'], actual: $request->extraHeaders);
		$this->assertSame(expected: ['page' => 2], actual: $request->query);
	}//end testTheGivenPartsAreKept()
}//end class
