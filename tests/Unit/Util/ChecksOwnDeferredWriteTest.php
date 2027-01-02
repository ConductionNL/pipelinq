<?php

/**
 * Behavioural tests for the ChecksOwnDeferredWrite trait.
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

use OCA\Pipelinq\Listener\DeferredWorkGuard;
use OCA\Pipelinq\Util\ChecksOwnDeferredWrite;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A listener is told its write is its own only while its own deferred pass holds the object.
 */
#[CoversTrait(ChecksOwnDeferredWrite::class)]
#[UsesClass(DeferredWorkGuard::class)]
class ChecksOwnDeferredWriteTest extends TestCase {

	/**
	 * Build a host listener with the given handler key.
	 *
	 * @param string $handler The handler key the host declares.
	 *
	 * @return object The host, with a public `running()` over the trait method.
	 */
	private function host(string $handler): object {
		if ($handler === 'first-handler') {
			return new class {
				use ChecksOwnDeferredWrite;

				public const HANDLER_KEY = 'first-handler';

				/**
				 * Whether the trait reports this listener's own deferred write for the object.
				 *
				 * @param string $uuid The object uuid.
				 *
				 * @return bool The trait's answer.
				 */
				public function running(string $uuid): bool {
					return $this->isOwnDeferredWriteRunning(uuid: $uuid);
				}
			};
		}

		return new class {
			use ChecksOwnDeferredWrite;

			public const HANDLER_KEY = 'second-handler';

			/**
			 * Whether the trait reports this listener's own deferred write for the object.
			 *
			 * @param string $uuid The object uuid.
			 *
			 * @return bool The trait's answer.
			 */
			public function running(string $uuid): bool {
				return $this->isOwnDeferredWriteRunning(uuid: $uuid);
			}
		};
	}//end host()

	/**
	 * Start every test with an empty guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		DeferredWorkGuard::reset();
	}//end setUp()

	/**
	 * Leave no claim behind for later tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DeferredWorkGuard::reset();
	}//end tearDown()

	/**
	 * Nothing is running, so the write is not the listener's own.
	 *
	 * @return void
	 */
	public function testNotRunningWhenNoDeferredPassHoldsTheObject(): void {
		$this->assertFalse(condition: $this->host(handler: 'first-handler')->running(uuid: 'obj-1'));
	}//end testNotRunningWhenNoDeferredPassHoldsTheObject()

	/**
	 * The listener's own deferred pass holds the object, so the write is its own.
	 *
	 * @return void
	 */
	public function testRunningWhileItsOwnDeferredPassHoldsTheObject(): void {
		DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'first-handler', uuid: 'obj-1'));

		$this->assertTrue(condition: $this->host(handler: 'first-handler')->running(uuid: 'obj-1'));

		DeferredWorkGuard::leave(key: DeferredWorkGuard::key(handler: 'first-handler', uuid: 'obj-1'));
		$this->assertFalse(condition: $this->host(handler: 'first-handler')->running(uuid: 'obj-1'), message: 'released after leave');
	}//end testRunningWhileItsOwnDeferredPassHoldsTheObject()

	/**
	 * Another listener's pass, or another object, does not count as its own.
	 *
	 * @return void
	 */
	public function testAnotherHandlerOrObjectIsNotItsOwnWrite(): void {
		DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'second-handler', uuid: 'obj-1'));
		DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'first-handler', uuid: 'obj-2'));

		$this->assertFalse(condition: $this->host(handler: 'first-handler')->running(uuid: 'obj-1'));
	}//end testAnotherHandlerOrObjectIsNotItsOwnWrite()
}//end class
