<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Mcp;

use InvalidArgumentException;
use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Mcp\McpRecordUpdate;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * How a record read and a record save turn failures into MCP envelopes.
 */
#[CoversClass(\OCA\Pipelinq\Mcp\McpRecordUpdate::class)]
#[UsesClass(\OCA\Pipelinq\Mcp\McpAnswer::class)]
class McpRecordUpdateTest extends TestCase {
	/**
	 * The update helper over a real McpAnswer and the given logger.
	 *
	 * @param LoggerInterface|null $logger Logger.
	 *
	 * @return McpRecordUpdate
	 */
	private function update(?LoggerInterface $logger = null): McpRecordUpdate {
		return new McpRecordUpdate(mcp: new McpAnswer(logger: ($logger ?? $this->createStub(LoggerInterface::class))));
	}

	/**
	 * A read failure that is not a not found is an internal error.
	 *
	 * @return void
	 */
	public function testAReadFailureThatIsNotANotFoundIsAnInternalError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq MCP: failed to read lead', ['exception' => 'database gone']);

		$result = $this->update(logger: $logger)->stored(
			find: static fn () => throw new RuntimeException('database gone'),
			subject: 'lead'
		);

		$this->assertSame('internal_error', $result['error']['code']);
	}

	/**
	 * A does not exist failure is not found.
	 *
	 * @return void
	 */
	public function testADoesNotExistFailureIsNotFound(): void {
		$result = $this->update()->stored(
			find: static fn () => throw new DoesNotExistException('gone'),
			subject: 'lead'
		);

		$this->assertSame(['error' => ['code' => 'not_found', 'message' => 'No lead with that id.']], $result);
	}

	/**
	 * A not found message is not found.
	 *
	 * @return void
	 */
	public function testANotFoundMessageIsNotFound(): void {
		$result = $this->update()->stored(
			find: static fn () => throw new RuntimeException('Object NOT FOUND'),
			subject: 'deal'
		);

		$this->assertSame(['error' => ['code' => 'not_found', 'message' => 'No deal with that id.']], $result);
	}

	/**
	 * A found record is returned as an array.
	 *
	 * @return void
	 */
	public function testAFoundRecordIsReturnedAsAnArray(): void {
		$this->assertSame(['id' => 'l1'], $this->update()->stored(find: static fn () => ['id' => 'l1'], subject: 'lead'));
	}

	/**
	 * A save rejected as invalid is invalid arguments.
	 *
	 * @return void
	 */
	public function testASaveRejectedAsInvalidIsInvalidArguments(): void {
		$result = $this->update()->saved(
			save: static fn () => throw new InvalidArgumentException('Bad value'),
			operation: 'update lead'
		);

		$this->assertSame(['error' => ['code' => 'invalid_arguments', 'message' => 'Bad value']], $result);
	}

	/**
	 * A save failure is reported through the operation.
	 *
	 * @return void
	 */
	public function testASaveFailureIsReportedThroughTheOperation(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq MCP: failed to update lead', ['exception' => 'disk full']);

		$result = $this->update(logger: $logger)->saved(
			save: static fn () => throw new RuntimeException('disk full'),
			operation: 'update lead'
		);

		$this->assertSame(
			['error' => ['code' => 'internal_error', 'message' => 'Failed to update lead. See server log for details.']],
			$result
		);
	}

	/**
	 * A successful save returns the record.
	 *
	 * @return void
	 */
	public function testASuccessfulSaveReturnsTheRecord(): void {
		$this->assertSame(['id' => 'l1'], $this->update()->saved(save: static fn () => ['id' => 'l1'], operation: 'update lead'));
	}
}
