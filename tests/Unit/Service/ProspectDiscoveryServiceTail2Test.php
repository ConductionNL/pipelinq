<?php

/**
 * Tail coverage for ProspectDiscoveryService's APCu cache, with and
 * without the extension.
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

use OCA\Pipelinq\Service\IcpConfigService;
use OCA\Pipelinq\Service\ProspectDiscoveryService;
use OCA\Pipelinq\Service\ProspectRanking;
use OCA\Pipelinq\Service\ProspectSources;
use OCA\Pipelinq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tail tests for ProspectDiscoveryService.
 */
#[CoversClass(\OCA\Pipelinq\Service\ProspectDiscoveryService::class)]
class ProspectDiscoveryServiceTail2Test extends TestCase {
	/**
	 * @var ProspectSources&MockObject
	 */
	private ProspectSources $sources;

	/**
	 * @var ProspectRanking&MockObject
	 */
	private ProspectRanking $ranking;

	/**
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * Build the service over a configured ICP with hash `h1`.
	 *
	 * @return ProspectDiscoveryService
	 */
	private function service(): ProspectDiscoveryService {
		$icp = $this->createMock(IcpConfigService::class);
		$icp->method('isConfigured')->willReturn(true);
		$icp->method('getIcpHash')->willReturn('h1');
		$icp->method('getCriteria')->willReturn(['sbiCodes' => ['62']]);

		$this->sources = $this->createMock(ProspectSources::class);
		$this->ranking = $this->createMock(ProspectRanking::class);
		$this->settings = $this->createMock(SettingsService::class);

		return new ProspectDiscoveryService(
			icpConfig: $icp,
			sources: $this->sources,
			ranking: $this->ranking,
			settings: $this->settings,
		);
	}

	/**
	 * Without APCu nothing is cached: every call searches, and the cache
	 * lifetime is never even read.
	 *
	 * @return void
	 */
	public function testWithoutApcuEveryCallSearches(): void {
		if (function_exists('apcu_fetch') === true) {
			$this->markTestSkipped('APCu is available in this process.');
		}

		$service = $this->service();
		$this->sources->expects($this->exactly(2))->method('fetch')->willReturn([['name' => 'A']]);
		$this->ranking->method('rank')->willReturn([['name' => 'A', 'score' => 80]]);
		$this->ranking->expects($this->never())->method('withoutClients');
		$this->settings->expects($this->never())->method('getIntValue');

		$first = $service->discover();
		$second = $service->discover();

		$this->assertSame(1, $first['total']);
		$this->assertSame('h1', $second['icpHash']);
	}

	/**
	 * With APCu the scored list is stored under the profile's key for the
	 * configured lifetime, and the next call is served from it.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testWithApcuTheSecondCallIsServedFromTheCache(): void {
		if (extension_loaded('apcu') === true) {
			$this->markTestSkipped('The real APCu extension is loaded.');
		}

		eval(
			'namespace { $GLOBALS["pa2Apcu"] = [];'
			. ' function apcu_fetch($key, &$success = null) { $success = isset($GLOBALS["pa2Apcu"][$key]); return $success ? $GLOBALS["pa2Apcu"][$key][0] : false; }'
			. ' function apcu_store($key, $var, $ttl = 0) { $GLOBALS["pa2Apcu"][$key] = [$var, $ttl]; return true; } }'
		);

		$service = $this->service();
		$this->sources->expects($this->once())->method('fetch')->willReturn([['name' => 'A'], ['name' => 'B']]);
		$this->ranking->method('rank')->willReturn([['name' => 'A', 'score' => 90], ['name' => 'B', 'score' => 50]]);
		$this->ranking->expects($this->once())->method('withoutClients')
			->with([['name' => 'A', 'score' => 90], ['name' => 'B', 'score' => 50]])
			->willReturn([['name' => 'B', 'score' => 50]]);
		$this->settings->expects($this->once())->method('getIntValue')
			->with('prospect_discovery.cache_ttl_seconds', 3600)
			->willReturn(120);

		$first = $service->discover();
		$this->assertSame(2, $first['total']);
		$this->assertSame(120, $GLOBALS['pa2Apcu']['pipelinq_prospects_v2_h1'][1]);
		$this->assertSame(2, $GLOBALS['pa2Apcu']['pipelinq_prospects_v2_h1'][0]['total']);

		$second = $service->discover();
		$this->assertSame(1, $second['total']);
		$this->assertSame([['name' => 'B', 'score' => 50]], $second['prospects']);
	}

	/**
	 * With the real APCu extension the scored list is stored for the
	 * configured lifetime and the next call is served from it. The two tests
	 * above cover a process without APCu and one with a stand-in; this one
	 * the loaded extension.
	 *
	 * @return void
	 */
	public function testWithRealApcuTheSecondCallIsServedFromTheCache(): void {
		if (extension_loaded('apcu') === false || apcu_enabled() === false) {
			$this->markTestSkipped('The APCu extension is not loaded or not enabled for the CLI.');
		}

		apcu_delete('pipelinq_prospects_v2_h1');
		try {
			$service = $this->service();
			$this->sources->expects($this->once())->method('fetch')->willReturn([['name' => 'A'], ['name' => 'B']]);
			$this->ranking->method('rank')->willReturn([['name' => 'A', 'score' => 90], ['name' => 'B', 'score' => 50]]);
			$this->ranking->expects($this->once())->method('withoutClients')
				->willReturn([['name' => 'B', 'score' => 50]]);
			$this->settings->expects($this->once())->method('getIntValue')
				->with('prospect_discovery.cache_ttl_seconds', 3600)
				->willReturn(120);

			$this->assertSame(2, $service->discover()['total']);
			$this->assertSame(2, apcu_fetch('pipelinq_prospects_v2_h1')['total']);

			$second = $service->discover();
			$this->assertSame([['name' => 'B', 'score' => 50]], $second['prospects']);


			// A stored value that is not a list is no cache hit: the profile is searched again.
			apcu_store('pipelinq_prospects_v2_h1', 'not a list');
			$fresh = $this->service();
			$this->sources->expects($this->once())->method('fetch')->willReturn([['name' => 'C']]);
			$this->ranking->method('rank')->willReturn([['name' => 'C', 'score' => 70]]);
			$this->assertSame([['name' => 'C', 'score' => 70]], $fresh->discover()['prospects']);
		} finally {
			apcu_delete('pipelinq_prospects_v2_h1');
		}
	}
}
