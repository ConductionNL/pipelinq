<?php

/**
 * DealCreatedListener: assigning a new lead in turn.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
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
 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md#requirement-new-unassigned-leads-are-assigned-in-turn-req-lrt-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\LeadRotationServiceInterface;
use OCA\Pipelinq\Listener\DealCreatedListener;
use OCA\Pipelinq\Service\ForecastDealService;
use OCA\Pipelinq\Service\LeadRotationService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__.'/RecordingDeferralService.php';

/**
 * With rotation switched off nothing is assigned; switched on, a lead without
 * an assignee is assigned in the same save as the forecast default, and a lead
 * with an assignee keeps it.
 */
#[CoversClass(\OCA\Pipelinq\Listener\DealCreatedListener::class)]
#[UsesTrait(\OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead::class)]
#[UsesTrait(\OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectFind::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class DealCreatedListenerRotationTest extends TestCase {

	/**
	 * The saveObject() calls.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saves = [];

	/**
	 * Whether each save ran with assignmentReason stamped.
	 *
	 * @var list<bool>
	 */
	private array $stamps = [];

	/**
	 * The forecast service mock.
	 *
	 * @var ForecastDealService&MockObject
	 */
	private ForecastDealService&MockObject $deals;

	/**
	 * The rotation service mock.
	 *
	 * @var LeadRotationService&MockObject
	 */
	private LeadRotationService&MockObject $rotation;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->deals = $this->createMock(ForecastDealService::class);
		$this->rotation = $this->createMock(LeadRotationService::class);
	}//end setUp()

	/**
	 * The listener over a deal with this data.
	 *
	 * @param array<string, mixed> $data      The stored deal data.
	 * @param bool                 $rotation  Whether to wire the rotation service.
	 *
	 * @return DealCreatedListener
	 */
	private function listener(array $data, bool $rotation = true): DealCreatedListener {
		$entity = new ObjectEntity();
		$entity->setUuid('lead-1');
		$entity->setObject($data);

		$objects = new class($entity, $this) {
			/**
			 * Constructor.
			 *
			 * @param ObjectEntity                     $found The deal.
			 * @param DealCreatedListenerRotationTest $test  Where saves are recorded.
			 */
			public function __construct(private ObjectEntity $found, private DealCreatedListenerRotationTest $test) {
			}//end __construct()

			/**
			 * Answer a find.
			 *
			 * @param string $id       The uuid.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return ObjectEntity
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$register = $options?->register;
				$schema = $options?->schema;
				return $this->found;
			}//end find()

			/**
			 * Record a save.
			 *
			 * @param array       $object   The data.
			 * @param array       $extend   The extend list.
			 * @param string      $register The register.
			 * @param string      $schema   The schema.
			 * @param string|null $uuid     The uuid.
			 *
			 * @return void
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): void {
				$extend = $options->extend;
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->test->recordSave(save: ['object' => $object, 'uuid' => $uuid]);
				$this->test->recordStamp(stamped: ReadOnlyStamp::allows(uuid: $uuid, property: 'assignmentReason'));
			}//end saveObject()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['register' => 'reg-1', 'lead_schema' => 'lead-schema'][$key] ?? $default)
		);

		$rotationService = null;
		if ($rotation === true) {
			$rotationService = $this->rotation;
		}

		// Without rotation wired the container cannot build it, as on an
		// instance where the service is missing.
		$deals     = $this->deals;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $deals, $rotationService): object {
				if ($id === ForecastDealServiceInterface::class) {
					return $deals;
				}

				if ($id === LeadRotationServiceInterface::class) {
					if ($rotationService === null) {
						throw new \RuntimeException('No service '.$id);
					}

					return $rotationService;
				}

				return $objects;
			}
		);

		return new DealCreatedListener(
			schemaMapService: $this->createMock(SchemaMapService::class),
			container: $container,
			appConfig: $appConfig,
			deferral: new RecordingDeferralService(),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end listener()

	/**
	 * Record a save made by the object service double.
	 *
	 * @param array<string, mixed> $save The save.
	 *
	 * @return void
	 */
	public function recordSave(array $save): void {
		$this->saves[] = $save;
	}//end recordSave()

	/**
	 * Record whether a save ran with assignmentReason stamped.
	 *
	 * @param bool $stamped Whether ReadOnlyStamp let the field through.
	 *
	 * @return void
	 */
	public function recordStamp(bool $stamped): void {
		$this->stamps[] = $stamped;
	}//end recordStamp()

	/**
	 * A rotated lead's save stamps its readOnly assignment reason, so
	 * OpenRegister does not refuse the save run as the acting user; a save
	 * without rotation stamps nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-rotation/spec.md#requirement-new-unassigned-leads-are-assigned-in-turn-req-lrt-001
	 */
	public function testARotatedLeadIsSavedWithItsReasonStamped(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(null);
		$this->rotation->method('isEnabled')->willReturn(true);
		$this->rotation->method('assign')->willReturn(['title' => 'Roof', 'assignee' => 'bram', 'assignmentReason' => 'rotation']);

		$this->listener(data: ['title' => 'Roof'])->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([true], $this->stamps);
		$this->assertFalse(ReadOnlyStamp::allows(uuid: 'lead-1', property: 'assignmentReason'), 'the stamp ends with the save');
	}//end testARotatedLeadIsSavedWithItsReasonStamped()

	/**
	 * Without rotation the forecast default saves unstamped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-rotation/spec.md#requirement-new-unassigned-leads-are-assigned-in-turn-req-lrt-001
	 */
	public function testAnUnrotatedSaveStampsNothing(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(['title' => 'Roof', 'forecast_category' => 'pipeline']);

		$this->listener(data: ['title' => 'Roof'], rotation: false)->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([false], $this->stamps);
	}//end testAnUnrotatedSaveStampsNothing()

	/**
	 * Switched off, the lead is not assigned and nothing is saved when the
	 * category needs no default.
	 *
	 * @return void
	 */
	public function testSwitchedOffNothingIsAssigned(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(null);
		$this->rotation->method('isEnabled')->willReturn(false);
		$this->rotation->expects($this->never())->method('assign');

		$this->listener(data: ['title' => 'Roof'])->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([], $this->saves);
	}//end testSwitchedOffNothingIsAssigned()

	/**
	 * Without the rotation service wired, the forecast default still saves.
	 *
	 * @return void
	 */
	public function testWithoutTheRotationServiceTheDefaultStillSaves(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(['title' => 'Roof', 'forecast_category' => 'pipeline']);

		$this->listener(data: ['title' => 'Roof'], rotation: false)->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([['object' => ['title' => 'Roof', 'forecast_category' => 'pipeline'], 'uuid' => 'lead-1']], $this->saves);
	}//end testWithoutTheRotationServiceTheDefaultStillSaves()

	/**
	 * Switched on, the defaulted lead is assigned and saved once.
	 *
	 * @return void
	 */
	public function testSwitchedOnTheDefaultedLeadIsAssignedInOneSave(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(['title' => 'Roof', 'forecast_category' => 'pipeline']);
		$this->rotation->method('isEnabled')->willReturn(true);
		$this->rotation->expects($this->once())->method('assign')
			->with(['title' => 'Roof', 'forecast_category' => 'pipeline'])
			->willReturn(['title' => 'Roof', 'forecast_category' => 'pipeline', 'assignee' => 'bram', 'assignmentReason' => 'rotation']);

		$this->listener(data: ['title' => 'Roof'])->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame(
			[['object' => ['title' => 'Roof', 'forecast_category' => 'pipeline', 'assignee' => 'bram', 'assignmentReason' => 'rotation'], 'uuid' => 'lead-1']],
			$this->saves
		);
	}//end testSwitchedOnTheDefaultedLeadIsAssignedInOneSave()

	/**
	 * Switched on, a lead whose category needs no default is still assigned,
	 * from its stored data.
	 *
	 * @return void
	 */
	public function testSwitchedOnALeadWithItsCategoryIsAssigned(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(null);
		$this->rotation->method('isEnabled')->willReturn(true);
		$this->rotation->expects($this->once())->method('assign')
			->with(['id' => 'lead-1', 'title' => 'Roof'])
			->willReturn(['id' => 'lead-1', 'title' => 'Roof', 'assignee' => 'anna']);

		$this->listener(data: ['title' => 'Roof'])->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([['object' => ['id' => 'lead-1', 'title' => 'Roof', 'assignee' => 'anna'], 'uuid' => 'lead-1']], $this->saves);
	}//end testSwitchedOnALeadWithItsCategoryIsAssigned()

	/**
	 * Switched on, a lead that already has an assignee keeps it: the service
	 * leaves it, so nothing is saved.
	 *
	 * @return void
	 */
	public function testALeadWithAnAssigneeKeepsIt(): void {
		$this->deals->method('applyDefaultCategory')->willReturn(null);
		$this->rotation->method('isEnabled')->willReturn(true);
		$this->rotation->expects($this->once())->method('assign')->willReturn(null);

		$this->listener(data: ['title' => 'Roof', 'assignee' => 'rep'])->runDeferredWork(entry: ['uuid' => 'lead-1']);

		$this->assertSame([], $this->saves);
	}//end testALeadWithAnAssigneeKeepsIt()
}//end class
