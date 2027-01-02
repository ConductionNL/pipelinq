<?php

/**
 * Tests for ScreenPopRecord.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Service\Calls\MirroredCallReader;
use OCA\Pipelinq\Service\Cti\ScreenPopRecord;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The record the app page reads to tell the incoming-call card whether to ask.
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
#[CoversClass(ScreenPopRecord::class)]
final class ScreenPopRecordTest extends TestCase {

	/**
	 * The app config as a key-value map.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * How many times the record was written.
	 */
	private int $writes = 0;

	/**
	 * A record over an in-memory app config and a mirror that is or is not active.
	 *
	 * @param bool $mirrorActive Whether the call mirror is active.
	 *
	 * @return ScreenPopRecord The record.
	 */
	private function record(bool $mirrorActive = false): ScreenPopRecord {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				$this->writes++;
				return true;
			}
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);

		$mirror = $this->createMock(MirroredCallReader::class);
		$mirror->method('isActive')->willReturn($mirrorActive);

		return new ScreenPopRecord($appConfig, $mirror);
	}//end record()

	/**
	 * Nothing recorded means not known, so the card asks as before.
	 *
	 * @return void
	 */
	public function testNothingRecordedIsNotKnown(): void {
		$this->assertNull($this->record()->possible());
	}//end testNothingRecordedIsNotKnown()

	/**
	 * A platform with the screen pop on is possible; switched off is not, platform or not.
	 *
	 * @return void
	 */
	public function testPlatformAndSwitch(): void {
		$record = $this->record(mirrorActive: true);

		$record->remember(['platform' => 'asterisk']);
		$this->assertTrue($record->possible());

		$record->remember(['platform' => 'asterisk', 'screen_pop_enabled' => false]);
		$this->assertFalse($record->possible(), 'The switch turns off the mirror too.');
	}//end testPlatformAndSwitch()

	/**
	 * Without a platform only an active call mirror makes it possible.
	 *
	 * @return void
	 */
	public function testWithoutAPlatformTheMirrorDecides(): void {
		$this->record()->remember([]);
		$this->assertSame(ScreenPopRecord::MIRROR_ONLY, $this->stored[ScreenPopRecord::KEY]);
		$this->assertFalse($this->record(mirrorActive: false)->possible());
		$this->assertTrue($this->record(mirrorActive: true)->possible());
	}//end testWithoutAPlatformTheMirrorDecides()

	/**
	 * An unchanged configuration writes nothing, so a poll does not write app config.
	 *
	 * @return void
	 */
	public function testAnUnchangedConfigurationWritesOnce(): void {
		$record = $this->record();
		$record->remember(['platform' => 'asterisk']);
		$record->remember(['platform' => 'asterisk']);

		$this->assertSame(1, $this->writes);
	}//end testAnUnchangedConfigurationWritesOnce()

	/**
	 * Forgetting makes the record unknown again.
	 *
	 * @return void
	 */
	public function testForgetMakesItUnknown(): void {
		$record = $this->record();
		$record->remember(['platform' => 'asterisk']);
		$record->forget();

		$this->assertNull($record->possible());
	}//end testForgetMakesItUnknown()
}//end class
