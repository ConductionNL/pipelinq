<?php

/**
 * Unit tests for AdapterAttempt.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AdapterAttempt;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AdapterAttempt.
 */
class AdapterAttemptTest extends TestCase {

	/**
	 * An attempt keeps the adapter and the resolved request it was built with.
	 *
	 * @return void
	 */
	public function testKeepsTheAdapterAndTheRequest(): void {
		$adapter = $this->createMock(SocialNetworkAdapter::class);
		$adapter->method('network')->willReturn('mastodon');
		$request = new SocialPublishRequest(network: 'mastodon', body: 'Hello');

		$attempt = new AdapterAttempt(adapter: $adapter, request: $request);

		$this->assertSame($adapter, $attempt->adapter);
		$this->assertSame($request, $attempt->request);
		$this->assertSame($attempt->adapter->network(), $attempt->request->network);
	}//end testKeepsTheAdapterAndTheRequest()

	/**
	 * The request keeps its defaults: an organisation account, no link and no acting user.
	 *
	 * @return void
	 */
	public function testTheRequestDefaultsStayAsDocumented(): void {
		$attempt = new AdapterAttempt(
			adapter: $this->createMock(SocialNetworkAdapter::class),
			request: new SocialPublishRequest(network: 'x', body: 'Post')
		);

		$this->assertSame('organisation', $attempt->request->accountKind);
		$this->assertSame('', $attempt->request->link);
		$this->assertNull($attempt->request->actingUserId);
	}//end testTheRequestDefaultsStayAsDocumented()
}//end class
