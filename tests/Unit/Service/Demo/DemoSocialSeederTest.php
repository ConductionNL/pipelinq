<?php

/**
 * Unit tests for DemoSocialSeeder.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\Demo\DemoSeedValues;
use OCA\Pipelinq\Service\Demo\DemoSocialSeeder;
use OCA\Pipelinq\Service\Marketing\ListObjectStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for DemoSocialSeeder.
 */
#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoSocialSeeder::class)]
#[UsesClass(\OCA\Pipelinq\Service\Demo\DemoSeedValues::class)]
#[UsesClass(\OCA\Pipelinq\Service\Demo\DemoSocialSection::class)]
class DemoSocialSeederTest extends TestCase {
	/**
	 * Mocked object store.
	 *
	 * @var ListObjectStore&MockObject
	 */
	private ListObjectStore $store;

	/**
	 * The seeder under test.
	 *
	 * @var DemoSocialSeeder
	 */
	private DemoSocialSeeder $seeder;

	/**
	 * Set up the seeder over a mocked store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(ListObjectStore::class);
		$this->seeder = new DemoSocialSeeder(store: $this->store, values: new DemoSeedValues());
	}//end setUp()

	/**
	 * An empty social section seeds nothing and never touches the store.
	 *
	 * @return void
	 */
	public function testSeedEmptySectionReturnsZeroCounts(): void {
		$this->store->expects($this->never())->method('schemaSlug');
		$this->store->expects($this->never())->method('save');

		$this->assertSame(
			['accounts' => 0, 'posts' => 0, 'publications' => 0, 'skipped' => 0],
			$this->seeder->seed([])
		);
	}//end testSeedEmptySectionReturnsZeroCounts()

	/**
	 * An empty social section removes nothing and never touches the store.
	 *
	 * @return void
	 */
	public function testRemoveEmptySectionReturnsZeroCounts(): void {
		$this->store->expects($this->never())->method('schemaSlug');
		$this->store->expects($this->never())->method('delete');

		$this->assertSame(
			['accounts' => 0, 'posts' => 0, 'publications' => 0],
			$this->seeder->remove([])
		);
	}//end testRemoveEmptySectionReturnsZeroCounts()

	/**
	 * An account that already exists is skipped, yet its id still links the
	 * publication that names it.
	 *
	 * @return void
	 */
	public function testSeedSkipsExistingAccountButLinksItsId(): void {
		$this->store->method('schemaSlug')->willReturnArgument(1);
		$this->store->method('findAll')->willReturnCallback(
			static fn (string $schemaSlug): array => [
				'socialAccount' => [['id' => 'acc-1', 'displayName' => '[Demo] Acme']],
			][$schemaSlug] ?? []
		);
		$this->store->method('idOf')->willReturnCallback(
			static fn (?array $payload): string => (string)($payload['id'] ?? '')
		);

		$saved = [];
		$this->store->method('save')->willReturnCallback(
			static function (string $schemaSlug, array $payload) use (&$saved): array {
				$saved[] = [$schemaSlug, $payload];
				return ['id' => 'new-'.count($saved)] + $payload;
			}
		);

		$counts = $this->seeder->seed(
			[
				'accounts'     => [['key' => 'acme', 'data' => ['displayName' => '[Demo] Acme', 'network' => 'linkedin']]],
				'posts'        => [['key' => 'p1', 'accountKeys' => ['acme'], 'data' => ['title' => '[Demo] Post']]],
				'publications' => [['postKey' => 'p1', 'accountKey' => 'acme', 'data' => ['status' => 'draft']]],
			]
		);

		$this->assertSame(['accounts' => 0, 'posts' => 1, 'publications' => 1, 'skipped' => 1], $counts);
		$this->assertSame(['acc-1'], $saved[0][1]['accountIds']);
		$this->assertSame('acc-1', $saved[1][1]['accountId']);
		$this->assertSame('linkedin', $saved[1][1]['network']);
	}//end testSeedSkipsExistingAccountButLinksItsId()

	/**
	 * A post names accounts by key; a key that no seeded account carries links nothing.
	 *
	 * @return void
	 */
	public function testAPostLinksOnlyTheAccountsItsKeysResolveTo(): void {
		$this->store->method('schemaSlug')->willReturnArgument(1);
		$this->store->method('findAll')->willReturnCallback(
			static fn (string $schemaSlug): array => [
				'socialAccount' => [['id' => 'acc-1', 'displayName' => '[Demo] Acme']],
			][$schemaSlug] ?? []
		);
		$this->store->method('idOf')->willReturnCallback(
			static fn (?array $payload): string => (string)($payload['id'] ?? '')
		);

		$saved = [];
		$this->store->method('save')->willReturnCallback(
			static function (string $schemaSlug, array $payload) use (&$saved): array {
				$saved[] = [$schemaSlug, $payload];
				return ['id' => 'new-'.count($saved)] + $payload;
			}
		);

		$this->seeder->seed(
			[
				'accounts' => [['key' => 'acme', 'data' => ['displayName' => '[Demo] Acme', 'network' => 'linkedin']]],
				'posts'    => [['key' => 'p1', 'accountKeys' => ['missing', 'acme'], 'data' => ['title' => '[Demo] Post']]],
			]
		);

		$this->assertSame(['acc-1'], $saved[0][1]['accountIds']);
	}//end testAPostLinksOnlyTheAccountsItsKeysResolveTo()
}//end class
