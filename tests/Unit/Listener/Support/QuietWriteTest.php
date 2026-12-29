<?php

/**
 * Unit tests for QuietWrite.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener\Support;

use OCA\Pipelinq\Listener\Support\QuietWrite;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * QuietWrite reads isQuiet() off an event and treats an event without it as loud.
 *
 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
 */
class QuietWriteTest extends TestCase {

	/**
	 * An event that reports itself quiet is silenced.
	 *
	 * @return void
	 */
	public function testAQuietEventIsSilenced(): void {
		$event = new class extends Event {
			/**
			 * Whether the write tells nobody.
			 *
			 * @return bool
			 */
			public function isQuiet(): bool {
				return true;
			}
		};

		$this->assertTrue(condition: (new QuietWrite())->silences(event: $event));
	}//end testAQuietEventIsSilenced()

	/**
	 * An event that reports itself not quiet is not silenced.
	 *
	 * @return void
	 */
	public function testALoudEventIsNotSilenced(): void {
		$event = new class extends Event {
			/**
			 * Whether the write tells nobody.
			 *
			 * @return bool
			 */
			public function isQuiet(): bool {
				return false;
			}
		};

		$this->assertFalse(condition: (new QuietWrite())->silences(event: $event));
	}//end testALoudEventIsNotSilenced()

	/**
	 * An event from an OpenRegister without the flag reads as loud.
	 *
	 * @return void
	 */
	public function testAnEventWithoutTheFlagIsNotSilenced(): void {
		$this->assertFalse(condition: (new QuietWrite())->silences(event: new class extends Event {}));
	}//end testAnEventWithoutTheFlagIsNotSilenced()
}//end class
