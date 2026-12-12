<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Middleware;

use OCA\Pipelinq\Middleware\ParameterRangeMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ParameterOutOfRangeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ParameterRangeMiddleware::class)]
class ParameterRangeMiddlewareTest extends TestCase {

	public function testAnOutOfRangeParameterIsA400NamingTheRange(): void {
		$response = (new ParameterRangeMiddleware())->afterException(
			$this->createMock(Controller::class),
			'index',
			new ParameterOutOfRangeException('limit', 1000, 1, 500)
		);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'parameter_out_of_range', 'parameter' => 'limit', 'value' => 1000, 'min' => 1, 'max' => 500],
			$response->getData()
		);
	}

	public function testEveryOtherExceptionIsLeftAlone(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('boom');

		(new ParameterRangeMiddleware())->afterException($this->createMock(Controller::class), 'index', new RuntimeException('boom'));
	}
}
