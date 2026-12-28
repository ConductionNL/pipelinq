<?php

/**
 * Unit tests for BearerJsonPost: the request options of a call placed at a telephony provider.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the CTI adapters, the click-to-call spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost;
use PHPUnit\Framework\TestCase;

/**
 * The options the CTI adapters hand to the HTTP client.
 */
class BearerJsonPostPr5964Test extends TestCase {

	/**
	 * The request carries the token as a bearer credential, says it is JSON, and is cut off after ten seconds.
	 *
	 * @return void
	 */
	public function testTheRequestCarriesTheBearerTokenAndAJsonContentType(): void {
		$options = (new BearerJsonPost(token: 'secret-token'))->options(body: ['to' => '+31612345678']);

		$this->assertSame('Bearer secret-token', $options['headers']['Authorization']);
		$this->assertSame('application/json', $options['headers']['Content-Type']);
		$this->assertSame(10, $options['timeout']);
	}

	/**
	 * The body is the call encoded as JSON, so the provider reads back what the adapter built.
	 *
	 * @return void
	 */
	public function testTheBodyIsTheCallEncodedAsJson(): void {
		$call = ['from' => '1001', 'to' => '+31612345678', 'options' => ['record' => true]];

		$options = (new BearerJsonPost(token: 't'))->options(body: $call);

		$this->assertSame($call, json_decode($options['body'], true));
	}

	/**
	 * The token of one instance never leaks into the next one's headers.
	 *
	 * @return void
	 */
	public function testEachInstanceKeepsItsOwnToken(): void {
		$first = (new BearerJsonPost(token: 'one'))->options(body: []);
		$second = (new BearerJsonPost(token: 'two'))->options(body: []);

		$this->assertSame('Bearer one', $first['headers']['Authorization']);
		$this->assertSame('Bearer two', $second['headers']['Authorization']);
	}
}
