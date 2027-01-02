<?php

/**
 * Unit tests for the middleware the Application registers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\AppInfo
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude No behaviour change: pins the CrmPrivilegeMiddleware registration (pipelinq#7053).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Middleware\ApiContractMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\ParameterRangeMiddleware;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(Application::class)]
class ApplicationMiddlewareRegistrationTest extends TestCase {

	/**
	 * CrmPrivilegeMiddleware is registered, so a method marked #[CrmPrivileged] is refused before it runs.
	 *
	 * @return void
	 */
	public function testTheCrmPrivilegeMiddlewareIsRegistered(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(
			static function (string $class) use (&$registered): void {
				$registered[] = $class;
			}
		);

		$register = new ReflectionMethod(objectOrMethod: Application::class, method: 'registerContractsAndBindings');
		// The constructor boots Nextcloud's server container, which a unit test has not got.
		$app = (new ReflectionClass(objectOrClass: Application::class))->newInstanceWithoutConstructor();
		$register->invoke($app, $context);

		$this->assertContains(needle: CrmPrivilegeMiddleware::class, haystack: $registered);
		$this->assertSame(
			expected: [ApiContractMiddleware::class, ParameterRangeMiddleware::class, CrmPrivilegeMiddleware::class],
			actual: array_values(array: array_intersect($registered, [ApiContractMiddleware::class, ParameterRangeMiddleware::class, CrmPrivilegeMiddleware::class]))
		);
	}//end testTheCrmPrivilegeMiddlewareIsRegistered()
}//end class
