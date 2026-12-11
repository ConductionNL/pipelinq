<?php

/**
 * Unit tests for KvkApiClient.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CompanyRegistryLeaf;
use OCA\Pipelinq\Service\KvkApiClient;
use OCA\Pipelinq\Service\KvkResultMapper;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for KvkApiClient.
 */
class KvkApiClientTest extends TestCase {
	/**
	 * Build an IAppConfig mock that echoes the supplied default string value.
	 *
	 * @param string|null $apiBaseOverride Optional value to return for kvk.api_base_url.
	 *
	 * @return IAppConfig The configured mock.
	 */
	private function appConfigMock(?string $apiBaseOverride = null): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($apiBaseOverride): string {
				if ($key === 'kvk.api_base_url' && $apiBaseOverride !== null) {
					return $apiBaseOverride;
				}

				return $default;
			}
		);

		return $appConfig;
	}//end appConfigMock()

	/**
	 * An IURLGenerator mock that echoes the path as the absolute URL, so the
	 * OR-leaf URL contains `integrations/kvk` for the get-callback to detect.
	 *
	 * @return IURLGenerator The configured mock.
	 */
	/**
	 * OpenRegister's KvK leaf answering every search and company lookup with these rows.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The rows, or null for a source that is not usable.
	 *
	 * @return CompanyRegistryLeaf
	 */
	private function leaf(?array $rows = null): CompanyRegistryLeaf {
		$leaf = $this->createMock(originalClassName: CompanyRegistryLeaf::class);
		$leaf->method('kvkSearch')->willReturn($rows);
		$leaf->method('kvkCompany')->willReturn($rows);
		return $leaf;
	}//end leaf()

	/**
	 * Build a get-callback that forces the OR-first leg to fall back (so the
	 * legacy direct path runs and its URL is captured), routing the legacy
	 * call to the supplied response and recording its URL by reference.
	 *
	 * @param IResponse $response The legacy-path response to return.
	 * @param string|null $capturedUrl Captured legacy URL (by reference).
	 *
	 * @return callable
	 */
	private function legacyOnlyGetCallback(IResponse $response, ?string &$capturedUrl): callable {
		return static function (string $uri, array $options = []) use (&$capturedUrl, $response): IResponse {
			if (str_contains($uri, 'integrations/kvk') === true) {
				// OR leaf not usable in this test — force fallback to legacy.
				throw new \RuntimeException('OR source unavailable (503)');
			}

			$capturedUrl = $uri;
			return $response;
		};
	}//end legacyOnlyGetCallback()

	/**
	 * Without an API key the OpenRegister KvK source still answers: it holds
	 * its own credentials (or is the mock on a demo instance). Only the direct
	 * KvK path needs the key, so that path is skipped and nothing is called.
	 *
	 * @return void
	 */
	public function testSearchWithoutApiKeyUsesOpenRegisterAndSkipsTheDirectPath(): void {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->expects($this->never())->method('newClient');

		$leaf = $this->leaf(rows: [['kvkNummer' => '69599084', 'naam' => 'Conduction B.V.', 'type' => 'hoofdvestiging']]);
		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new KvkResultMapper(),
			leaf: $leaf
		);
		$results = $client->search('', ['sbiCodes' => ['56', '47']]);

		$this->assertCount(1, $results);
		$this->assertSame('69599084', $results[0]['kvkNumber']);
	}//end testSearchWithoutApiKeyUsesOpenRegisterAndSkipsTheDirectPath()

	/**
	 * Without an API key and without the OpenRegister source, nothing is found
	 * and the direct KvK path is not called.
	 *
	 * @return void
	 */
	public function testSearchWithoutApiKeyAndWithoutOpenRegisterIsEmpty(): void {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->expects($this->never())->method('newClient');

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new KvkResultMapper(),
			leaf: $this->leaf()
		);

		$this->assertSame([], $client->search('', ['sbiCodes' => ['62']]));
	}//end testSearchWithoutApiKeyAndWithoutOpenRegisterIsEmpty()

	/**
	 * Test search returns empty for empty SBI codes.
	 *
	 * @return void
	 */
	public function testSearchReturnsEmptyForNoSbiCodes(): void {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resultMapper = new KvkResultMapper();

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $logger,
			resultMapper: $resultMapper,
			leaf: $this->leaf()
		);

		$this->assertSame([], $client->search('api-key', ['sbiCodes' => []]));
	}//end testSearchReturnsEmptyForNoSbiCodes()

	/**
	 * The SBI code must be forwarded as `sbiHoofdActiviteit` in the constructed URL.
	 *
	 * This covers C-W7-02: previously fetchResults() ignored the $sbiCode parameter,
	 * making ICP/SBI filtering completely inert.
	 *
	 * @return void
	 */
	public function testSearchForwardsSbiCodeInRequestUrl(): void {
		$capturedUrl = null;

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('{"resultaten": []}');

		$httpClient = $this->createMock(IClient::class);
		$httpClient->method('get')
			->willReturnCallback($this->legacyOnlyGetCallback($response, $capturedUrl));

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($httpClient);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resultMapper = new KvkResultMapper();

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $logger,
			resultMapper: $resultMapper,
			leaf: $this->leaf()
		);
		$client->search('test-api-key', ['sbiCodes' => ['6201']]);

		$this->assertNotNull($capturedUrl, 'HTTP request was never made');
		$this->assertStringContainsString(
			'sbiHoofdActiviteit=6201',
			(string)$capturedUrl,
			'SBI code must be forwarded as sbiHoofdActiviteit query parameter'
		);
		$this->assertStringContainsString(
			'https://api.kvk.nl/api/v1/zoeken',
			(string)$capturedUrl,
			'Default KVK base URL must be used when unconfigured (behavior-preserving)'
		);
	}//end testSearchForwardsSbiCodeInRequestUrl()

	/**
	 * An admin-configured KVK base URL must replace the default host in the request URL.
	 *
	 * @return void
	 */
	public function testSearchUsesConfiguredApiBaseUrl(): void {
		$capturedUrl = null;

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('{"resultaten": []}');

		$httpClient = $this->createMock(IClient::class);
		$httpClient->method('get')
			->willReturnCallback($this->legacyOnlyGetCallback($response, $capturedUrl));

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($httpClient);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resultMapper = new KvkResultMapper();

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(apiBaseOverride: 'https://api.kvk.example/api/v2/'),
			logger: $logger,
			resultMapper: $resultMapper,
			leaf: $this->leaf()
		);
		$client->search('test-api-key', ['sbiCodes' => ['6201']]);

		$this->assertNotNull($capturedUrl, 'HTTP request was never made');
		$this->assertStringContainsString(
			'https://api.kvk.example/api/v2/zoeken',
			(string)$capturedUrl,
			'Configured base URL must be used and trailing slash normalised'
		);
		$this->assertStringNotContainsString(
			'api.kvk.nl',
			(string)$capturedUrl,
			'Default host must not leak when an override is configured'
		);
	}//end testSearchUsesConfiguredApiBaseUrl()

	/**
	 * OR-first: when the OpenRegister KvK leaf returns 200 with raw rows, the
	 * client maps them through KvkResultMapper (identical to the legacy path)
	 * and never touches the direct KvK endpoint.
	 *
	 * @return void
	 */
	public function testSearchUsesOpenRegisterLeafWhenAvailable(): void {
		$rawRow = [
			'kvkNummer' => '12345678',
			'eersteHandelsnaam' => 'Acme BV',
			'type' => 'hoofdvestiging',
		];

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->expects($this->never())->method('newClient');

		$leaf = $this->createMock(originalClassName: CompanyRegistryLeaf::class);
		$leaf->expects($this->once())
			->method('kvkSearch')
			->with('', 50, 1, ['sbiHoofdActiviteit' => '6201', 'type' => 'hoofdvestiging'])
			->willReturn([$rawRow]);

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new KvkResultMapper(),
			leaf: $leaf
		);

		$results = $client->search('test-api-key', ['sbiCodes' => ['6201']]);

		$this->assertCount(1, $results);
		$this->assertSame('12345678', $results[0]['kvkNumber']);
		$this->assertSame('Acme BV', $results[0]['tradeName']);
	}//end testSearchUsesOpenRegisterLeafWhenAvailable()

	/**
	 * OR-first safe-partial: when the OR leaf is unavailable (503 / absent),
	 * the client falls back to the legacy direct path and still maps results,
	 * so configured envs keep working.
	 *
	 * @return void
	 */
	public function testSearchFallsBackToLegacyWhenLeafUnavailable(): void {
		$legacyUrl = null;

		$rawRow = ['kvkNummer' => '87654321', 'name' => 'Beta NV'];
		$legacyResponse = $this->createMock(IResponse::class);
		$legacyResponse->method('getBody')->willReturn(json_encode(['resultaten' => [$rawRow]]));

		$httpClient = $this->createMock(IClient::class);
		$httpClient->method('get')->willReturnCallback(
			static function (string $uri, array $options = []) use (&$legacyUrl, $legacyResponse): IResponse {
				if (str_contains($uri, 'integrations/kvk') === true) {
					throw new \RuntimeException('OR source unavailable (503)');
				}

				$legacyUrl = $uri;
				return $legacyResponse;
			}
		);

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($httpClient);

		$client = new KvkApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new KvkResultMapper(),
			leaf: $this->leaf()
		);

		$results = $client->search('test-api-key', ['sbiCodes' => ['6201']]);

		$this->assertNotNull($legacyUrl, 'legacy KvK endpoint must be called on OR fallback');
		$this->assertStringContainsString('/zoeken', (string)$legacyUrl);
		$this->assertCount(1, $results);
		$this->assertSame('87654321', $results[0]['kvkNumber']);
	}//end testSearchFallsBackToLegacyWhenLeafUnavailable()
}//end class
