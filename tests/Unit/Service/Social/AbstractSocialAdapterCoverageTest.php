<?php

/**
 * Coverage tests for AbstractSocialAdapter — the defaults a network inherits
 * and the container guard.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-each-networks-request-is-shaped-as-that-network-documents-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use LogicException;
use OCA\Pipelinq\Service\Social\AbstractSocialAdapter;
use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialPublishOutcome;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for AbstractSocialAdapter.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\AbstractSocialAdapter::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialGatewayResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishOutcome::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
class AbstractSocialAdapterCoverageTest extends TestCase {

	/**
	 * A minimal one-step network.
	 *
	 * @param SocialBrokerGateway $gateway The gateway.
	 *
	 * @return AbstractSocialAdapter
	 */
	private static function adapter(SocialBrokerGateway $gateway): AbstractSocialAdapter {
		return new class($gateway) extends AbstractSocialAdapter {
			/**
			 * @return string
			 */
			public function network(): string {
				return 'plain';
			}

			/**
			 * @return string
			 */
			public function brokerProvider(): string {
				return 'plain-broker';
			}

			/**
			 * @return int
			 */
			public function bodyLimit(): int {
				return 100;
			}

			/**
			 * @param SocialPublishRequest $request The post.
			 *
			 * @return SocialAdapterCall
			 */
			public function publishCall(SocialPublishRequest $request): SocialAdapterCall {
				return new SocialAdapterCall(method: 'POST', path: '/post', payload: ['text' => $request->body]);
			}

			/**
			 * @param SocialPublishRequest $request The post.
			 *
			 * @return string
			 */
			public function composerUrl(SocialPublishRequest $request): string {
				return 'https://plain.example/';
			}

			/**
			 * Expose the two-step publish.
			 *
			 * @param SocialPublishRequest $request The post.
			 *
			 * @return SocialPublishOutcome
			 */
			public function viaContainer(SocialPublishRequest $request): SocialPublishOutcome {
				return $this->publishContainer(request: $request, noContainerReason: 'no container');
			}
		};
	}//end adapter()

	/**
	 * A gateway that is ready and answers every request with the given body.
	 *
	 * @param array<string, mixed> $body The answer body.
	 *
	 * @return SocialBrokerGateway&MockObject
	 */
	private function gateway(array $body): SocialBrokerGateway&MockObject {
		$gateway = $this->createMock(SocialBrokerGateway::class);
		$gateway->method('readiness')->willReturn(['state' => SocialBrokerGateway::READY, 'reason' => '']);
		$gateway->method('request')->willReturn(SocialGatewayResult::succeeded(200, $body));
		return $gateway;
	}//end gateway()

	/**
	 * The defaults: one image, no metrics, no followers.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$adapter = self::adapter($this->createMock(SocialBrokerGateway::class));

		$this->assertSame(1, $adapter->maxMedia());
		$this->assertSame(0.0, $adapter->costPerPost());
		$this->assertSame(0.0, $adapter->costPerRead());
		$this->assertNull($adapter->metricsCall('x', []));
		$this->assertSame(AbstractSocialAdapter::noMetrics(), $adapter->normaliseMetrics(['views' => 9], 'x'));
		$this->assertNull($adapter->followersCall(['externalAccountId' => 'a']));
		$this->assertSame(0, $adapter->readFollowers(['followers' => 5]));
	}//end testDefaults()

	/**
	 * Data provider: answer bodies and the address the base reads from them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function urlProvider(): array {
		return [
			'url first' => [['id' => '1', 'url' => 'https://a', 'permalink' => 'https://b'], 'https://a'],
			'empty url falls to permalink' => [['id' => '1', 'url' => '', 'permalink' => 'https://b'], 'https://b'],
			'non-string skipped, uri' => [['id' => '1', 'permalink' => 5, 'uri' => 'at://c'], 'at://c'],
			'none' => [['id' => '1'], ''],
		];
	}//end urlProvider()

	/**
	 * A one-step publish reads the id and the first non-empty address field.
	 *
	 * @param array<string, mixed> $body The answer.
	 * @param string $url The expected address.
	 *
	 * @return void
	 */
	#[DataProvider('urlProvider')]
	public function testPublishReadsAddress(array $body, string $url): void {
		$outcome = self::adapter($this->gateway($body))->publish(new SocialPublishRequest(network: 'plain', body: 'hi'));

		$this->assertTrue($outcome->accepted);
		$this->assertSame('1', $outcome->externalId);
		$this->assertSame($url, $outcome->url);
	}//end testPublishReadsAddress()

	/**
	 * A network that does not publish through a container cannot be asked to.
	 *
	 * @return void
	 */
	public function testPublishContainerOnOneStepNetworkIsALogicError(): void {
		$adapter = self::adapter($this->gateway(['id' => 'c-1']));

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('plain publishes in one step and has no container to publish.');
		$adapter->viaContainer(new SocialPublishRequest(network: 'plain', body: 'hi'));
	}//end testPublishContainerOnOneStepNetworkIsALogicError()
}//end class
