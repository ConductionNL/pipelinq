<?php

/**
 * Coverage tests for LogiusConnector: mailbox check, webhook header, payload shape guards.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LogiusConnector;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * LogiusConnector paths not reached by the existing tests.
 */
#[CoversClass(\OCA\Pipelinq\Service\LogiusConnector::class)]
#[UsesClass(\OCA\Pipelinq\Service\LogiusOutboundValidator::class)]
class LogiusConnectorCoverageTest extends TestCase {

	/**
	 * HTTP client mock.
	 *
	 * @var IClient&MockObject
	 */
	private IClient $client;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the connector with credentials configured.
	 *
	 * @param array<string, string> $config App config.
	 *
	 * @return LogiusConnector
	 */
	private function connector(array $config = []): LogiusConnector {
		$config = array_merge(
			[
				LogiusConnector::CONFIG_CLIENT_ID => 'id',
				LogiusConnector::CONFIG_CLIENT_SECRET => 'secret',
				LogiusConnector::CONFIG_BASE_URL => 'https://logius.test/v1/',
			],
			$config
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$this->client = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new LogiusConnector($clientService, $appConfig, $this->logger);
	}//end connector()

	/**
	 * A response with the given body.
	 *
	 * @param string $body Body.
	 *
	 * @return IResponse
	 */
	private function response(string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	/**
	 * The mailbox check posts the BSN with a bearer token and reads `available`.
	 *
	 * @return void
	 */
	public function testCheckMailboxExists(): void {
		$connector = $this->connector();
		$calls = [];
		$this->client->method('post')->willReturnCallback(
			function (string $url, array $options) use (&$calls): IResponse {
				$calls[] = [$url, $options];
				if (str_ends_with($url, '/oauth/token') === true) {
					return $this->response('{"access_token":"tok","expires_in":3600}');
				}

				return $this->response(count($calls) === 2 ? '{"available":true}' : '');
			}
		);

		$this->assertTrue($connector->checkMailboxExists(bsn: '999993653'));
		$this->assertSame('https://logius.test/v1/mailbox/check', $calls[1][0]);
		$this->assertSame('Bearer tok', $calls[1][1]['headers']['Authorization']);
		$this->assertSame('{"bsn":"999993653"}', $calls[1][1]['body']);

		// Token is cached; an empty body means "not available".
		$this->assertFalse($connector->checkMailboxExists(bsn: '999993653'));
		$this->assertCount(3, $calls);
	}//end testCheckMailboxExists()

	/**
	 * A transport failure is logged and rethrown; invalid JSON is rejected.
	 *
	 * @return void
	 */
	public function testCheckMailboxFailures(): void {
		$connector = $this->connector();
		$this->client->method('post')->willReturnCallback(
			function (string $url): IResponse {
				if (str_ends_with($url, '/oauth/token') === true) {
					return $this->response('{"access_token":"tok"}');
				}

				throw new RuntimeException('timeout');
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('Logius mailbox-check failed.', ['exception' => 'timeout']);

		try {
			$connector->checkMailboxExists(bsn: '1');
			$this->fail('expected exception');
		} catch (RuntimeException $e) {
			$this->assertSame('Logius mailbox-check failed: timeout', $e->getMessage());
			$this->assertSame('timeout', $e->getPrevious()?->getMessage());
		}

		$connector = $this->connector();
		$this->client->method('post')->willReturnCallback(
			fn (string $url): IResponse => str_ends_with($url, '/oauth/token') === true
				? $this->response('{"access_token":"tok"}')
				: $this->response('not json')
		);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Logius response is not valid JSON: Syntax error');
		$connector->checkMailboxExists(bsn: '1');
	}//end testCheckMailboxFailures()

	/**
	 * A JSON scalar body is not a valid response either.
	 *
	 * @return void
	 */
	public function testScalarJsonIsRejected(): void {
		$connector = $this->connector();
		$this->client->method('post')->willReturn($this->response('42'));
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Logius response is not valid JSON');
		$connector->authenticate();
	}//end testScalarJsonIsRejected()

	/**
	 * A webhook without a signature header is refused even with a secret configured.
	 *
	 * @return void
	 */
	public function testWebhookWithoutSignatureHeader(): void {
		$connector = $this->connector(config: [LogiusConnector::CONFIG_WEBHOOK_SECRET => 's3cret']);
		$request = $this->createMock(IRequest::class);
		$request->expects($this->once())->method('getHeader')->with('X-Logius-Signature')->willReturn('');
		$this->assertFalse($connector->handleWebhookSignature(request: $request, rawBody: '{}'));
	}//end testWebhookWithoutSignatureHeader()

	/**
	 * Attachments must be an array of arrays.
	 *
	 * @return void
	 */
	public function testAttachmentShapeGuards(): void {
		$connector = $this->connector();
		$base = ['subject' => 'Onderwerp', 'body' => '<p>Hallo</p>'];

		try {
			$connector->validateOutboundPayload(message: $base + ['attachments' => 'file.pdf']);
			$this->fail('expected exception');
		} catch (RuntimeException $e) {
			$this->assertSame('attachments must be an array.', $e->getMessage());
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('attachment entries must be arrays.');
		$connector->validateOutboundPayload(message: $base + ['attachments' => ['file.pdf']]);
	}//end testAttachmentShapeGuards()
}//end class
