<?php

/**
 * Coverage tests for InstagramBusinessAdapter's small answers.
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

use OCA\Pipelinq\Service\Social\InstagramBusinessAdapter;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Messaging platform, caption limit, insights call, composer and the unconfigured refusal.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\InstagramBusinessAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\FacebookPageAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\AbstractSocialAdapter::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Social\Support\PostMetricsCall::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Social\ReadsMetaConversations::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishOutcome::class)]
class InstagramBusinessAdapterCoverageTest extends TestCase {

	/**
	 * The adapter over a gateway in the given readiness state.
	 *
	 * @param string $state The broker readiness state.
	 *
	 * @return InstagramBusinessAdapter
	 */
	private function adapter(string $state='ready'): InstagramBusinessAdapter {
		$gateway = $this->createMock(type: SocialBrokerGateway::class);
		$gateway->method('readiness')->willReturn(['state' => $state, 'reason' => 'No broker for meta-graph.']);
		$gateway->expects($this->never())->method('request');

		return new InstagramBusinessAdapter($gateway);
	}//end adapter()

	/**
	 * A post request.
	 *
	 * @return SocialPublishRequest
	 */
	private function post(): SocialPublishRequest {
		return new SocialPublishRequest(
			network: 'instagram',
			body: 'Nieuws',
			link: 'https://conduction.nl/x',
			credentialRef: '00000000-0000-0000-0000-000000000000',
			externalAccountId: 'ig-1',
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

		self::assertSame('instagram', $adapter->messagingPlatform());
		self::assertSame(2200, $adapter->bodyLimit());
		self::assertSame('https://www.instagram.com/', $adapter->composerUrl($this->post()));
	}//end testFixedAnswers()

	/**
	 * Insights are asked for the four media metrics; without an id nothing is asked.
	 *
	 * @return void
	 */
	public function testMetricsCall(): void {
		$call = $this->adapter()->metricsCall('m-9', []);

		self::assertNotNull($call);
		self::assertSame('GET', $call->method);
		self::assertSame('/' . InstagramBusinessAdapter::GRAPH_VERSION . '/m-9/insights?metric=views,likes,comments,shares', $call->path);
		self::assertNull($this->adapter()->metricsCall('', []));
	}//end testMetricsCall()

	/**
	 * Without a configured broker publishing is refused before any call.
	 *
	 * @return void
	 */
	public function testPublishRefusedWhenBrokerNotConfigured(): void {
		$outcome = $this->adapter(SocialBrokerGateway::NOT_CONFIGURED)->publish($this->post());

		self::assertFalse($outcome->accepted);
		self::assertSame(SocialGatewayResult::NOT_CONFIGURED, $outcome->failureCode);
		self::assertSame('No broker for meta-graph.', $outcome->failureReason);
	}//end testPublishRefusedWhenBrokerNotConfigured()
}//end class
