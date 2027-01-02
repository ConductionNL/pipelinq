<?php

/**
 * Unit tests for RegisterResolverService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/pipelinq-or-register-resolver/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RegisterResolverService.
 */
class RegisterResolverServiceTest extends TestCase {
	/**
	 * The app config mock.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(type: IAppConfig::class);
	}//end setUp()

	/**
	 * Test that resolve returns the configured register id.
	 *
	 * @return void
	 */
	public function testResolveReturnsConfiguredRegisterId(): void {
		$this->appConfig
			->method('getValueString')
			->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([Application::APP_ID, 'register', ''], array_slice($args, 0, count([Application::APP_ID, 'register', '']))) ?? 'reg-42'));

		$service = new RegisterResolverService(appConfig: $this->appConfig);

		$this->assertSame('reg-42', $service->resolve('skill'));
	}//end testResolveReturnsConfiguredRegisterId()

	/**
	 * Test that resolve returns an empty string fallback when unconfigured.
	 *
	 * @return void
	 */
	public function testResolveReturnsEmptyFallbackWhenUnconfigured(): void {
		$this->appConfig
			->method('getValueString')
			->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([Application::APP_ID, 'register', ''], array_slice($args, 0, count([Application::APP_ID, 'register', '']))) ?? ''));

		$service = new RegisterResolverService(appConfig: $this->appConfig);

		$this->assertSame('', $service->resolve('contact'));
	}//end testResolveReturnsEmptyFallbackWhenUnconfigured()

	/**
	 * Test that every logical name resolves to the same instance-scoped register id.
	 *
	 * Behaviour parity: the prior code read the same `register` app-config key
	 * regardless of the consumer, so the resolver must too.
	 *
	 * @return void
	 */
	public function testAllLogicalNamesResolveToSameRegister(): void {
		$this->appConfig
			->method('getValueString')
			->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([Application::APP_ID, 'register', ''], array_slice($args, 0, count([Application::APP_ID, 'register', '']))) ?? 'reg-shared'));

		$service = new RegisterResolverService(appConfig: $this->appConfig);

		$this->assertSame('reg-shared', $service->resolve('skill'));
		$this->assertSame('reg-shared', $service->resolve('contact'));
	}//end testAllLogicalNamesResolveToSameRegister()

	/**
	 * Test that resolve memoises the result per request (reads app-config once per name).
	 *
	 * @return void
	 */
	public function testResolveMemoisesPerLogicalName(): void {
		// The same logical name must hit app-config exactly once, even across
		// repeated resolve() calls within a request.
		$this->appConfig
			->expects($this->once())
			->method('getValueString')
			->with(Application::APP_ID, 'register', '')
			->willReturn('reg-cached');

		$service = new RegisterResolverService(appConfig: $this->appConfig);

		$first = $service->resolve('skill');
		$second = $service->resolve('skill');

		$this->assertSame('reg-cached', $first);
		$this->assertSame($first, $second);
	}//end testResolveMemoisesPerLogicalName()

	/**
	 * Test that an unconfigured answer is not memoised, so a register written
	 * later in the same process (the install's register import) is found.
	 *
	 * @return void
	 */
	public function testResolveReadsAgainWhileUnconfigured(): void {
		$this->appConfig
			->expects($this->exactly(count: 3))
			->method('getValueString')
			->with(Application::APP_ID, 'register', '')
			->willReturnOnConsecutiveCalls('', 'reg-imported', 'reg-changed');

		$service = new RegisterResolverService(appConfig: $this->appConfig);

		$this->assertSame(expected: '', actual: $service->resolve('party'));
		$this->assertSame(expected: 'reg-imported', actual: $service->resolve('party'));
		$this->assertSame(expected: 'reg-imported', actual: $service->resolve('party'));
		$this->assertSame(expected: 'reg-changed', actual: $service->resolve('contact'));
	}//end testResolveReadsAgainWhileUnconfigured()

	// testFlushClearsCache was removed with RegisterResolverService::flush().
	// The method was documented as "primarily for tests" and had no production
	// caller in any of the service's five consumers; the memo it cleared is
	// request-scoped, so nothing outlives the request that would need clearing.
}//end class
