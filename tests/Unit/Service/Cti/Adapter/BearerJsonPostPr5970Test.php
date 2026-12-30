<?php

/**
 * Unit tests for BearerJsonPost.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BearerJsonPost.
 */
class BearerJsonPostPr5970Test extends TestCase {

	/**
	 * The request carries the bearer token, the JSON content type, the encoded body and a ten second timeout.
	 *
	 * @return void
	 */
	public function testOptionsCarryTheTokenTheBodyAndTheTimeout(): void {
		$options = (new BearerJsonPost(token: 'secret-token'))->options(body: ['number' => '+31201234567', 'wait' => true]);

		$this->assertSame(expected: 'Bearer secret-token', actual: $options['headers']['Authorization']);
		$this->assertSame(expected: 'application/json', actual: $options['headers']['Content-Type']);
		$this->assertSame(expected: '{"number":"+31201234567","wait":true}', actual: $options['body']);
		$this->assertSame(expected: 10, actual: $options['timeout']);
	}//end testOptionsCarryTheTokenTheBodyAndTheTimeout()

	/**
	 * Each call encodes the body it is given, so one instance serves many requests.
	 *
	 * @return void
	 */
	public function testEachCallEncodesItsOwnBody(): void {
		$post = new BearerJsonPost(token: 't');

		$this->assertSame(expected: '[]', actual: $post->options(body: [])['body']);
		$this->assertSame(expected: '{"a":1}', actual: $post->options(body: ['a' => 1])['body']);
	}//end testEachCallEncodesItsOwnBody()
}//end class
