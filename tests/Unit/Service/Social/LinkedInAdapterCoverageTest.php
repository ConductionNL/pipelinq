<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\LinkedInAdapter;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for LinkedInAdapter: published id/url reading, the URN
 * passthrough, the metrics/followers guards and the composer fallback.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\LinkedInAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\AbstractSocialAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialBrokerGateway::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialGatewayResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishOutcome::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
class LinkedInAdapterCoverageTest extends TestCase {

	/**
	 * An adapter over a ready gateway that answers one scripted body.
	 *
	 * @param array<string, mixed> $body The broker's answer body.
	 *
	 * @return LinkedInAdapter
	 */
	private function adapter(array $body = []): LinkedInAdapter {
		$gateway = new class($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class), $body) extends SocialBrokerGateway {
			/**
			 * @param array<string, mixed> $body
			 */
			public function __construct(ContainerInterface $container, LoggerInterface $logger, private array $body) {
				parent::__construct(container: $container, logger: $logger);
			}

			public function readiness(string $brokerProvider): array {
				return ['state' => SocialBrokerGateway::READY, 'reason' => ''];
			}

			public function request(
				string $credentialRef,
				string $method,
				string $path,
				array $headers = [],
				?string $body = null,
				?string $actingUserId = null,
			): SocialGatewayResult {
				return SocialGatewayResult::succeeded(status: 201, body: $this->body);
			}
		};

		return new LinkedInAdapter($gateway);
	}//end adapter()

	private function request(string $link = '', string $account = 'acct-1'): SocialPublishRequest {
		return new SocialPublishRequest(network: 'linkedin', body: 'Hallo', link: $link, externalAccountId: $account);
	}//end request()

	public function testBodyLimitIsLinkedInsCommentaryLimit(): void {
		$this->assertSame(3000, $this->adapter()->bodyLimit());
	}//end testBodyLimitIsLinkedInsCommentaryLimit()

	public function testAuthorUrnPassesAFullUrnThrough(): void {
		$this->assertSame('urn:li:organization:9', $this->adapter()->authorUrn($this->request(account: ' urn:li:organization:9 ')));
	}//end testAuthorUrnPassesAFullUrnThrough()

	public function testPublishReadsThePostUrnIntoIdAndFeedUrl(): void {
		$outcome = $this->adapter(['id' => '', 'urn' => 'urn:li:share:7'])->publish($this->request());

		$this->assertTrue($outcome->accepted);
		$this->assertSame('urn:li:share:7', $outcome->externalId);
		$this->assertSame('https://www.linkedin.com/feed/update/urn%3Ali%3Ashare%3A7/', $outcome->url);
	}//end testPublishReadsThePostUrnIntoIdAndFeedUrl()

	public function testPublishWithoutAnIdLeavesIdAndUrlEmpty(): void {
		$outcome = $this->adapter(['id' => 42])->publish($this->request());

		$this->assertTrue($outcome->accepted);
		$this->assertSame('', $outcome->externalId);
		$this->assertSame('', $outcome->url);
	}//end testPublishWithoutAnIdLeavesIdAndUrlEmpty()

	public function testMetricsCallNeedsAnId(): void {
		$this->assertNull($this->adapter()->metricsCall('  ', []));
	}//end testMetricsCallNeedsAnId()

	public function testFollowersCallIsOnlyForOrganisations(): void {
		$this->assertNull($this->adapter()->followersCall(['externalAccountId' => 'p-1', 'kind' => 'person']));
		$this->assertNull($this->adapter()->followersCall(['externalAccountId' => ' ', 'kind' => 'organisation']));
	}//end testFollowersCallIsOnlyForOrganisations()

	public function testComposerUrlSharesTheLinkOrOpensTheFeed(): void {
		$this->assertSame(
			'https://www.linkedin.com/sharing/share-offsite/?url=https%3A%2F%2Fconduction.nl%2Fx',
			$this->adapter()->composerUrl($this->request(link: 'https://conduction.nl/x'))
		);
		$this->assertSame('https://www.linkedin.com/feed/?shareActive=true', $this->adapter()->composerUrl($this->request()));
	}//end testComposerUrlSharesTheLinkOrOpensTheFeed()
}//end class
