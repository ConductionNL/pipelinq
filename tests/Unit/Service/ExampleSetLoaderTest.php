<?php

/**
 * ExampleSetLoader lists the sets the app ships and loads one through OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-26-example-set-wizard-step/specs/first-time-setup/spec.md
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

	private function loader(array $installed = ['openregister'], ?ILockingProvider $locking = null, ?object $service = null): ExampleSetLoader {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn($this->appDir);
		$apps->method('getInstalledApps')->willReturn($installed);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($service !== null);
		$container->method('get')->willReturn($service);

		return new ExampleSetLoader($apps, $container, $locking ?? $this->createMock(ILockingProvider::class), new NullLogger());
	}

	/**
	 * A stand-in for OpenRegister's example-set service: start() answers $outcome, runQueued() finishes $run.
	 */
	private function service(string $outcome, ?array $run): object {
		return new class($outcome, $run) {
			public array $calls = [];

			public function __construct(private string $outcome, private ?array $run) {
			}

			public function start(string $action, string $set): array {
				$this->calls[] = 'start:' . $action . ':' . $set;
				return ['outcome' => $this->outcome, 'message' => 'A install of set "' . $set . '" is running, so this one was not started.', 'run' => null];
			}

			public function runQueued(string $set): void {
				$this->calls[] = 'run:' . $set;
			}

			public function status(string $set): ?array {
				$this->calls[] = 'status:' . $set;
				return $this->run;
			}
		};
	}

	public function testLoadsTheSetThroughOpenRegistersServiceAndHandsOutThePasswords(): void {
		$service = $this->service('queued', ['state' => 'done', 'ok' => true, 'result' => ['refusals' => []], 'passwords' => ['pieter' => 's3cret']]);

		$result = $this->loader(service: $service)->load('kvk');

		$this->assertSame(['start:install:kvk', 'run:kvk', 'status:kvk'], $service->calls);
		$this->assertTrue($result['success']);
		$this->assertSame(['pieter' => 's3cret'], $result['passwords']);
		$this->assertSame('Example set "kvk" loaded.', $result['message']);
	}

	public function testReportsTheRefusalsOfARefusedSet(): void {
		$service = $this->service('queued', ['state' => 'done', 'ok' => false, 'result' => ['refusals' => ['case 3: unknown status']]]);

		$result = $this->loader(service: $service)->load('kvk');

		$this->assertFalse($result['success']);
		$this->assertSame(['case 3: unknown status'], $result['refusals']);
		$this->assertStringContainsString('nothing was written', $result['message']);
	}

	public function testSaysWhenNotEverythingArrived(): void {
		$service = $this->service('queued', ['state' => 'done', 'ok' => false, 'result' => ['refusals' => []]]);

		$result = $this->loader(service: $service)->load('kvk');

		$this->assertFalse($result['success']);
		$this->assertStringContainsString('not everything arrived', $result['message']);
	}

	public function testPassesOnWhyARunWasNotStarted(): void {
		$service = $this->service('busy', null);

		$result = $this->loader(service: $service)->load('kvk');

		$this->assertSame(['start:install:kvk'], $service->calls);
		$this->assertFalse($result['success']);
		$this->assertStringContainsString('is running', $result['message']);
	}

	public function testReportsAFailedRun(): void {
		$service = $this->service('queued', ['state' => 'failed', 'ok' => false, 'message' => 'register missing']);

		$result = $this->loader(service: $service)->load('kvk');

		$this->assertFalse($result['success']);
		$this->assertStringContainsString('register missing', $result['message']);
	}

	public function testRefusesWhenOpenRegisterHasNoExampleSetService(): void {
		$result = $this->loader(['openregister'])->load('kvk');

		$this->assertFalse($result['success']);
		$this->assertStringContainsString('example-set support', $result['message']);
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
