<?php

/**
 * The two ZGW exceptions that carry the state a caller needs to recover.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Service\Zgw\ClockSkewException;
use OCA\Pipelinq\Service\Zgw\OptimisticLockException;
use OCA\Pipelinq\Service\Zgw\ZgwException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A stale write and a skewed clock each keep what the caller needs, and both are ZGW exceptions.
 */
#[CoversClass(\OCA\Pipelinq\Service\Zgw\ClockSkewException::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\OptimisticLockException::class)]
class ZgwExceptionCarriersTest extends TestCase {
	/**
	 * An optimistic lock failure keeps both representations and the field in conflict.
	 *
	 * @return void
	 */
	public function testOptimisticLockExceptionKeepsBothRepresentations(): void {
		$e = new OptimisticLockException(
			message: 'changed meanwhile',
			staleRepresentation: ['status' => 'open'],
			freshRepresentation: ['status' => 'closed'],
			conflictingField: 'status',
		);

		$this->assertInstanceOf(expected: ZgwException::class, actual: $e);
		$this->assertSame(expected: 'changed meanwhile', actual: $e->getMessage());
		$this->assertSame(expected: ['status' => 'open'], actual: $e->staleRepresentation);
		$this->assertSame(expected: ['status' => 'closed'], actual: $e->freshRepresentation);
		$this->assertSame(expected: 'status', actual: $e->conflictingField);
	}

	/**
	 * An optimistic lock failure names no field unless one is given.
	 *
	 * @return void
	 */
	public function testOptimisticLockExceptionNamesNoFieldByDefault(): void {
		$e = new OptimisticLockException(message: 'x', staleRepresentation: [], freshRepresentation: []);

		$this->assertSame(expected: '', actual: $e->conflictingField);
	}

	/**
	 * A clock skew failure keeps the observed time and a server time of zero unless given.
	 *
	 * @return void
	 */
	public function testClockSkewExceptionKeepsObservedAndServerTime(): void {
		$withServer    = new ClockSkewException(message: 'skew', observedTime: 1798000000, serverTime: 1798000400);
		$withoutServer = new ClockSkewException(message: 'skew', observedTime: 1798000000);

		$this->assertInstanceOf(expected: ZgwException::class, actual: $withServer);
		$this->assertSame(expected: 'skew', actual: $withServer->getMessage());
		$this->assertSame(expected: 1798000000, actual: $withServer->observedTime);
		$this->assertSame(expected: 1798000400, actual: $withServer->serverTime);
		$this->assertSame(expected: 0, actual: $withoutServer->serverTime);
	}
}
