<?php

/**
 * Scenario tests for system tag management in client-management.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SystemTagCrudService;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagAlreadyExistsException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs the documented system tag operations against an in-memory tag store, so each
 * result is read from the store's state at call time rather than from a canned answer.
 */
#[CoversClass(SystemTagCrudService::class)]
class SystemTagCrudServiceScenarioTest extends TestCase {

	/**
	 * Tags by id: ['name' => string, 'assignable' => bool].
	 *
	 * @var array<int, array{name: string, assignable: bool}>
	 */
	private array $tags = [];

	/**
	 * Tag ids assigned per object type.
	 *
	 * @var array<string, list<int>>
	 */
	private array $assigned = [];

	/**
	 * The next id the store hands out.
	 *
	 * @var int
	 */
	private int $nextId = 1;

	/**
	 * The service under test, wired to the in-memory store.
	 *
	 * @var SystemTagCrudService
	 */
	private SystemTagCrudService $service;

	/**
	 * Wire a tag manager and an object mapper that read and write $tags and $assigned.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$mapper = $this->createMock(ISystemTagObjectMapper::class);

		$manager->method('createTag')->willReturnCallback(
			function (string $tagName, bool $userVisible, bool $userAssignable): ISystemTag {
				foreach ($this->tags as $tag) {
					if ($tag['name'] === $tagName) {
						throw new TagAlreadyExistsException('exists');
					}
				}

				$id = $this->nextId++;
				$this->tags[$id] = ['name' => $tagName, 'assignable' => $userAssignable];
				return $this->tagObject($id);
			}
		);
		$manager->method('getTag')->willReturnCallback(
			function (string $tagName): ISystemTag {
				foreach ($this->tags as $id => $tag) {
					if ($tag['name'] === $tagName) {
						return $this->tagObject($id);
					}
				}

				throw new \RuntimeException('no tag named ' . $tagName);
			}
		);
		$manager->method('getTagsByIds')->willReturnCallback(
			function (array $tagIds): array {
				$found = [];
				foreach ($tagIds as $tagId) {
					if (isset($this->tags[(int)$tagId]) === true) {
						$found[(string)$tagId] = $this->tagObject((int)$tagId);
					}
				}

				return $found;
			}
		);
		$manager->method('updateTag')->willReturnCallback(
			function (string $tagId, string $newName, bool $userVisible, bool $userAssignable): void {
				$this->tags[(int)$tagId] = ['name' => $newName, 'assignable' => $userAssignable];
			}
		);
		$manager->method('deleteTags')->willReturnCallback(
			function (array $tagIds): void {
				foreach ($tagIds as $tagId) {
					unset($this->tags[(int)$tagId]);
				}
			}
		);

		$mapper->method('getTagIdsForObjects')->willReturnCallback(
			function (array $objIds, string $objectType): array {
				if (empty($this->assigned[$objectType]) === true) {
					return [];
				}

				return [$objectType => $this->assigned[$objectType]];
			}
		);
		$mapper->method('assignTags')->willReturnCallback(
			function (string $objId, string $objectType, array $tagIds): void {
				foreach ($tagIds as $tagId) {
					$this->assigned[$objectType][] = (int)$tagId;
				}
			}
		);
		$mapper->method('unassignTags')->willReturnCallback(
			function (string $objId, string $objectType, array $tagIds): void {
				$this->assigned[$objectType] = array_values(
					array_diff($this->assigned[$objectType] ?? [], array_map('intval', $tagIds))
				);
			}
		);

		$this->service = new SystemTagCrudService($manager, $mapper);
	}//end setUp()

	/**
	 * A tag object that reads its name and flags from the store when asked.
	 *
	 * @param int $id The tag id.
	 *
	 * @return ISystemTag The tag.
	 */
	private function tagObject(int $id): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn((string)$id);
		$tag->method('getName')->willReturnCallback(fn (): string => $this->tags[$id]['name']);
		$tag->method('isUserAssignable')->willReturnCallback(fn (): bool => $this->tags[$id]['assignable']);
		return $tag;
	}//end tagObject()

	/**
	 * The documented operations create, assign, list, resolve, rename and remove a tag.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-documented-operations-are-available-for-system-tag-management
	 *
	 * @return void
	 */
	public function testTheDocumentedOperationsRunOnALeadSource(): void {
		$tag = $this->service->createOrReuseSystemTag('Website');
		$this->service->assignTag('pipelinq_lead_source', (int)$tag->getId());

		$ids = $this->service->getTagIdsForType('pipelinq_lead_source');
		$this->assertSame([(int)$tag->getId()], $ids);
		$this->assertSame([['id' => (int)$tag->getId(), 'name' => 'Website']], $this->service->resolveTagData($ids));

		$this->service->renameSystemTag((int)$tag->getId(), 'Web form');
		$this->assertSame([['id' => (int)$tag->getId(), 'name' => 'Web form']], $this->service->resolveTagData($ids));

		$this->service->unassignAndCleanup('pipelinq_lead_source', (int)$tag->getId());
		$this->assertSame([], $this->service->getTagIdsForType('pipelinq_lead_source'));
		$this->assertSame([], $this->service->resolveTagData($ids), 'a tag no other type uses is deleted');
	}//end testTheDocumentedOperationsRunOnALeadSource()

	/**
	 * A name used twice gives back the first tag instead of failing.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-documented-operations-are-available-for-system-tag-management
	 *
	 * @return void
	 */
	public function testASecondCreateWithTheSameNameReusesTheTag(): void {
		$first = $this->service->createOrReuseSystemTag('Phone');
		$second = $this->service->createOrReuseSystemTag('Phone');

		$this->assertSame($first->getId(), $second->getId());
		$this->assertCount(1, $this->tags);
	}//end testASecondCreateWithTheSameNameReusesTheTag()

	/**
	 * The listed tags follow the store: an added assignment shows, a removed one is gone,
	 * and a tag the other type still uses survives the removal.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-results-reflect-live-state-for-system-tag-management
	 *
	 * @return void
	 */
	public function testTheListFollowsTheStoreAsItChanges(): void {
		$web = (int)$this->service->createOrReuseSystemTag('Website')->getId();
		$phone = (int)$this->service->createOrReuseSystemTag('Phone')->getId();

		$this->service->assignTag('pipelinq_request_channel', $web);
		$this->assertSame([['id' => $web, 'name' => 'Website']], $this->service->resolveTagData(
			$this->service->getTagIdsForType('pipelinq_request_channel')
		));

		$this->service->assignTag('pipelinq_request_channel', $phone);
		$this->service->assignTag('pipelinq_lead_source', $phone);
		$this->assertSame([$web, $phone], $this->service->getTagIdsForType('pipelinq_request_channel'));

		$this->service->unassignAndCleanup('pipelinq_request_channel', $phone);
		$this->assertSame([$web], $this->service->getTagIdsForType('pipelinq_request_channel'));
		$this->assertSame(
			[['id' => $phone, 'name' => 'Phone']],
			$this->service->resolveTagData($this->service->getTagIdsForType('pipelinq_lead_source')),
			'the lead source still uses Phone, so the tag is kept'
		);
	}//end testTheListFollowsTheStoreAsItChanges()

	/**
	 * Renaming keeps the tag's assignable flag as it is in the store.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-results-reflect-live-state-for-system-tag-management
	 *
	 * @return void
	 */
	public function testARenameKeepsTheStoredAssignableFlag(): void {
		$this->tags[7] = ['name' => 'Walk-in', 'assignable' => true];

		$this->service->renameSystemTag(7, 'Desk');

		$this->assertSame(['name' => 'Desk', 'assignable' => true], $this->tags[7]);
	}//end testARenameKeepsTheStoredAssignableFlag()

	/**
	 * Absent input gives empty results, and renaming a tag that is gone does not throw.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-missing-input-does-not-crash-the-flow-for-system-tag-management
	 *
	 * @return void
	 */
	public function testAbsentInputGivesEmptyResults(): void {
		$this->assertSame([], $this->service->getTagIdsForType('pipelinq_lead_source'));
		$this->assertSame([], $this->service->getTagIdsForType(''));
		$this->assertSame([], $this->service->resolveTagData([]));
		$this->assertSame([], $this->service->resolveTagData([404]));

		$this->service->renameSystemTag(404, 'Ghost');
		$this->assertSame(['name' => 'Ghost', 'assignable' => false], $this->tags[404]);
	}//end testAbsentInputGivesEmptyResults()
}//end class
