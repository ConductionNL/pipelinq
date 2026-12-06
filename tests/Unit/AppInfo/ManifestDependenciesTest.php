<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-manifest-dependencies-read-once/tasks.md#task-1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use OCA\Pipelinq\AppInfo\ManifestDependencies;
use OCP\ICache;
use PHPUnit\Framework\TestCase;

/**
 * The manifest's dependency ids: parsed as before, and decoded once per file version.
 */
class ManifestDependenciesTest extends TestCase {

	/**
	 * The manifest file of the test.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * @var array<string, mixed>
	 */
	private array $store = [];

	protected function setUp(): void {
		$this->path = tempnam(sys_get_temp_dir(), 'manifest');
		$dependencies = ['openregister', ['id' => 'dossiq', 'required' => false], ['name' => 'no id'], '', 7];
		file_put_contents($this->path, json_encode(['dependencies' => $dependencies, 'pages' => []]));
	}

	protected function tearDown(): void {
		@unlink($this->path);
	}

	public function testStringAndObjectEntriesGiveIdsAndMalformedOnesDropOut(): void {
		$this->assertSame(['openregister', 'dossiq'], (new ManifestDependencies($this->path, null))->ids());
		$this->assertSame([], ManifestDependencies::parse('{"dependencies": "openregister"}'));
		$this->assertSame([], ManifestDependencies::parse('not json'));
		$this->assertSame([], (new ManifestDependencies($this->path . '.missing', $this->cache()))->ids());
	}

	public function testTheIdsAreDecodedOncePerFileVersion(): void {
		$cache = $this->cache();
		$this->assertSame(['openregister', 'dossiq'], (new ManifestDependencies($this->path, $cache))->ids());
		$this->assertCount(1, $this->store);

		// A later request answers from the cache: prove it by changing the stored ids.
		$this->store[array_key_first($this->store)] = ['from-cache'];
		$this->assertSame(['from-cache'], (new ManifestDependencies($this->path, $cache))->ids());

		// A deployed manifest (other size) is a new key and is read again.
		file_put_contents($this->path, json_encode(['dependencies' => ['openregister', 'opencatalogi']]));
		$this->assertSame(['openregister', 'opencatalogi'], (new ManifestDependencies($this->path, $cache))->ids());
		$this->assertCount(2, $this->store);
	}

	public function testABrokenCacheOnlyCostsADecode(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new \RuntimeException('down'));
		$cache->method('set')->willThrowException(new \RuntimeException('down'));

		$this->assertSame(['openregister', 'dossiq'], (new ManifestDependencies($this->path, $cache))->ids());
	}

	private function cache(): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->store[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		return $cache;
	}
}//end class
