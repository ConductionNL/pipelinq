<?php

/**
 * Tests for BearerJsonPost.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost;
use PHPUnit\Framework\TestCase;

/**
 * The telephony adapters post JSON with a bearer token and a 10 second timeout.
 */
class BearerJsonPostTest extends TestCase {

	/**
	 * The options carry the bearer header, the JSON content type and the 10 second timeout.
	 *
	 * @return void
	 */
	public function testTheOptionsCarryTheBearerTokenAndTheTimeout(): void {
		$options = (new BearerJsonPost(token: 'abc123'))->options(body: ['to' => '+31205550100']);

		self::assertSame(
			expected: ['Authorization' => 'Bearer abc123', 'Content-Type' => 'application/json'],
			actual: $options['headers']
		);
		self::assertSame(expected: 10, actual: $options['timeout']);
	}//end testTheOptionsCarryTheBearerTokenAndTheTimeout()

	/**
	 * The body is the JSON encoding of what the adapter asked to send, nested values included.
	 *
	 * @return void
	 */
	public function testTheBodyIsTheJsonOfTheRequest(): void {
		$call = ['from' => ['extension' => '204'], 'to' => '+31205550100', 'play' => false];

		$options = (new BearerJsonPost(token: 't'))->options(body: $call);

		self::assertSame(expected: $call, actual: json_decode(json: $options['body'], associative: true));
	}//end testTheBodyIsTheJsonOfTheRequest()

	/**
	 * An empty request is sent as an empty JSON list.
	 *
	 * @return void
	 */
	public function testAnEmptyRequestIsAnEmptyJsonList(): void {
		self::assertSame(expected: '[]', actual: (new BearerJsonPost(token: 't'))->options(body: [])['body']);
	}//end testAnEmptyRequestIsAnEmptyJsonList()
}//end class
