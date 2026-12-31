<?php

/**
 * Coverage tests for WebChatFrame: the chat window's channel lookup and its
 * frame-ancestors Content-Security-Policy.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebChat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use OCA\Pipelinq\Service\WebChat\WebChatFrame;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the web chat frame helper.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatFrame::class)]
class WebChatFrameCoverageTest extends TestCase {

	/** @var WebChatStore&MockObject */
	private WebChatStore $store;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private WebChatFrame $frame;

	protected function setUp(): void {
		$this->store  = $this->createMock(WebChatStore::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->frame  = new WebChatFrame($this->store, $this->logger);
	}

	/**
	 * The frame-ancestors directive of a policy.
	 *
	 * @param ContentSecurityPolicy $csp The policy.
	 *
	 * @return string
	 */
	private function frameAncestors(ContentSecurityPolicy $csp): string {
		preg_match('/frame-ancestors ([^;]*)/', $csp->buildPolicy(), $m);
		return ($m[1] ?? '');
	}

	public function testChannelReturnsTheActiveChannel(): void {
		$this->store->expects($this->once())->method('activeChannel')->with('tok')->willReturn(['id' => 'c1']);
		$this->assertSame(['id' => 'c1'], $this->frame->channel('tok'));
	}

	public function testChannelLogsAndReturnsNullWhenTheStoreFails(): void {
		$this->store->method('activeChannel')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with(
			'Pipelinq web chat: the window could not read its channel',
			['exception' => 'db down']
		);

		$this->assertNull($this->frame->channel('tok'));
	}

	public function testFramingOriginsKeepsOnlyNormalisedHttpOrigins(): void {
		$this->assertSame([], WebChatFrame::framingOrigins('https://a.nl'));
		$this->assertSame(
			['https://shop.example.nl', 'http://localhost:8080'],
			WebChatFrame::framingOrigins(
				[
					' HTTPS://Shop.Example.nl/ ',
					'https://shop.example.nl',
					42,
					'http://localhost:8080',
					'javascript:alert(1)',
					'https://evil.nl/path',
					'*',
				]
			)
		);
	}

	public function testPolicyWithoutAChannelAllowsNoFramingAncestor(): void {
		$this->assertSame("'none'", $this->frameAncestors($this->frame->policy(null)));
	}

	public function testPolicyAllowsTheChannelsOrigins(): void {
		$csp = $this->frame->policy(['allowedOrigins' => ['https://shop.example.nl/', 'ftp://nope.nl']]);
		$ancestors = $this->frameAncestors($csp);

		$this->assertStringContainsString('https://shop.example.nl', $ancestors);
		$this->assertStringNotContainsString('ftp://', $ancestors);
		$this->assertStringNotContainsString("'self'", $ancestors);
	}

	public function testPolicyForAChannelWithoutOriginsAllowsNone(): void {
		$this->assertSame("'none'", $this->frameAncestors($this->frame->policy(['allowedOrigins' => 'not-a-list'])));
	}
}
