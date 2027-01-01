<?php

/**
 * Coverage tests for FacebookPageAdapter's small answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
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

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\FacebookPageAdapter;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Body limit, messaging platform, post URL, metrics call and the sharer address.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\FacebookPageAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\AbstractSocialAdapter::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Social\Support\PostMetricsCall::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Social\ReadsMetaConversations::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
class FacebookPageAdapterCoverageTest extends TestCase {

	/**
	 * The adapter, with its published-URL reader exposed.
	 *
	 * @return FacebookPageAdapter
	 */
	private function adapter(): FacebookPageAdapter {
		$gateway = $this->createMock(type: SocialBrokerGateway::class);

		return new class($gateway) extends FacebookPageAdapter {
			/**
			 * Expose the published-URL reader.
			 *
			 * @param array<string,mixed> $payload The response body.
			 * @param SocialPublishRequest $request The post.
			 *
			 * @return string
			 */
			public function url(array $payload, SocialPublishRequest $request): string {
				return $this->readPublishedUrl(payload: $payload, request: $request);
			}//end url()
		};
	}//end adapter()

	/**
	 * A page post request, with or without a link.
	 *
	 * @param string $link The link.
	 *
	 * @return SocialPublishRequest
	 */
	private function post(string $link): SocialPublishRequest {
		return new SocialPublishRequest(
			network: 'facebook',
			body: 'Nieuws',
			link: $link,
			credentialRef: '00000000-0000-0000-0000-000000000000',
			externalAccountId: 'page-1',
			accountKind: 'organisation',
		);
	}//end post()

	/**
	 * The fixed answers of the adapter.
	 *
	 * @return void
	 */
	public function testFixedAnswers(): void {
		$adapter = $this->adapter();

		self::assertSame(5000, $adapter->bodyLimit());
		self::assertSame('messenger', $adapter->messagingPlatform());
	}//end testFixedAnswers()

	/**
	 * The composite post id becomes the public post address; no id, no address.
	 *
	 * @return void
	 */
	public function testPublishedUrlFromCompositeId(): void {
		$adapter = $this->adapter();
		$post = $this->post('');

		self::assertSame('https://www.facebook.com/123/posts/456', $adapter->url(['id' => '123_456'], $post));
		self::assertSame('', $adapter->url([], $post));
	}//end testPublishedUrlFromCompositeId()

	/**
	 * Insights are asked for the post's three surviving metrics; without an id nothing is asked.
	 *
	 * @return void
	 */
	public function testMetricsCall(): void {
		$adapter = $this->adapter();
		$call = $adapter->metricsCall('123_456', []);

		self::assertNotNull($call);
		self::assertSame('GET', $call->method);
		self::assertSame(
			'/' . FacebookPageAdapter::GRAPH_VERSION . '/123_456/insights?metric=post_video_views,post_clicks,post_reactions_by_type_total',
			$call->path
		);
		self::assertNull($adapter->metricsCall('  ', []));
	}//end testMetricsCall()

	/**
	 * The sharer carries the link; without one it opens Facebook itself.
	 *
	 * @return void
	 */
	public function testComposerUrl(): void {
		$adapter = $this->adapter();

		self::assertSame(
			'https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fconduction.nl%2Fa%20b',
			$adapter->composerUrl($this->post('https://conduction.nl/a b'))
		);
		self::assertSame('https://www.facebook.com/', $adapter->composerUrl($this->post('')));
	}//end testComposerUrl()
}//end class
