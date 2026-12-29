<?php

/**
 * Tests for TrackingResponses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#2.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\TrackingResponses;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The open pixel, the gone answer and the click redirect.
 */
#[CoversClass(\OCA\Pipelinq\Controller\Support\TrackingResponses::class)]
class TrackingResponsesTest extends TestCase {

	/**
	 * The pixel is a 200 GIF.
	 *
	 * @return void
	 */
	public function testPixelIsAGif(): void {
		$response = (new TrackingResponses())->pixel();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'GIF89a', actual: substr(string: $response->render(), offset: 0, length: 6));
	}//end testPixelIsAGif()

	/**
	 * An expired link is a 410 with the same message whatever was wrong with it.
	 *
	 * @return void
	 */
	public function testExpiredIsAGoneAnswer(): void {
		$response = (new TrackingResponses())->expired();

		$this->assertSame(expected: Http::STATUS_GONE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Link expired or invalid'], actual: $response->getData());
	}//end testExpiredIsAGoneAnswer()

	/**
	 * The click redirect is a 302 to the target, not the default 303.
	 *
	 * @return void
	 */
	public function testRedirectIsAFoundToTheTarget(): void {
		$response = (new TrackingResponses())->redirect(url: 'https://pipelinq.nl/q4');

		$this->assertSame(expected: Http::STATUS_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: 'https://pipelinq.nl/q4', actual: $response->getRedirectURL());
	}//end testRedirectIsAFoundToTheTarget()
}//end class
