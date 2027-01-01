<?php

/**
 * The setup wizard loads the OpenRegister example sets pipelinq ships.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-26-example-set-wizard-step/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\SetupController;
use OCA\Pipelinq\Service\Setup\DemoDataSetup;
use OCA\Pipelinq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCA\Pipelinq\Service\Demo\DemoRegisterImporter;
use OCA\Pipelinq\Service\DemoSeedService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class SetupControllerExampleSetTest extends TestCase {

	private array $written = [];

	private DemoSeedService $demoSeed;

	private ExampleSetLoaderInterface $sets;

	protected function setUp(): void {
		$this->written  = [];
		$this->demoSeed = $this->createMock(DemoSeedService::class);
		$this->demoSeed->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => '', 'objectCount' => 0, 'icon' => ''],
			['id' => 'demo', 'label' => 'Example data', 'description' => '', 'objectCount' => 0, 'icon' => ''],
		]);
		$this->sets = $this->createMock(ExampleSetLoaderInterface::class);
		$this->sets->method('listChoices')->willReturn([
			['id' => 'kvk', 'label' => 'Kvk', 'description' => '', 'objectCount' => 84, 'icon' => 'DatabaseOutline'],
		]);
		$this->sets->method('isKnown')->willReturnCallback(static fn (string $set): bool => $set === 'kvk');
	}

	private function controller(array $params = [], bool $withSets = true): SetupController {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->method('setValueString')
			->willReturnCallback(function (string $app, string $key, string $value): bool {
				$this->written[$key] = $value;
				return true;
			});
		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')
			->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));
		$importer = $this->createStub(DemoRegisterImporter::class);

		return new SetupController(
			'pipelinq',
			$request,
			$appConfig,
			$this->createMock(SettingsService::class),
			new DemoDataSetup($appConfig, $this->demoSeed, $importer, new NullLogger(), $withSets ? $this->sets : null),
			$this->createMock(IAppManager::class),
			new NullLogger()
		);
	}

	public function testStatusOffersTheExampleSetsAfterTheOwnSeed(): void {
		$ids = array_column($this->controller()->status()->getData()['datasets'], 'id');
		$this->assertSame(['none', 'demo', 'kvk'], $ids);
	}

	public function testWithoutALoaderOnlyTheOwnChoicesAreOffered(): void {
		$ids = array_column($this->controller([], false)->status()->getData()['datasets'], 'id');
		$this->assertSame(['none', 'demo'], $ids);
	}

	public function testTheCardLoadsTheSetAndShowsNewPasswordsOnce(): void {
		$this->demoSeed->expects($this->never())->method('seed');
		$this->sets->expects($this->once())->method('load')->with('kvk')->willReturn([
			'success' => true, 'message' => 'Example set "kvk" loaded.', 'passwords' => ['jan' => 'Secret-1'], 'refusals' => [],
		]);

		$data = $this->controller(['dataset' => 'kvk'])->runAction('load-demo-data')->getData();

		$this->assertTrue($data['success']);
		$this->assertSame(['jan' => 'Secret-1'], $data['passwords']);
		$this->assertStringContainsString('jan: Secret-1', $data['message']);
		$this->assertSame('kvk', $this->written['demo_dataset']);
		$this->assertSame('seeded', $this->written['demo_data_decided']);
	}

	public function testARefusedSetRecordsNothing(): void {
		$this->sets->method('load')->willReturn([
			'success' => false, 'message' => 'The example set was refused, so nothing was written: bad date', 'passwords' => [], 'refusals' => ['bad date'],
		]);

		$data = $this->controller(['dataset' => 'kvk'])->runAction('load-demo-data')->getData();

		$this->assertFalse($data['success']);
		$this->assertStringContainsString('nothing was written', $data['message']);
		$this->assertSame([], $this->written);
	}

	public function testAnUnknownSetIsRefusedBeforeLoading(): void {
		$this->sets->expects($this->never())->method('load');

		$data = $this->controller(['dataset' => 'nope'])->runAction('load-demo-data')->getData();

		$this->assertFalse($data['success']);
		$this->assertSame([], $this->written);
	}
}
