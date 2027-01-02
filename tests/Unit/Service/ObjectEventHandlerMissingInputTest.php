<?php

/**
 * Object lifecycle events with absent or empty input degrade to safe defaults.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCA\Pipelinq\Service\SchemaMapService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Scenario "Missing input does not crash the flow for domain event dispatch": an object
 * with no data, or an update with no previous version, gives a safe default and raises nothing.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
class ObjectEventHandlerMissingInputTest extends TestCase {
	/**
	 * Mock schema map.
	 *
	 * @var SchemaMapService&MockObject
	 */
	private SchemaMapService&MockObject $schemaMap;

	/**
	 * Mock dispatcher.
	 *
	 * @var ObjectEventDispatcher&MockObject
	 */
	private ObjectEventDispatcher&MockObject $dispatcher;

	/**
	 * The handler under test.
	 *
	 * @var ObjectEventHandlerService
	 */
	private ObjectEventHandlerService $service;

	/**
	 * Build the handler over a mocked dispatcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemaMap  = $this->createMock(SchemaMapService::class);
		$this->dispatcher = $this->createMock(ObjectEventDispatcher::class);
		$container        = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([ObjectEventDispatcher::class], array_slice($args, 0, count([ObjectEventDispatcher::class]))) ?? $this->dispatcher));

		$this->service = new ObjectEventHandlerService($this->schemaMap, $container, new ObjectUpdateDiffService());
	}//end setUp()

	/**
	 * An object entity with the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return object
	 */
	private function entity(array $data): object {
		return new class ($data) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The object data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The schema id.
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return '100';
			}

			/**
			 * The object data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}

			/**
			 * The object id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 7;
			}
		};
	}//end entity()

	/**
	 * A created lead with no title and no assignee is announced with empty strings, not an error.
	 *
	 * @return void
	 */
	public function testCreatedWithoutTitleOrAssigneeUsesEmptyDefaults(): void {
		$this->schemaMap->method('resolveEntityType')->willReturn('lead');
		$this->dispatcher->expects($this->once())
			->method('dispatchCreated')
			->with('lead', '', '7', '');

		$this->service->handleCreated($this->entity([]));
	}//end testCreatedWithoutTitleOrAssigneeUsesEmptyDefaults()

	/**
	 * An update with no previous version and nothing changed dispatches nothing and raises nothing.
	 *
	 * @return void
	 */
	public function testUpdatedWithoutPreviousVersionDispatchesNothing(): void {
		$this->schemaMap->method('resolveEntityType')->willReturn('lead');
		$this->dispatcher->expects($this->never())->method('dispatchStageChange');
		$this->dispatcher->expects($this->never())->method('dispatchStatusChange');
		$this->dispatcher->expects($this->never())->method('dispatchDealWon');
		$this->dispatcher->expects($this->never())->method('dispatchDealLost');
		$this->dispatcher->expects($this->never())->method('dispatchAssigneeChange');

		$this->service->handleUpdated($this->entity([]), null);
		$this->addToAssertionCount(1);
	}//end testUpdatedWithoutPreviousVersionDispatchesNothing()

	/**
	 * An object of a schema no entity type maps to is ignored on create and on update.
	 *
	 * @return void
	 */
	public function testUnmappedSchemaIsIgnored(): void {
		$this->schemaMap->method('resolveEntityType')->willReturn(null);
		$this->dispatcher->expects($this->never())->method('dispatchCreated');

		$this->service->handleCreated($this->entity(['title' => 'x']));
		$this->service->handleUpdated($this->entity(['title' => 'x']), null);
		$this->addToAssertionCount(1);
	}//end testUnmappedSchemaIsIgnored()
}//end class
