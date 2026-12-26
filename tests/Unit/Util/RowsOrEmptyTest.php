<?php

/**
 * Behavioural tests for the RowsOrEmpty trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\RowsOrEmpty;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A fetch becomes a list of arrays; a failing fetch logs and gives an empty list.
 *
 * @covers \OCA\Pipelinq\Util\RowsOrEmpty
 */
class RowsOrEmptyTest extends TestCase {

	/**
	 * Build a host of the trait over the given logger.
	 *
	 * @param LoggerInterface $logger The logger the trait warns on.
	 *
	 * @return object A host exposing rowsOrEmpty() as run().
	 */
	private function host(LoggerInterface $logger): object {
		return new class($logger) {
			use RowsOrEmpty;

			public function __construct(private LoggerInterface $logger) {
			}

			public function toArray(object $object): array {
				return ['id' => $object->id];
			}

			public function run(callable $fetch, array $context=[]): array {
				return $this->rowsOrEmpty(fetch: $fetch, failure: 'Fetch failed', context: $context);
			}
		};
	}//end host()

	/**
	 * Each fetched object is converted in order.
	 *
	 * @return void
	 */
	public function testFetchedObjectsAreConvertedInOrder(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$rows = $this->host(logger: $logger)->run(
			fetch: static fn(): array => [(object) ['id' => 'a'], (object) ['id' => 'b']]
		);

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $rows);
	}//end testFetchedObjectsAreConvertedInOrder()

	/**
	 * A null result is an empty list and logs nothing.
	 *
	 * @return void
	 */
	public function testNullResultIsEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame([], $this->host(logger: $logger)->run(fetch: static fn() => null));
	}//end testNullResultIsEmpty()

	/**
	 * A throwing fetch logs the context and the message, and gives an empty list.
	 *
	 * @return void
	 */
	public function testFailingFetchLogsAndIsEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'Fetch failed',
				['register' => 'r1', 'exception' => 'boom']
			);

		$rows = $this->host(logger: $logger)->run(
			fetch: static function (): array {
				throw new \RuntimeException('boom');
			},
			context: ['register' => 'r1']
		);

		$this->assertSame([], $rows);
	}//end testFailingFetchLogsAndIsEmpty()
}//end class
