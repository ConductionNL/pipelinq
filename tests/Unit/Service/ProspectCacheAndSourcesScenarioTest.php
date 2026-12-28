<?php

/**
 * Scenario tests for prospect caching and the OpenCorporates switch.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-result-caching
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\IcpConfigService;
use OCA\Pipelinq\Service\KvkApiClient;
use OCA\Pipelinq\Service\OpenCorporatesApiClient;
use OCA\Pipelinq\Service\ProspectDiscoveryService;
use OCA\Pipelinq\Service\ProspectRanking;
use OCA\Pipelinq\Service\ProspectSources;
use OCA\Pipelinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * The cache-invalidation, cache-TTL and OpenCorporates-disabled scenarios.
 */
class ProspectCacheAndSourcesScenarioTest extends TestCase {

	/**
	 * A changed ICP hash discards the old cached list and searches afresh.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#scenario-cache-invalidation-on-icp-change
	 *
	 * @return void
	 */
	public function testChangedIcpDiscardsTheOldCacheAndFetchesFreshResults(): void {
		$hash = 'old';
		$icp  = $this->createMock(originalClassName: IcpConfigService::class);
		$icp->method('isConfigured')->willReturn(true);
		$icp->method('getIcpHash')->willReturnCallback(
			function () use (&$hash): string {
				return $hash;
			}
		);
		$icp->method('getCriteria')->willReturn(['sbiCodes' => ['62']]);

		$sources = $this->createMock(originalClassName: ProspectSources::class);
		$sources->expects($this->exactly(count: 2))->method('fetch')->willReturnOnConsecutiveCalls(
			[['name' => 'Old']],
			[['name' => 'New']]
		);
		$ranking = $this->createMock(originalClassName: ProspectRanking::class);
		$ranking->method('rank')->willReturnArgument(0);
		$ranking->method('withoutClients')->willReturnArgument(0);

		$service = new class($icp, $sources, $ranking, $this->createMock(originalClassName: SettingsService::class)) extends ProspectDiscoveryService {

			/**
			 * The in-memory cache.
			 *
			 * @var array<string, array>
			 */
			public array $store = [];

			/**
			 * Read the in-memory cache.
			 *
			 * @param string $key The cache key.
			 *
			 * @return array|null
			 */
			protected function getFromCache(string $key): ?array {
				return $this->store[$key] ?? null;
			}//end getFromCache()

			/**
			 * Write the in-memory cache.
			 *
			 * @param string $key  The cache key.
			 * @param array  $data The data.
			 *
			 * @return void
			 */
			protected function setInCache(string $key, array $data): void {
				$this->store[$key] = $data;
			}//end setInCache()
		};

		$this->assertSame(expected: [['name' => 'Old']], actual: $service->discover()['prospects']);
		// Same profile: served from the cache, no second search.
		$this->assertSame(expected: [['name' => 'Old']], actual: $service->discover()['prospects']);

		$hash  = 'new';
		$fresh = $service->discover();
		$this->assertSame(expected: [['name' => 'New']], actual: $fresh['prospects']);
		$this->assertSame(expected: 'new', actual: $fresh['icpHash']);
	}//end testChangedIcpDiscardsTheOldCacheAndFetchesFreshResults()

	/**
	 * The APCu entry lives for the configured lifetime, and for one hour when none is configured.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#scenario-configurable-cache-ttl
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testCacheTtlUsesTheConfiguredValueAndDefaultsToOneHour(): void {
		$real = extension_loaded(extension: 'apcu') === true && apcu_enabled() === true;
		// Without a usable APCu the store is recorded instead: globally when the
		// extension is absent, and in the service's namespace when it is loaded but
		// disabled for the CLI (apc.enable_cli=0, as on CI), where the real
		// apcu_store() would silently store nothing.
		$namespace = 'namespace';
		if ($real === false && function_exists(function: 'apcu_store') === true) {
			$namespace = 'namespace OCA\\Pipelinq\\Service';
		}

		if ($real === false) {
			eval(
				$namespace.' { $GLOBALS["pcsApcu"] = [];'
				.' function apcu_fetch($key, &$success = null) { $success = false; return false; }'
				.' function apcu_store($key, $var, $ttl = 0) { $GLOBALS["pcsApcu"][$key] = $ttl; return true; } }'
			);
		}

		foreach ([900 => 900, 14400 => 14400, 86400 => 86400, 'unset' => 3600] as $configured => $expected) {
			$settings = $this->createMock(originalClassName: SettingsService::class);
			$settings->method('getIntValue')->willReturnCallback(
				function (string $key, int $default) use ($configured): int {
					$this->assertSame(expected: 'prospect_discovery.cache_ttl_seconds', actual: $key);
					if ($configured === 'unset') {
						return $default;
					}

					return $configured;
				}
			);

			$icp = $this->createMock(originalClassName: IcpConfigService::class);
			$icp->method('isConfigured')->willReturn(true);
			$icp->method('getIcpHash')->willReturn('ttl'.$expected);
			$icp->method('getCriteria')->willReturn(['sbiCodes' => ['62']]);
			$sources = $this->createMock(originalClassName: ProspectSources::class);
			$sources->method('fetch')->willReturn([]);
			$ranking = $this->createMock(originalClassName: ProspectRanking::class);
			$ranking->method('rank')->willReturn([]);

			$key = 'pipelinq_prospects_v2_ttl'.$expected;
			if ($real === true) {
				apcu_delete($key);
			}

			(new ProspectDiscoveryService(icpConfig: $icp, sources: $sources, ranking: $ranking, settings: $settings))->discover(refresh: true);

			if ($real === true) {
				$this->assertSame(expected: $expected, actual: apcu_key_info($key)['ttl']);
				apcu_delete($key);
				continue;
			}

			$this->assertSame(expected: $expected, actual: $GLOBALS['pcsApcu'][$key]);
		}//end foreach
	}//end testCacheTtlUsesTheConfiguredValueAndDefaultsToOneHour()

	/**
	 * With OpenCorporates off or unconfigured only KVK results come back, and nothing is reported as an error.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#scenario-opencorporates-disabled
	 *
	 * @return void
	 */
	public function testOpenCorporatesDisabledUsesKvkResultsOnlyWithoutError(): void {
		$kvkRows = [
			['kvkNumber' => '111', 'tradeName' => 'Alpha'],
			['kvkNumber' => '222', 'tradeName' => 'Beta'],
		];

		foreach ([['openCorporatesEnabled' => false], []] as $settings) {
			$icp = $this->createMock(originalClassName: IcpConfigService::class);
			$icp->method('getKvkApiKey')->willReturn('key');
			$icp->method('getSettings')->willReturn($settings);

			$kvk = $this->createMock(originalClassName: KvkApiClient::class);
			$kvk->expects($this->once())->method('search')->willReturn($kvkRows);
			$oc = $this->createMock(originalClassName: OpenCorporatesApiClient::class);
			$oc->expects($this->never())->method('search');
			$logger = $this->createMock(originalClassName: LoggerInterface::class);
			$logger->expects($this->never())->method('error');
			$logger->expects($this->never())->method('warning');

			$sources = new ProspectSources(icpConfig: $icp, kvkClient: $kvk, ocClient: $oc, logger: $logger);

			$this->assertSame(expected: $kvkRows, actual: $sources->fetch(criteria: ['sbiCodes' => ['62']]));
		}
	}//end testOpenCorporatesDisabledUsesKvkResultsOnlyWithoutError()
}//end class
