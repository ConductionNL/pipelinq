<?php

/**
 * Unit tests for MeteredRead.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\MeteredRead;
use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MeteredRead.
 */
class MeteredReadPr6055Test extends TestCase {

	/**
	 * A read keeps the request and the adapter it goes through, and the adapter prices it.
	 *
	 * @return void
	 */
	public function testKeepsTheCallAndTheAdapter(): void {
		$call = new SocialAdapterCall(method: 'GET', path: '/2/tweets/1');
		$adapter = $this->createMock(SocialNetworkAdapter::class);
		$adapter->method('costPerRead')->willReturn(0.005);

		$read = new MeteredRead(call: $call, adapter: $adapter);

		$this->assertSame($call, $read->call);
		$this->assertSame($adapter, $read->adapter);
		$this->assertSame(0.005, $read->adapter->costPerRead());
	}//end testKeepsTheCallAndTheAdapter()

	/**
	 * Two reads do not share state: each keeps its own request.
	 *
	 * @return void
	 */
	public function testTwoReadsKeepTheirOwnCalls(): void {
		$adapter = $this->createMock(SocialNetworkAdapter::class);
		$first = new MeteredRead(call: new SocialAdapterCall(method: 'GET', path: '/a'), adapter: $adapter);
		$second = new MeteredRead(call: new SocialAdapterCall(method: 'POST', path: '/b'), adapter: $adapter);

		$this->assertSame('/a', $first->call->path);
		$this->assertSame('POST', $second->call->method);
	}//end testTwoReadsKeepTheirOwnCalls()
}//end class
