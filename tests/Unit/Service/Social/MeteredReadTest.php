<?php

/**
 * Unit tests for MeteredRead.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\MeteredRead;
use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use PHPUnit\Framework\TestCase;

/**
 * MeteredRead carries a read request together with the adapter that prices it.
 */
class MeteredReadTest extends TestCase {

	/**
	 * The read exposes exactly the call and the adapter it was built with.
	 *
	 * @return void
	 */
	public function testKeepsTheCallAndTheAdapterItWasBuiltWith(): void {
		$call    = new SocialAdapterCall(method: 'GET', path: '/tweets/42');
		$adapter = $this->createStub(SocialNetworkAdapter::class);

		$read = new MeteredRead(call: $call, adapter: $adapter);

		$this->assertSame($call, $read->call);
		$this->assertSame($adapter, $read->adapter);
	}//end testKeepsTheCallAndTheAdapterItWasBuiltWith()

	/**
	 * The read cost is the one the adapter names, not a value stored on the read.
	 *
	 * @return void
	 */
	public function testReadCostComesFromTheAdapter(): void {
		$adapter = $this->createStub(SocialNetworkAdapter::class);
		$adapter->method('costPerRead')->willReturn(0.005);
		$adapter->method('network')->willReturn('x');

		$read = new MeteredRead(
			call: new SocialAdapterCall(method: 'GET', path: '/tweets/7'),
			adapter: $adapter,
		);

		$this->assertSame(0.005, $read->adapter->costPerRead());
		$this->assertSame('x', $read->adapter->network());
		$this->assertSame('/tweets/7', $read->call->path);
	}//end testReadCostComesFromTheAdapter()
}//end class
