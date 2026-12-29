<?php

/**
 * Unit tests for HaalCentraalException.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\HaalCentraalException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The exception carries the HTTP status and the BRP correlation id it was given.
 */
#[CoversClass(\OCA\Pipelinq\Service\HaalCentraalException::class)]
class HaalCentraalExceptionTest extends TestCase {

	/**
	 * Status, correlation id, message and previous are all kept.
	 *
	 * @return void
	 */
	public function testCarriesStatusAndCorrelationId(): void {
		$previous  = new RuntimeException('timeout');
		$exception = new HaalCentraalException(message: 'BRP unavailable', statusCode: 503, correlationId: 'corr-42', previous: $previous);

		$this->assertSame(503, $exception->getStatusCode());
		$this->assertSame(503, $exception->getCode());
		$this->assertSame('corr-42', $exception->getCorrelationId());
		$this->assertSame('BRP unavailable', $exception->getMessage());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testCarriesStatusAndCorrelationId()

	/**
	 * Without a correlation id the exception says there is none.
	 *
	 * @return void
	 */
	public function testCorrelationIdDefaultsToNull(): void {
		$exception = new HaalCentraalException(message: 'Bad request', statusCode: 400);

		$this->assertNull($exception->getCorrelationId());
		$this->assertSame(400, $exception->getStatusCode());
	}//end testCorrelationIdDefaultsToNull()
}//end class
