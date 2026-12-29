<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AccountPublishRun;
use OCA\Pipelinq\Service\AdapterAttempt;
use OCA\Pipelinq\Service\PublishingAccount;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the two carriers of a social publish run: one post to one
 * account, and one request to one network adapter.
 */
class PublishRunCarriersTest extends TestCase {

	/**
	 * An account run carries its post and account, and starts without a
	 * publication until the run records one.
	 *
	 * @return void
	 */
	public function testAnAccountRunCarriesItsPostAndRecordsThePublication(): void {
		$account = new PublishingAccount(id: 'acc-1', row: ['network' => 'linkedin']);
		$run     = new AccountPublishRun(post: ['id' => 'post-1', 'body' => 'Open day'], account: $account);

		$this->assertSame(expected: ['id' => 'post-1', 'body' => 'Open day'], actual: $run->post);
		$this->assertSame(expected: $account, actual: $run->account);
		$this->assertSame(expected: [], actual: $run->publication);

		$run->publication = ['externalId' => 'urn:li:share:1'];

		$this->assertSame(expected: ['externalId' => 'urn:li:share:1'], actual: $run->publication);
	}//end testAnAccountRunCarriesItsPostAndRecordsThePublication()

	/**
	 * An adapter attempt pairs the adapter with the request it is asked to publish.
	 *
	 * @return void
	 */
	public function testAnAdapterAttemptPairsTheAdapterWithItsRequest(): void {
		$adapter = $this->createMock(originalClassName: SocialNetworkAdapter::class);
		$request = new SocialPublishRequest(network: 'mastodon', body: 'Open day');

		$attempt = new AdapterAttempt(adapter: $adapter, request: $request);

		$this->assertSame(expected: $adapter, actual: $attempt->adapter);
		$this->assertSame(expected: 'mastodon', actual: $attempt->request->network);
	}//end testAnAdapterAttemptPairsTheAdapterWithItsRequest()
}//end class
