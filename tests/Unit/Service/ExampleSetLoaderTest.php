<?php

/**
 * ExampleSetLoader lists the sets the app ships and loads one through OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ExampleSetLoader;
use OCP\App\IAppManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class ExampleSetLoaderTest extends TestCase {

	private string $appDir;

	protected function setUp(): void {
		$this->appDir = sys_get_temp_dir() . '/pq-sets-' . uniqid();
		mkdir($this->appDir . '/lib/Settings/example-sets/kvk.d', 0777, true);
		file_put_contents($this->appDir . '/lib/Settings/example-sets/kvk.json', json_encode(['set' => 'kvk', 'objects' => ['client' => [[], []], 'lead' => [[]]]]));
		file_put_contents($this->appDir . '/lib/Settings/example-sets/frankendesk.json', json_encode(['set' => 'frankendesk', 'objects' => [[]]]));
		file_put_contents($this->appDir . '/lib/Settings/example-sets/broken.json', '{not json');
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->appDir));
	}

	private function loader(array $installed = ['openregister'], ?ILockingProvider $locking = null): ExampleSetLoader {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn($this->appDir);
		$apps->method('getInstalledApps')->willReturn($installed);

		return new ExampleSetLoader($apps, $this->createMock(ContainerInterface::class), $locking ?? $this->createMock(ILockingProvider::class), new NullLogger());
	}

	public function testListsTheShippedSetsWithTheirObjectCounts(): void {
		$choices = $this->loader()->listChoices();

		$this->assertSame(['frankendesk', 'kvk'], array_column($choices, 'id'));
		$this->assertSame([1, 3], array_column($choices, 'objectCount'));
	}

	public function testKnowsOnlyShippedSets(): void {
		$this->assertTrue($this->loader()->isKnown('kvk'));
		$this->assertFalse($this->loader()->isKnown('broken'));
		$this->assertFalse($this->loader()->isKnown('none'));
	}

	public function testRefusesAnUnknownSet(): void {
		$result = $this->loader()->load('nope');
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('No example set', $result['message']);
	}

	public function testRefusesWithoutOpenRegister(): void {
		$result = $this->loader([])->load('kvk');
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('OpenRegister', $result['message']);
	}

	public function testRefusesWhileAnotherSetLoads(): void {
		$locking = $this->createMock(ILockingProvider::class);
		$locking->method('acquireLock')->willThrowException(new LockedException('pipelinq/setup/example-set'));

		$result = $this->loader(['openregister'], $locking)->load('kvk');
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('Another example set', $result['message']);
	}
}
