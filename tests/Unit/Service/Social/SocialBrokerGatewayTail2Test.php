<?php

/**
 * Tail tests for SocialBrokerGateway.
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
 *
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayRequest;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A broker answer in a shape this version does not know is a retryable
 * failure, not a success.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\SocialBrokerGateway::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialGatewayResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\BrokeredCall::class)]
class SocialBrokerGatewayTail2Test extends TestCase {

	/**
	 * A non-array broker answer is reported as unavailable.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotAnArrayIsUnavailable(): void {
		$broker = new class {
			/**
			 * Answer in an unknown shape.
			 *
			 * @param mixed ...$args The call.
			 *
			 * @return string
			 */
			public function request(mixed ...$args): string {
				return 'HTTP/1.1 200 OK';
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(SocialBrokerGateway::BROKER_CLASS)->willReturn($broker);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$result = (new SocialBrokerGateway($container, $logger))->request(request: new SocialGatewayRequest(credentialRef: 'cred-1', method: 'post', path: '/statuses'));

		$this->assertFalse($result->accepted);
		$this->assertSame(SocialGatewayResult::UNAVAILABLE, $result->failureCode);
		$this->assertSame('The credential broker answered in a shape this version does not understand.', $result->failureReason);
		$this->assertSame(0, $result->status);
	}//end testAnAnswerThatIsNotAnArrayIsUnavailable()

	/**
	 * Any other exception from the broker is a retryable "could not be
	 * reached", logged with its type and never its message.
	 *
	 * @return void
	 */
	public function testAnUnknownBrokerExceptionIsRetryable(): void {
		$broker = new class {
			/**
			 * Fail like a network outage.
			 *
			 * @param mixed ...$args The call.
			 *
			 * @return array<string, mixed>
			 */
			public function request(mixed ...$args): array {
				throw new \RuntimeException('connect timeout secret-token-123');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($broker);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'SocialBrokerGateway: the brokered call failed',
			['method' => 'GET', 'path' => '/me', 'type' => \RuntimeException::class]
		);

		$result = (new SocialBrokerGateway($container, $logger))->request(request: new SocialGatewayRequest(credentialRef: 'cred-1', method: 'get', path: '/me'));

		$this->assertFalse($result->accepted);
		$this->assertSame(SocialGatewayResult::UNAVAILABLE, $result->failureCode);
		$this->assertSame('The network could not be reached. This can be tried again.', $result->failureReason);
		$this->assertTrue($result->isRetryable());
	}//end testAnUnknownBrokerExceptionIsRetryable()
}//end class
