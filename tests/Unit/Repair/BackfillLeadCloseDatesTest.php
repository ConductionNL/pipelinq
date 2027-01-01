<?php

/**
 * Tests for BackfillLeadCloseDates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/commercial-dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Repair\BackfillLeadCloseDates;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An in-memory ObjectService: findAll by schema, saveObject records the save.
 */
class FakeCloseDatesObjectService {

	/**
	 * Rows per schema, keyed by id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Every saved object, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $saves = [];

	/**
	 * When true every save throws.
	 *
	 * @var bool
	 */
	public bool $failSaves = false;

	/**
	 * The rows of the schema in the filter.
	 *
	 * @param array<string, mixed> $config        Query config.
	 * @param bool                 $_rbac         Ignored.
	 * @param bool                 $_multitenancy Ignored.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$schema = (string)($config['filters']['schema'] ?? '');

		return array_values($this->store[$schema] ?? []);
	}//end findAll()

	/**
	 * Record a save.
	 *
	 * @param array<string, mixed> $object        The object.
	 * @param ObjectSaveOptions    $options       Where and as whom.
	 * @param bool                 $_rbac         Ignored.
	 * @param bool                 $_multitenancy Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		if ($this->failSaves === true) {
			throw new \RuntimeException('store down');
		}

		$object['id'] = $options->uuid ?? ($object['id'] ?? 'new');
		$this->saves[] = $object;

		return $object;
	}//end saveObject()
}//end class

/**
 * A closed lead gets wonAt / closedAt from when it entered its stage; nothing
 * set is overwritten and open leads are left alone.
 */
#[CoversClass(\OCA\Pipelinq\Repair\BackfillLeadCloseDates::class)]
#[UsesTrait(\OCA\Pipelinq\Repair\Support\ResolvesObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\SchemaWriteTarget::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class BackfillLeadCloseDatesTest extends TestCase {

	/**
	 * A won lead gets both dates from stageEnteredAt.
	 *
	 * @return void
	 */
	public function testAWonLeadGetsBothDatesFromItsStageEntry(): void {
		$this->assertSame(
			['closedAt' => '2026-05-01T10:00:00+00:00', 'wonAt' => '2026-05-01T10:00:00+00:00'],
			BackfillLeadCloseDates::missingDates(lead: ['status' => 'won', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'])
		);
	}//end testAWonLeadGetsBothDatesFromItsStageEntry()

	/**
	 * A lost lead gets closedAt only.
	 *
	 * @return void
	 */
	public function testALostLeadGetsClosedAtOnly(): void {
		$this->assertSame(
			['closedAt' => '2026-04-02T09:00:00+00:00'],
			BackfillLeadCloseDates::missingDates(lead: ['status' => 'lost', 'stageEnteredAt' => '2026-04-02T09:00:00+00:00'])
		);
	}//end testALostLeadGetsClosedAtOnly()

	/**
	 * Without stageEnteredAt the last update is used.
	 *
	 * @return void
	 */
	public function testWithoutAStageEntryTheLastUpdateIsUsed(): void {
		$this->assertSame(
			['closedAt' => '2026-03-03T08:00:00+00:00'],
			BackfillLeadCloseDates::missingDates(lead: ['status' => 'lost', 'stageEnteredAt' => '', '@self' => ['updated' => '2026-03-03T08:00:00+00:00']])
		);
	}//end testWithoutAStageEntryTheLastUpdateIsUsed()

	/**
	 * Set values, open leads and leads without any moment are left alone.
	 *
	 * @return void
	 */
	public function testNothingSetIsOverwrittenAndOpenLeadsAreSkipped(): void {
		$this->assertSame(
			['wonAt' => '2026-05-01T10:00:00+00:00'],
			BackfillLeadCloseDates::missingDates(lead: ['status' => 'won', 'closedAt' => '2026-06-01T00:00:00+00:00', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'])
		);
		$this->assertSame([], BackfillLeadCloseDates::missingDates(lead: ['status' => 'new', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00']));
		$this->assertSame([], BackfillLeadCloseDates::missingDates(lead: ['status' => 'won']));
	}//end testNothingSetIsOverwrittenAndOpenLeadsAreSkipped()

	/**
	 * The step saves only the closed leads that miss a date, merged with their stored fields.
	 *
	 * @return void
	 */
	public function testRunSavesOnlyClosedLeadsMissingADate(): void {
		$objects = new FakeCloseDatesObjectService();
		$objects->store['lead-schema'] = [
			'a' => ['id' => 'a', 'title' => 'Won', 'status' => 'won', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'],
			'b' => ['id' => 'b', 'title' => 'Open', 'status' => 'new', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'],
			'c' => ['id' => 'c', 'title' => 'Done', 'status' => 'lost', 'closedAt' => '2026-02-01T00:00:00+00:00'],
		];

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg',
				'lead_schema' => 'lead-schema',
				default => $default,
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		$step = new BackfillLeadCloseDates($appConfig, $container, $groupManager, $this->createMock(LoggerInterface::class));
		$step->run($this->createMock(IOutput::class));

		$this->assertCount(1, $objects->saves);
		$this->assertSame('a', $objects->saves[0]['id']);
		$this->assertSame('Won', $objects->saves[0]['title']);
		$this->assertSame('2026-05-01T10:00:00+00:00', $objects->saves[0]['wonAt']);
		$this->assertSame('2026-05-01T10:00:00+00:00', $objects->saves[0]['closedAt']);
	}//end testRunSavesOnlyClosedLeadsMissingADate()

	/**
	 * A step over the given store and container.
	 *
	 * @param ContainerInterface $container Resolves the ObjectService.
	 *
	 * @return BackfillLeadCloseDates
	 */
	private function step(ContainerInterface $container): BackfillLeadCloseDates {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg',
				'lead_schema' => 'lead-schema',
				default => $default,
			}
		);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		return new BackfillLeadCloseDates($appConfig, $container, $groupManager, $this->createMock(LoggerInterface::class));
	}//end step()

	/**
	 * A failing save is counted as failed, a lead without an id is never saved.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsCountedAndALeadWithoutIdIsSkipped(): void {
		$objects = new FakeCloseDatesObjectService();
		$objects->store['lead-schema'] = [
			'a' => ['id' => 'a', 'status' => 'won', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'],
			'x' => ['status' => 'won', 'stageEnteredAt' => '2026-05-01T10:00:00+00:00'],
		];
		$objects->failSaves = true;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('BackfillLeadCloseDates: 0 closed lead(s) backfilled, 1 failed');

		$this->step(container: $container)->run($output);

		$this->assertSame([], $objects->saves);
	}//end testAFailedSaveIsCountedAndALeadWithoutIdIsSkipped()

	/**
	 * Without OpenRegister the step warns with its own name and saves nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheStepWarnsAndStops(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no app'));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('BackfillLeadCloseDates: OpenRegister ObjectService unavailable, skipping (no app)');
		$output->expects($this->never())->method('info');

		$this->step(container: $container)->run($output);
	}//end testWithoutOpenRegisterTheStepWarnsAndStops()
}//end class
