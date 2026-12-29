<?php

/**
 * DemoDataSetup: the demo-data step of the setup wizard.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Setup
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/first-time-setup/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Setup;

use OCA\Pipelinq\Kernel\Contracts\DemoRegisterImporterInterface;
use OCA\Pipelinq\Kernel\Contracts\DemoSeedServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCA\Pipelinq\Service\Setup\DemoDataSetup;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\Setup\DemoDataSetup::class)]
class DemoDataSetupTest extends TestCase {

	/**
	 * @var array<string,string> The stored app-config values.
	 */
	private array $stored = [];

	private IAppConfig&MockObject $appConfig;

	private DemoSeedServiceInterface&MockObject $seed;

	private DemoRegisterImporterInterface&MockObject $importer;

	/**
	 * Build the mocks around an in-memory app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->stored = [];
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default='') => ($this->stored[$key] ?? $default)
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$this->seed = $this->createMock(DemoSeedServiceInterface::class);
		$this->seed->method('listChoices')->willReturn([['id' => 'demo'], ['id' => 'none']]);
		$this->importer = $this->createMock(DemoRegisterImporterInterface::class);
	}//end setUp()

	/**
	 * The service under test, with an optional example-set loader.
	 *
	 * @param ExampleSetLoaderInterface|null $sets The example sets, or none.
	 *
	 * @return DemoDataSetup The service.
	 */
	private function setup_(?ExampleSetLoaderInterface $sets=null): DemoDataSetup {
		return new DemoDataSetup($this->appConfig, $this->seed, $this->importer, new NullLogger(), $sets);
	}//end setup_()

	/**
	 * Nothing stored means the step is open; a stored dataset closes it.
	 *
	 * @return void
	 */
	public function testTheStepIsDecidedOnceADatasetIsStored(): void {
		self::assertFalse($this->setup_()->isDecided());

		$this->stored['demo_dataset'] = 'demo';

		self::assertTrue($this->setup_()->isDecided());
	}//end testTheStepIsDecidedOnceADatasetIsStored()

	/**
	 * Skipping stores "none" and the skipped decision.
	 *
	 * @return void
	 */
	public function testSkippingStoresNoneAndTheDecision(): void {
		$response = $this->setup_()->skip();

		self::assertTrue($response->getData()['success']);
		self::assertSame('none', $this->stored['demo_dataset']);
		self::assertSame('skipped', $this->stored['demo_data_decided']);
	}//end testSkippingStoresNoneAndTheDecision()

	/**
	 * A dataset nothing ships is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUnknownDatasetIsRefusedBeforeAnythingIsStored(): void {
		$response = $this->setup_()->load(posted: 'bogus');

		self::assertFalse($response->getData()['success']);
		self::assertStringContainsString('"bogus"', $response->getData()['message']);
		self::assertSame([], $this->stored);
	}//end testAnUnknownDatasetIsRefusedBeforeAnythingIsStored()

	/**
	 * Loading with no dataset posted or stored asks for a pick and seeds nothing.
	 *
	 * @return void
	 */
	public function testLoadingWithoutAPickSeedsNothing(): void {
		$this->seed->expects(self::never())->method('seed');

		$response = $this->setup_()->load(posted: null);

		self::assertFalse($response->getData()['success']);
		self::assertSame('Pick a dataset first.', $response->getData()['message']);
	}//end testLoadingWithoutAPickSeedsNothing()

	/**
	 * A seed that reports failure answers 412 and records no decision.
	 *
	 * @return void
	 */
	public function testAFailedSeedIsNotRecorded(): void {
		$this->seed->method('seed')->willReturn(['success' => false, 'message' => 'No register.']);

		$response = $this->setup_()->seed();

		self::assertSame(412, $response->getStatus());
		self::assertSame('No register.', $response->getData()['message']);
		self::assertSame([], $this->stored);
	}//end testAFailedSeedIsNotRecorded()

	/**
	 * A seed that throws answers 500 with the reason and records nothing.
	 *
	 * @return void
	 */
	public function testASeedThatThrowsAnswersWithTheReason(): void {
		$this->seed->method('seed')->willThrowException(new \RuntimeException('boom'));

		$response = $this->setup_()->seed();

		self::assertSame(500, $response->getStatus());
		self::assertSame('Demo seed failed: boom', $response->getData()['message']);
		self::assertSame([], $this->stored);
	}//end testASeedThatThrowsAnswersWithTheReason()

	/**
	 * A successful seed adds the imported example records to its count and records the decision.
	 *
	 * @return void
	 */
	public function testASuccessfulSeedCountsTheExampleRecordsAndRecordsTheDecision(): void {
		$this->seed->method('seed')->willReturn(['success' => true, 'created' => ['a' => 2], 'skipped' => ['a' => 1]]);
		$this->importer->method('import')->willReturn(['imported' => 3, 'skipped' => 4]);

		$response = $this->setup_()->seed();

		self::assertTrue($response->getData()['success']);
		self::assertStringContainsString('Seeded 5 demo object(s) (5 already present)', $response->getData()['message']);
		self::assertSame('demo', $this->stored['demo_dataset']);
		self::assertSame('seeded', $this->stored['demo_data_decided']);
	}//end testASuccessfulSeedCountsTheExampleRecordsAndRecordsTheDecision()

	/**
	 * An example set is offered next to the own datasets and loaded by its id.
	 *
	 * @return void
	 */
	public function testAnExampleSetIsOfferedAndLoadedByItsId(): void {
		$sets = $this->createMock(ExampleSetLoaderInterface::class);
		$sets->method('listChoices')->willReturn([['id' => 'municipality']]);
		$sets->method('isKnown')->willReturnCallback(fn (string $set): bool => $set === 'municipality');
		$sets->method('load')->willReturn(['success' => true, 'message' => 'Loaded.', 'passwords' => ['ann' => 'pw']]);
		$this->seed->expects(self::never())->method('seed');

		$setup = $this->setup_(sets: $sets);
		$response = $setup->load(posted: 'municipality');

		self::assertSame(['demo', 'none', 'municipality'], array_column($setup->choices(), 'id'));
		self::assertStringContainsString('ann: pw', $response->getData()['message']);
		self::assertSame('municipality', $this->stored['demo_dataset']);
		self::assertSame('seeded', $this->stored['demo_data_decided']);
	}//end testAnExampleSetIsOfferedAndLoadedByItsId()
}//end class
