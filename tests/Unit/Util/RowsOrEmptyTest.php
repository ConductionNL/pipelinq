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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Rows are read through a fetch; a failing fetch logs a warning and gives no rows.
 */
#[CoversClass(\OCA\Pipelinq\Util\RowsOrEmpty::class)]
class RowsOrEmptyTest extends TestCase {

	/**
	 * A host over the given logger whose toArray reads an object's `id`.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function host(LoggerInterface $logger): object {
		return new class($logger) {
			use RowsOrEmpty;

			/**
			 * The logger the trait reads.
			 *
			 * @param LoggerInterface $logger The logger.
			 *
			 * @return void
			 */
			public function __construct(private readonly LoggerInterface $logger) {
			}

			/**
			 * The row of one object.
			 *
			 * @param object $object The object.
			 *
			 * @return array
			 */
			public function toArray(object $object): array {
				return ['id' => $object->id];
			}

			/**
			 * The rows the fetch gives.
			 *
			 * @param callable $fetch The fetch.
			 * @param array $context = [] The ].
			 *
			 * @return array
			 */
			public function rows(callable $fetch, array $context = []): array {
				return $this->rowsOrEmpty(fetch: $fetch, failure: 'Fetch failed', context: $context);
			}
		};
	}//end host()

	/**
	 * Every fetched object becomes a row, in order.
	 *
	 * @return void
	 */
	public function testEveryFetchedObjectBecomesARow(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$rows = $this->host(logger: $logger)->rows(fetch: static fn (): array => [(object) ['id' => 'a'], (object) ['id' => 'b']]);

		$this->assertSame(expected: [['id' => 'a'], ['id' => 'b']], actual: $rows);
	}//end testEveryFetchedObjectBecomesARow()

	/**
	 * A fetch that returns nothing gives no rows, quietly.
	 *
	 * @return void
	 */
	public function testANullFetchGivesNoRows(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame(expected: [], actual: $this->host(logger: $logger)->rows(fetch: static fn (): ?array => null));
	}//end testANullFetchGivesNoRows()

	/**
	 * A failing fetch gives no rows and logs the failure with its context and message.
	 *
	 * @return void
	 */
	public function testAFailingFetchLogsAndGivesNoRows(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Fetch failed', ['schema' => 'ticket', 'exception' => 'register unreachable']);

		$fetch = static function (): array {
			throw new \RuntimeException('register unreachable');
		};

		$this->assertSame(expected: [], actual: $this->host(logger: $logger)->rows(fetch: $fetch, context: ['schema' => 'ticket']));
	}//end testAFailingFetchLogsAndGivesNoRows()
}//end class
