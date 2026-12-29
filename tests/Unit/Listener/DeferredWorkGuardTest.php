<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\DeferredWorkGuard;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the re-entrancy guard of deferred listener work (ADR-078).
 */
class DeferredWorkGuardTest extends TestCase {

	/**
	 * Start every test with no work in flight.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		DeferredWorkGuard::reset();
	}//end setUp()

	/**
	 * Leave no work in flight for the next test class.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DeferredWorkGuard::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The key names the listener and the object, so two listeners on one
	 * object, or one listener on two objects, do not block each other.
	 *
	 * @return void
	 */
	public function testKeyNamesTheListenerAndTheObject(): void {
		$this->assertSame(expected: 'LineTotals|obj-1', actual: DeferredWorkGuard::key(handler: 'LineTotals', uuid: 'obj-1'));
		$this->assertNotSame(
			expected: DeferredWorkGuard::key(handler: 'LineTotals', uuid: 'obj-1'),
			actual: DeferredWorkGuard::key(handler: 'LeadStage', uuid: 'obj-1')
		);
	}//end testKeyNamesTheListenerAndTheObject()

	/**
	 * The first enter claims the key; a re-entrant enter for the same key is
	 * refused until the work leaves.
	 *
	 * @return void
	 */
	public function testAReentrantEnterIsRefusedUntilTheWorkLeaves(): void {
		$key = DeferredWorkGuard::key(handler: 'LineTotals', uuid: 'obj-1');

		$this->assertFalse(condition: DeferredWorkGuard::isRunning(key: $key));
		$this->assertTrue(condition: DeferredWorkGuard::enter(key: $key));
		$this->assertTrue(condition: DeferredWorkGuard::isRunning(key: $key));
		$this->assertFalse(condition: DeferredWorkGuard::enter(key: $key));

		DeferredWorkGuard::leave(key: $key);

		$this->assertFalse(condition: DeferredWorkGuard::isRunning(key: $key));
		$this->assertTrue(condition: DeferredWorkGuard::enter(key: $key));
	}//end testAReentrantEnterIsRefusedUntilTheWorkLeaves()

	/**
	 * Work on another key runs while one key is in flight.
	 *
	 * @return void
	 */
	public function testAnotherKeyIsNotBlocked(): void {
		$this->assertTrue(condition: DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'LineTotals', uuid: 'obj-1')));
		$this->assertTrue(condition: DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'LineTotals', uuid: 'obj-2')));
		$this->assertTrue(condition: DeferredWorkGuard::enter(key: DeferredWorkGuard::key(handler: 'LeadStage', uuid: 'obj-1')));
	}//end testAnotherKeyIsNotBlocked()

	/**
	 * Reset clears every key in flight.
	 *
	 * @return void
	 */
	public function testResetClearsEveryKey(): void {
		DeferredWorkGuard::enter(key: 'a|1');
		DeferredWorkGuard::enter(key: 'b|2');

		DeferredWorkGuard::reset();

		$this->assertFalse(condition: DeferredWorkGuard::isRunning(key: 'a|1'));
		$this->assertFalse(condition: DeferredWorkGuard::isRunning(key: 'b|2'));
	}//end testResetClearsEveryKey()
}//end class
