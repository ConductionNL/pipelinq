<?php

/**
 * Unit tests for HandoverNodeItems.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\Pipelinq\Flow\HandoverNodeItems;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The item helpers shared by the hand-over nodes.
 */
#[CoversClass(\OCA\Pipelinq\Flow\HandoverNodeItems::class)]
class HandoverNodeItemsTest extends TestCase {

	/**
	 * A record is the item's json, the item itself, or empty for a non-array.
	 *
	 * @return void
	 */
	public function testRecord(): void {
		$this->assertSame([], HandoverNodeItems::record(item: 'scalar'));
		$this->assertSame(['a' => 1], HandoverNodeItems::record(item: ['json' => ['a' => 1], 'binary' => []]));
		$this->assertSame(['a' => 1], HandoverNodeItems::record(item: ['a' => 1]));
	}//end testRecord()

	/**
	 * The id prefers @self.id, then id, then uuid, else ''.
	 *
	 * @return void
	 */
	public function testId(): void {
		$this->assertSame('s1', HandoverNodeItems::itemId(item: ['json' => ['@self' => ['id' => 's1'], 'id' => 'i1']]));
		$this->assertSame('i1', HandoverNodeItems::itemId(item: ['@self' => ['id' => ''], 'id' => 'i1', 'uuid' => 'u1']));
		$this->assertSame('u1', HandoverNodeItems::itemId(item: ['@self' => 'x', 'id' => '', 'uuid' => 'u1']));
		$this->assertSame('7', HandoverNodeItems::itemId(item: ['id' => 7]));
		$this->assertSame('', HandoverNodeItems::itemId(item: ['id' => ['nested']]));
		$this->assertSame('', HandoverNodeItems::itemId(item: null));
	}//end testId()

	/**
	 * A success answers the body; a failure throws its reason.
	 *
	 * @return void
	 */
	public function testSucceeded(): void {
		$this->assertSame(['ok' => true], HandoverNodeItems::succeeded(result: ['status' => 201, 'body' => ['ok' => true]]));

		$reasons = [
			['body' => ['message' => 'm', 'reason' => 'r'], 'want' => 'm'],
			['body' => ['reason' => 'r', 'status' => 's'], 'want' => 'r'],
			['body' => ['status' => 'conflict'], 'want' => 'conflict'],
			['body' => [], 'want' => 'failed'],
		];
		foreach ($reasons as $case) {
			try {
				HandoverNodeItems::succeeded(result: ['status' => 300, 'body' => $case['body']]);
				$this->fail('a failed hand-over must throw');
			} catch (RuntimeException $e) {
				$this->assertSame($case['want'], $e->getMessage());
			}
		}
	}//end testSucceeded()

	/**
	 * Fields land on the json of a wrapped item, or on the bare record.
	 *
	 * @return void
	 */
	public function testWith(): void {
		$this->assertSame(
			['json' => ['a' => 1, 'b' => 2], 'binary' => []],
			HandoverNodeItems::with(item: ['json' => ['a' => 1], 'binary' => []], fields: ['b' => 2])
		);
		$this->assertSame(['a' => 3, 'b' => 2], HandoverNodeItems::with(item: ['a' => 1], fields: ['a' => 3, 'b' => 2]));
		$this->assertSame(['b' => 2], HandoverNodeItems::with(item: 'scalar', fields: ['b' => 2]));
	}//end testWith()
}//end class
