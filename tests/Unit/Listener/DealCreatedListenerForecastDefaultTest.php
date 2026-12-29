<?php

/**
 * End-to-end unit test of the forecast-category default on a new deal.
 *
 * Wires DealCreatedListener to the REAL ForecastDealService (only the object
 * store is a stand-in), so the asserted `pipeline` value comes from the
 * production default rather than from a mocked service.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-001-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Listener\DealCreatedListener;
use OCA\Pipelinq\Listener\DeferredWorkGuard;
use OCA\Pipelinq\Service\ForecastDealService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

require_once __DIR__.'/RecordingDeferralService.php';

/**
 * A new deal is defaulted to the pipeline category and saved with it.
 */
#[CoversClass(\OCA\Pipelinq\Listener\DealCreatedListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\ForecastDealService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ForecastSlipRule::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesClass(\OCA\Pipelinq\Listener\DeferredWorkGuard::class)]
#[UsesClass(\OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead::class)]
#[UsesClass(\OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectWrite::class)]
#[UsesClass(\OCA\Pipelinq\Util\ContainerObjectFind::class)]
#[UsesClass(\OCA\Pipelinq\Util\ContainerObjectSave::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class DealCreatedListenerForecastDefaultTest extends TestCase {

	/**
	 * Reset the in-flight guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		DeferredWorkGuard::reset();
	}//end setUp()

	/**
	 * Reset the in-flight guard.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DeferredWorkGuard::reset();
	}//end tearDown()

	/**
	 * A created deal without a category queues the listener, and its pass saves forecast_category "pipeline".
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-001-01
	 *
	 * @return void
	 */
	public function testANewDealIsSavedWithThePipelineCategory(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: static fn (string $app, string $key, string $default=''): string => match ($key) {
				'register' => 'reg-1',
				'lead_schema' => 'lead-schema',
				default => $default,
			}
		);
		$appConfig->method('getValueInt')->willReturn(ForecastDealService::COMMIT_THRESHOLD_DEFAULT);

		$deal = new ObjectEntity();
		$deal->setUuid('lead-1');
		$deal->setSchema('lead-schema');
		$deal->setObject(['title' => 'ABC Corp License Renewal']);

		$store = new class($deal) {
			/**
			 * The saved objects.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * Constructor.
			 *
			 * @param ObjectEntity $deal The stored deal.
			 */
			public function __construct(private ObjectEntity $deal) {
			}//end __construct()

			/**
			 * Return the stored deal.
			 *
			 * @param string                 $id            The uuid.
			 * @param ObjectFindOptions|null $options       The find options.
			 * @param bool                   $_rbac         Unused.
			 * @param bool                   $_multitenancy Unused.
			 *
			 * @return ObjectEntity
			 */
			public function find(string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
				return $this->deal;
			}//end find()

			/**
			 * Record a save.
			 *
			 * @param array             $object        The data.
			 * @param ObjectSaveOptions $options       The save options.
			 * @param bool              $_rbac         Unused.
			 * @param bool              $_multitenancy Unused.
			 *
			 * @return void
			 */
			public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions(), bool $_rbac=true, bool $_multitenancy=true): void {
				$this->saves[] = ['object' => $object, 'uuid' => $options->uuid];
			}//end saveObject()
		};

		$deals     = new ForecastDealService(appConfig: $appConfig);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static fn (string $id): object => match ($id) {
				ForecastDealServiceInterface::class => $deals,
				default => $store,
			}
		);
		$schemaMap = $this->createMock(originalClassName: SchemaMapService::class);
		$schemaMap->method('resolveEntityType')->willReturn('lead');
		$deferral = new RecordingDeferralService();
		$listener = new DealCreatedListener(
			schemaMapService: $schemaMap,
			container: $container,
			appConfig: $appConfig,
			deferral: $deferral,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$listener->handle(event: new ObjectCreatedEvent($deal));
		self::assertCount(expectedCount: 1, haystack: $deferral->entries);

		$listener->runDeferredWork(entry: $deferral->entries[0]);

		self::assertCount(expectedCount: 1, haystack: $store->saves);
		self::assertSame(expected: 'pipeline', actual: $store->saves[0]['object']['forecast_category']);
		self::assertSame(expected: 'ABC Corp License Renewal', actual: $store->saves[0]['object']['title']);
		self::assertSame(expected: 'lead-1', actual: $store->saves[0]['uuid']);
	}//end testANewDealIsSavedWithThePipelineCategory()
}//end class
