<?php

/**
 * Unit tests for ArticleMoveService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-12-07-marketing-articles-move-to-portaliq/specs/marketing-articles/spec.md#requirement-existing-pipelinq-articles-move-to-portaliq-once
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Marketing\ArticleMoveService;
use OCA\Pipelinq\Service\Marketing\PortaliqArticleStore;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryRegisters;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The move copies every article once, rewrites the references and reports.
 */
class ArticleMoveServiceTest extends TestCase {

	/**
	 * pipelinq's register.
	 *
	 * @var InMemoryListObjectStore
	 */
	private InMemoryListObjectStore $pipelinq;

	/**
	 * portaliq's register.
	 *
	 * @var InMemoryRegisters
	 */
	private InMemoryRegisters $portaliq;

	/**
	 * Set up three pipelinq articles, a template naming one by slug and a
	 * social post naming another by id.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->pipelinq = new InMemoryListObjectStore(
			[
				'article' => [
					['uuid' => 'old-1', 'title' => 'Lente', 'slug' => 'lente', 'body' => '## Lente', 'status' => 'published', 'author' => 'marieke', 'publishedAt' => '2026-03-01T09:00:00+00:00', 'agentAuthored' => false, 'tags' => ['seizoen'], 'heroImage' => 'app:pipelinq/marketing/lente.jpg'],
					['uuid' => 'old-2', 'title' => 'Zomer', 'slug' => 'zomer', 'status' => 'draft'],
					['uuid' => 'old-3', 'title' => 'Herfst', 'slug' => 'herfst', 'status' => 'archived'],
				],
				'campaignTemplate' => [
					['uuid' => 't1', 'name' => 'Nieuwsbrief', 'articleIds' => ['lente', 'unknown']],
					['uuid' => 't2', 'name' => 'Zonder artikelen', 'articleIds' => []],
				],
				'socialPost' => [
					['uuid' => 's1', 'body' => 'Zomer!', 'articleId' => 'old-2'],
				],
			]
		);
		$this->portaliq = new InMemoryRegisters();
	}//end setUp()

	/**
	 * Running the move twice moves nothing the second time (the spec scenario).
	 *
	 * @return void
	 */
	public function testRunningTheMoveTwiceMovesNothingTheSecondTime(): void {
		$first  = $this->move(installed: true)->run();
		$second = $this->move(installed: true)->run();

		$moved = $this->portaliq->rowsOf(register: 'portaliq', schema: 'article');
		$this->assertSame(['pipelinq:old-1', 'pipelinq:old-2', 'pipelinq:old-3'], array_column($moved, 'legacyRef'));
		$this->assertSame(['status' => 'done', 'moved' => 3, 'alreadyMoved' => 0, 'failed' => 0, 'references' => 2, 'renamedSlugs' => []], $first);
		$this->assertSame(['status' => 'done', 'moved' => 0, 'alreadyMoved' => 3, 'failed' => 0, 'references' => 0, 'renamedSlugs' => []], $second);

		$byLegacy = array_column($moved, 'uuid', 'legacyRef');
		$this->assertSame([$byLegacy['pipelinq:old-1'], 'unknown'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds']);
		$this->assertSame($byLegacy['pipelinq:old-2'], $this->pipelinq->find(schemaSlug: 'socialPost', id: 's1')['articleId']);
		$this->assertSame($byLegacy['pipelinq:old-3'], $this->pipelinq->find(schemaSlug: 'article', id: 'old-3')['migratedTo']);
		$this->assertSame(1, ($this->pipelinq->writes['campaignTemplate'] ?? 0));
	}//end testRunningTheMoveTwiceMovesNothingTheSecondTime()

	/**
	 * Every listed property is copied, and nothing else.
	 *
	 * @return void
	 */
	public function testEveryPropertyIsCopied(): void {
		$this->move(installed: true)->run();

		$copy = $this->portaliq->rowsOf(register: 'portaliq', schema: 'article')[0];
		unset($copy['uuid']);
		$this->assertSame(
			['title' => 'Lente', 'slug' => 'lente', 'body' => '## Lente', 'heroImage' => 'app:pipelinq/marketing/lente.jpg', 'tags' => ['seizoen'], 'status' => 'published', 'author' => 'marieke', 'publishedAt' => '2026-03-01T09:00:00+00:00', 'agentAuthored' => false, 'legacyRef' => 'pipelinq:old-1'],
			$copy
		);
	}//end testEveryPropertyIsCopied()

	/**
	 * A slug portaliq already holds gets the suffix and the report names it.
	 *
	 * @return void
	 */
	public function testACollidingSlugGetsTheSuffix(): void {
		$this->portaliq->put(register: 'portaliq', schema: 'article', row: ['uuid' => 'own', 'title' => 'Eigen', 'slug' => 'zomer']);

		$result = $this->move(installed: true)->run();

		$this->assertSame(['zomer'], $result['renamedSlugs']);
		$this->assertSame(['zomer', 'lente', 'zomer-pipelinq', 'herfst'], array_column($this->portaliq->rowsOf(register: 'portaliq', schema: 'article'), 'slug'));
	}//end testACollidingSlugGetsTheSuffix()

	/**
	 * Without portaliq nothing is read, copied or rewritten.
	 *
	 * @return void
	 */
	public function testWithoutPortaliqNothingMoves(): void {
		$result = $this->move(installed: false)->run();

		$this->assertSame(['status' => 'portaliq-missing', 'moved' => 0, 'alreadyMoved' => 0, 'failed' => 0, 'references' => 0, 'renamedSlugs' => []], $result);
		$this->assertSame([], $this->portaliq->saves);
		$this->assertSame([], $this->pipelinq->writes);
	}//end testWithoutPortaliqNothingMoves()

	/**
	 * Without portaliq's register nothing moves either.
	 *
	 * @return void
	 */
	public function testWithoutTheArticleSchemaNothingMoves(): void {
		$this->portaliq->missing = ['portaliq'];

		$this->assertSame('portaliq-missing', $this->move(installed: true)->run()['status']);
		$this->assertSame([], $this->pipelinq->writes);
	}//end testWithoutTheArticleSchemaNothingMoves()

	/**
	 * A refused copy is counted as failed, its article is not marked and its
	 * references are left alone.
	 *
	 * @return void
	 */
	public function testARefusedCopyIsCountedAndLeavesTheReferences(): void {
		$this->portaliq->failingSaves = ['portaliq'];

		$result = $this->move(installed: true)->run();

		$this->assertSame(['failures', 0, 3], [$result['status'], $result['moved'], $result['failed']]);
		$this->assertSame(['lente', 'unknown'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds']);
		$this->assertArrayNotHasKey('migratedTo', $this->pipelinq->find(schemaSlug: 'article', id: 'old-1'));
	}//end testARefusedCopyIsCountedAndLeavesTheReferences()

	/**
	 * An article without an id is not moved or counted, and an article whose
	 * `@self` is not a block is still moved under its own identities.
	 *
	 * @return void
	 */
	public function testAnArticleWithoutAnIdIsSkippedAndABrokenSelfIsIgnored(): void {
		$this->pipelinq->rows['article']['no-id'] = ['title' => 'Winter', 'slug' => 'winter'];
		$this->pipelinq->rows['article']['old-1']['@self'] = 'not-a-block';

		$result = $this->move(installed: true)->run();

		$this->assertSame([3, 0, 2], [$result['moved'], $result['failed'], $result['references']]);
		$this->assertSame(['lente', 'zomer', 'herfst'], array_column($this->portaliq->rowsOf(register: 'portaliq', schema: 'article'), 'slug'));
		$moved = $this->pipelinq->find(schemaSlug: 'article', id: 'old-1');
		$this->assertArrayNotHasKey('@self', $moved);
		$this->assertSame($moved['migratedTo'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds'][0]);
	}//end testAnArticleWithoutAnIdIsSkippedAndABrokenSelfIsIgnored()

	/**
	 * A reference the store refuses to rewrite is not counted and stays as it was.
	 *
	 * @return void
	 */
	public function testARefusedReferenceRewriteIsNotCounted(): void {
		$refusing = new class extends InMemoryListObjectStore {
			/**
			 * Refuse every template write; keep the rest.
			 *
			 * @param string               $schemaSlug The schema.
			 * @param array<string, mixed> $payload    The row.
			 * @param string|null          $id         The id when updating.
			 *
			 * @return array<string, mixed>|null
			 */
			public function save(string $schemaSlug, array $payload, ?string $id = null): ?array {
				if ($schemaSlug === 'campaignTemplate') {
					return null;
				}

				return parent::save(schemaSlug: $schemaSlug, payload: $payload, id: $id);
			}//end save()
		};
		$refusing->rows = $this->pipelinq->rows;
		$this->pipelinq = $refusing;

		$result = $this->move(installed: true)->run();

		$this->assertSame(['done', 3, 1], [$result['status'], $result['moved'], $result['references']]);
		$this->assertSame(['lente', 'unknown'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds']);
	}//end testARefusedReferenceRewriteIsNotCounted()

	/**
	 * A published article is created as a draft and then moved to published in
	 * one more save, keeping publishedAt; a draft is created in one save.
	 *
	 * @return void
	 */
	public function testAPublishedArticleIsCreatedAsDraftThenMovedAndADraftIsOneSave(): void {
		$this->portaliq = $this->lifecycleRegisters();

		$result = $this->move(installed: true)->run();

		$this->assertSame(['done', 3, 0], [$result['status'], $result['moved'], $result['failed']]);
		$this->assertSame(
			[
				['pipelinq:old-1', 'draft', false],
				['pipelinq:old-1', 'published', true],
				['pipelinq:old-2', 'draft', false],
				['pipelinq:old-3', 'draft', false],
				['pipelinq:old-3', 'archived', true],
			],
			$this->portaliq->written
		);

		$byLegacy = array_column($this->portaliq->rowsOf(register: 'portaliq', schema: 'article'), null, 'legacyRef');
		$this->assertCount(3, $byLegacy);
		$this->assertSame(['published', '2026-03-01T09:00:00+00:00', 'lente'], [$byLegacy['pipelinq:old-1']['status'], $byLegacy['pipelinq:old-1']['publishedAt'], $byLegacy['pipelinq:old-1']['slug']]);
		$this->assertSame('draft', $byLegacy['pipelinq:old-2']['status']);
		$this->assertSame('archived', $byLegacy['pipelinq:old-3']['status']);
	}//end testAPublishedArticleIsCreatedAsDraftThenMovedAndADraftIsOneSave()

	/**
	 * A refused move to the status counts as failed and leaves the article
	 * unmarked; the next run moves the draft copy on instead of skipping it.
	 *
	 * @return void
	 */
	public function testARefusedMoveCountsAsFailedAndARerunFinishesIt(): void {
		$this->portaliq = $this->lifecycleRegisters();
		$this->portaliq->refuseMoves = true;

		$first = $this->move(installed: true)->run();

		$this->assertSame(['failures', 1, 2], [$first['status'], $first['moved'], $first['failed']]);
		$this->assertArrayNotHasKey('migratedTo', $this->pipelinq->find(schemaSlug: 'article', id: 'old-1'));
		$this->assertSame(['lente', 'unknown'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds']);

		$this->portaliq->refuseMoves = false;
		$second = $this->move(installed: true)->run();

		$this->assertSame(['done', 2, 1, 0], [$second['status'], $second['moved'], $second['alreadyMoved'], $second['failed']]);
		$byLegacy = array_column($this->portaliq->rowsOf(register: 'portaliq', schema: 'article'), null, 'legacyRef');
		$this->assertCount(3, $byLegacy);
		$this->assertSame(['published', 'draft', 'archived'], array_column($byLegacy, 'status'));
		$this->assertSame($byLegacy['pipelinq:old-1']['uuid'], $this->pipelinq->find(schemaSlug: 'article', id: 'old-1')['migratedTo']);
		$this->assertSame([$byLegacy['pipelinq:old-1']['uuid'], 'unknown'], $this->pipelinq->find(schemaSlug: 'campaignTemplate', id: 't1')['articleIds']);

		$third = $this->move(installed: true)->run();
		$this->assertSame([0, 3, 0], [$third['moved'], $third['alreadyMoved'], $third['failed']]);
	}//end testARefusedMoveCountsAsFailedAndARerunFinishesIt()

	/**
	 * portaliq's register with the article lifecycle's create rule: a new
	 * article starts as a draft, and a move to another status can be refused.
	 *
	 * @return InMemoryRegisters
	 */
	private function lifecycleRegisters(): InMemoryRegisters {
		return new class extends InMemoryRegisters {
			/**
			 * Every article write: legacyRef, status, and whether it was an update.
			 *
			 * @var array<int, array{0: string, 1: string, 2: bool}>
			 */
			public array $written = [];

			/**
			 * Whether an update that changes the status is refused.
			 *
			 * @var bool
			 */
			public bool $refuseMoves = false;

			/**
			 * Refuse a create outside `draft` and, when asked, every move.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The target register, schema and uuid.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed> The stored row.
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				$update = ($options->uuid !== null);
				$status = (string)($object['status'] ?? '');
				if ($update === false && $status !== '' && $status !== 'draft') {
					throw new RuntimeException('A new object starts in "draft"; "'.$status.'" cannot be set when it is created.');
				}

				if ($update === true && $this->refuseMoves === true) {
					throw new RuntimeException('move refused');
				}

				$this->written[] = [(string)($object['legacyRef'] ?? ''), $status, $update];
				return parent::saveObject(object: $object, options: $options, _rbac: $_rbac, _multitenancy: $_multitenancy);
			}//end saveObject()
		};
	}//end lifecycleRegisters()

	/**
	 * The move over the two registers.
	 *
	 * @param bool $installed Whether portaliq is installed.
	 *
	 * @return ArticleMoveService The move.
	 */
	private function move(bool $installed): ArticleMoveService {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $installed === true && $app === 'portaliq');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->portaliq);

		return new ArticleMoveService($this->pipelinq, new PortaliqArticleStore($container, $apps, new NullLogger()), new NullLogger());
	}//end move()
}//end class
