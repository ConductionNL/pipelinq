<?php

/**
 * Unit tests for ClockSkewException.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Service\Zgw\ClockSkewException;
use OCA\Pipelinq\Service\Zgw\ZgwException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ClockSkewException.
 */
class ClockSkewExceptionTest extends TestCase {

	/**
	 * The exception carries the message, the time we sent and the server's clock.
	 *
	 * @return void
	 */
	public function testCarriesTheObservedAndTheServerTime(): void {
		$exception = new ClockSkewException(message: 'JWT verlopen', observedTime: 1798362000, serverTime: 1798362400);

		$this->assertSame('JWT verlopen', $exception->getMessage());
		$this->assertSame(1798362000, $exception->observedTime);
		$this->assertSame(1798362400, $exception->serverTime);
	}//end testCarriesTheObservedAndTheServerTime()

	/**
	 * An unknown server clock is zero, and the exception is a ZGW error callers can catch as such.
	 *
	 * @return void
	 */
	public function testAnUnknownServerClockIsZeroAndItIsAZgwException(): void {
		$exception = new ClockSkewException(message: 'JWT nog niet geldig', observedTime: 5);

		$this->assertSame(0, $exception->serverTime);
		$this->assertInstanceOf(ZgwException::class, $exception);
	}//end testAnUnknownServerClockIsZeroAndItIsAZgwException()
}//end class
