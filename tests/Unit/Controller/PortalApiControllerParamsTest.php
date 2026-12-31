<?php

/**
 * PortalApiController: the typed request-body readers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PortalApiController;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The string and int readers over a scripted request body.
 */
#[CoversClass(\OCA\Pipelinq\Controller\PortalApiController::class)]
class PortalApiControllerParamsTest extends TestCase {

	/**
	 * A concrete portal controller exposing the readers, over the given body.
	 *
	 * @param array<string, mixed> $body The request body.
	 *
	 * @return PortalApiController
	 */
	private function controller(array $body): PortalApiController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($body): mixed {
				if (array_key_exists($key, $body) === true) {
					return $body[$key];
				}

				return $default;
			}
		);
		$guard  = $this->createMock(PortalRequestGuardInterface::class);
		$logger = $this->createMock(LoggerInterface::class);

		return new class ($request, $guard, $logger) extends PortalApiController {
			/**
			 * The string reader.
			 *
			 * @param string $name    The field.
			 * @param string $default The default.
			 *
			 * @return string
			 */
			public function str(string $name, string $default = ''): string {
				return $this->strParam(name: $name, default: $default);
			}//end str()

			/**
			 * The int reader.
			 *
			 * @param string $name    The field.
			 * @param int    $default The default.
			 *
			 * @return int
			 */
			public function int(string $name, int $default = 0): int {
				return $this->intParam(name: $name, default: $default);
			}//end int()
		};
	}//end controller()

	/**
	 * Strings are trimmed; anything else answers the default.
	 *
	 * @return void
	 */
	public function testTheStringReader(): void {
		$controller = $this->controller(body: ['name' => '  Anna ', 'list' => ['x'], 'number' => 5]);

		$this->assertSame('Anna', $controller->str(name: 'name'));
		$this->assertSame('fallback', $controller->str(name: 'list', default: 'fallback'));
		$this->assertSame('fallback', $controller->str(name: 'number', default: 'fallback'));
		$this->assertSame('', $controller->str(name: 'absent'));
	}//end testTheStringReader()

	/**
	 * Numeric values become ints; anything else answers the default.
	 *
	 * @return void
	 */
	public function testTheIntReader(): void {
		$controller = $this->controller(body: ['page' => '3', 'size' => 'many', 'list' => [1]]);

		$this->assertSame(3, $controller->int(name: 'page'));
		$this->assertSame(25, $controller->int(name: 'size', default: 25));
		$this->assertSame(7, $controller->int(name: 'list', default: 7));
		$this->assertSame(0, $controller->int(name: 'absent'));
	}//end testTheIntReader()
}//end class
