<?php

/**
 * Unit tests for OpenCorporatesApiClient.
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
use OCA\Pipelinq\Service\OpenCorporatesApiClient;
use OCA\Pipelinq\Service\OpenCorporatesResultMapper;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for OpenCorporatesApiClient.
 */
class OpenCorporatesApiClientTest extends TestCase {
	/**
	 * Build an IAppConfig mock that echoes the supplied default string value.
	 *
	 * @return IAppConfig The configured mock.
	 */
	private function appConfigMock(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		return $appConfig;
	}//end appConfigMock()

	/**
	 * An IURLGenerator mock that echoes the path as the absolute URL.
	 *
	 * @return IURLGenerator The configured mock.
	 */
	/**
	 * OpenRegister's OpenCorporates leaf answering every search with these rows.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The rows, or null for a source that is not usable.
	 *
	 * @return CompanyRegistryLeaf
	 */
	private function leaf(?array $rows = null): CompanyRegistryLeaf {
		$leaf = $this->createMock(originalClassName: CompanyRegistryLeaf::class);
		$leaf->method('openCorporatesSearch')->willReturn($rows);
		return $leaf;
	}//end leaf()

	/**
	 * Test search returns empty for empty keywords.
	 *
	 * @return void
	 */
	public function testSearchReturnsEmptyForNoKeywords(): void {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resultMapper = new OpenCorporatesResultMapper();

		$client = new OpenCorporatesApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $logger,
			resultMapper: $resultMapper,
			leaf: $this->leaf()
		);

		$this->assertSame([], $client->search(['keywords' => []]));
	}//end testSearchReturnsEmptyForNoKeywords()

	/**
	 * Test search returns empty with no keywords key.
	 *
	 * @return void
	 */
	public function testSearchReturnsEmptyWithoutKeywordsKey(): void {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$resultMapper = new OpenCorporatesResultMapper();

		$client = new OpenCorporatesApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $logger,
			resultMapper: $resultMapper,
			leaf: $this->leaf()
		);

		$this->assertSame([], $client->search([]));
	}//end testSearchReturnsEmptyWithoutKeywordsKey()

	/**
	 * OR-first: when the OpenRegister OpenCorporates leaf returns 200 with raw
	 * company objects, the client maps them through OpenCorporatesResultMapper
	 * (identical to the legacy path) and never touches the direct endpoint.
	 *
	 * @return void
	 */
	public function testSearchUsesOpenRegisterLeafWhenAvailable(): void {
		$company = ['company_number' => '12345678', 'name' => 'Acme BV', 'jurisdiction_code' => 'nl'];

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->expects($this->never())->method('newClient');

		$leaf = $this->createMock(originalClassName: CompanyRegistryLeaf::class);
		$leaf->expects($this->once())
			->method('openCorporatesSearch')
			->with('acme', 'nl', 30, 1)
			->willReturn([$company]);

		$client = new OpenCorporatesApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new OpenCorporatesResultMapper(),
			leaf: $leaf
		);

		$results = $client->search(['keywords' => ['acme']]);

		$this->assertCount(1, $results);
		$this->assertSame('12345678', $results[0]['kvkNumber']);
		$this->assertSame('Acme BV', $results[0]['tradeName']);
	}//end testSearchUsesOpenRegisterLeafWhenAvailable()

	/**
	 * OR-first safe-partial: when the OR leaf is unavailable (503 / absent),
	 * the client falls back to the legacy direct path and still maps results.
	 *
	 * @return void
	 */
	public function testSearchFallsBackToLegacyWhenLeafUnavailable(): void {
		$legacyUrl = null;

		$company = ['company_number' => '87654321', 'name' => 'Beta NV'];
		$legacyResponse = $this->createMock(IResponse::class);
		$legacyResponse->method('getBody')->willReturn(
			json_encode(['results' => ['companies' => [['company' => $company]]]])
		);

		$httpClient = $this->createMock(IClient::class);
		$httpClient->method('get')->willReturnCallback(
			static function (string $uri, array $options = []) use (&$legacyUrl, $legacyResponse): IResponse {
				if (str_contains($uri, 'integrations/opencorporates') === true) {
					throw new \RuntimeException('OR source unavailable (503)');
				}

				$legacyUrl = $uri;
				return $legacyResponse;
			}
		);

		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($httpClient);

		$client = new OpenCorporatesApiClient(
			clientService: $clientService,
			appConfig: $this->appConfigMock(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			resultMapper: new OpenCorporatesResultMapper(),
			leaf: $this->leaf()
		);

		$results = $client->search(['keywords' => ['beta']]);

		$this->assertNotNull($legacyUrl, 'legacy OpenCorporates endpoint must be called on OR fallback');
		$this->assertStringContainsString('/companies/search', (string)$legacyUrl);
		$this->assertCount(1, $results);
		$this->assertSame('87654321', $results[0]['kvkNumber']);
	}//end testSearchFallsBackToLegacyWhenLeafUnavailable()
}//end class
