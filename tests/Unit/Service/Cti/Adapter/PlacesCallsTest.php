<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\OriginateEndpoint;
use OCA\Pipelinq\Service\Cti\Adapter\PlacesCalls;
use OCA\Pipelinq\Service\Cti\Result\CtiCallResult;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Placing a call through a CTI platform's HTTP API, reported under the adapter's own platform name.
 */
#[CoversClass(\OCA\Pipelinq\Service\Cti\Adapter\PlacesCalls::class)]
#[UsesClass(\OCA\Pipelinq\Service\Cti\Adapter\CallOriginator::class)]
#[UsesClass(\OCA\Pipelinq\Service\Cti\Adapter\CtiPlatform::class)]
#[UsesClass(\OCA\Pipelinq\Service\Cti\Adapter\OriginateEndpoint::class)]
#[UsesClass(\OCA\Pipelinq\Service\Cti\Adapter\OriginateRequest::class)]
#[UsesClass(\OCA\Pipelinq\Service\Cti\Result\CtiCallResult::class)]
class PlacesCallsTest extends TestCase {
	private function host(IClientService $clientService, ?LoggerInterface $logger = null): object {
		return new class($clientService, $logger ?? $this->createMock(originalClassName: LoggerInterface::class)) {
			use PlacesCalls;

			private const LABEL = 'Acme PBX';

			public function __construct(private IClientService $clientService, private LoggerInterface $logger) {
			}

			public function call(OriginateEndpoint $endpoint, array $options): CtiCallResult {
				return $this->originate(endpoint: $endpoint, options: $options);
			}

			private function getPlatform(): string {
				return 'acme';
			}
		};
	}

	private function clientReplying(string $body): IClientService {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(originalClassName: IClient::class);
		$client->expects($this->once())->method('post')->with('https://pbx.example/originate', ['timeout' => 5])->willReturn($response);
		$service = $this->createMock(originalClassName: IClientService::class);
		$service->method('newClient')->willReturn($client);
		return $service;
	}

	public function testAPlacedCallCarriesTheCallIdAndThePlatformName(): void {
		$endpoint = new OriginateEndpoint(url: 'https://pbx.example/originate', callIdKeys: ['uuid', 'id']);

		$result = $this->host(clientService: $this->clientReplying(body: '{"id":"call-7"}'))->call(endpoint: $endpoint, options: ['timeout' => 5]);

		$this->assertTrue($result->success);
		$this->assertSame('call-7', $result->externalCallId);
		$this->assertSame('acme', $result->platform);
	}

	public function testTheFirstCallIdKeyThatIsSetWins(): void {
		$endpoint = new OriginateEndpoint(url: 'https://pbx.example/originate', callIdKeys: ['uuid', 'id']);

		$result = $this->host(clientService: $this->clientReplying(body: '{"id":"b","uuid":"a"}'))->call(endpoint: $endpoint, options: ['timeout' => 5]);

		$this->assertSame('a', $result->externalCallId);
	}

	public function testAReplyWithoutACallIdStillPlacesTheCall(): void {
		$endpoint = new OriginateEndpoint(url: 'https://pbx.example/originate', callIdKeys: ['uuid']);

		$result = $this->host(clientService: $this->clientReplying(body: 'not json'))->call(endpoint: $endpoint, options: ['timeout' => 5]);

		$this->assertTrue($result->success);
		$this->assertNull($result->externalCallId);
	}

	public function testAFailedRequestIsLoggedAndRefusedUnderTheLabel(): void {
		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('post')->willThrowException(new RuntimeException('connection refused'));
		$service = $this->createMock(originalClassName: IClientService::class);
		$service->method('newClient')->willReturn($client);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Acme PBX originate failed', ['exception' => 'connection refused']);

		$result = $this->host(clientService: $service, logger: $logger)
			->call(endpoint: new OriginateEndpoint(url: 'https://pbx.example/originate', callIdKeys: ['id']), options: []);

		$this->assertFalse($result->success);
		$this->assertSame('Acme PBX originate failed: connection refused', $result->error);
		$this->assertSame('acme', $result->platform);
	}
}
