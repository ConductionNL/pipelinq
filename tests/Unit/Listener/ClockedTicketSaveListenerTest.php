<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Listener\ClockedTicketSaveListener;
use OCA\Pipelinq\Listener\ObjectSave;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shared base of the listeners that stamp a moment: its clock and its configuration.
 *
 * @spec exclude shared plumbing of the listeners that extend it, no spec surface of its own.
 */
#[CoversClass(ClockedTicketSaveListener::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketSaveListener::class)]
class ClockedTicketSaveListenerTest extends TestCase {

	/**
	 * The moment reads the clock in ISO 8601 and the configuration is the one given.
	 *
	 * @return void
	 */
	public function testNowIsTheClockInIsoFormAndConfigIsTheGivenOne(): void {
		$config = $this->createStub(IAppConfig::class);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1797328800);

		$listener = new class($config, $time) extends ClockedTicketSaveListener {

			/**
			 * Test double method.
			 *
			 * @param mixed $save Value.
			 *
			 * @return mixed
			 */
			protected function record(ObjectSave $save): void {
			}

			/**
			 * Test double method.
			 *
			 * @return mixed
			 */
			public function moment(): string {
				return $this->now();
			}

			/**
			 * Test double method.
			 *
			 * @return mixed
			 */
			public function configuration(): IAppConfig {
				return $this->config();
			}
		};

		$this->assertSame('2026-12-15T10:00:00+00:00', $listener->moment());
		$this->assertSame($config, $listener->configuration());
	}//end testNowIsTheClockInIsoFormAndConfigIsTheGivenOne()
}//end class
