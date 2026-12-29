<?php

/**
 * Behavioural tests for the PipelinqActivitySetting base class.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Activity\Setting;

use OCA\Pipelinq\Activity\Setting\PipelinqActivitySetting;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every Pipelinq activity setting shares one group, streams on by default and mail off by default.
 */
#[CoversClass(\OCA\Pipelinq\Activity\Setting\PipelinqActivitySetting::class)]
class PipelinqActivitySettingTest extends TestCase {

	/**
	 * Build a concrete setting over the given l10n.
	 *
	 * @param IL10N $l10n The translator.
	 *
	 * @return PipelinqActivitySetting
	 */
	private function setting(IL10N $l10n): PipelinqActivitySetting {
		return new class($l10n) extends PipelinqActivitySetting {
			/**
			 * @param IL10N $l10n The translator.
			 */
			public function __construct(private IL10N $translator) {
			}

			/**
			 * @return string
			 */
			public function getIdentifier(): string {
				return 'test';
			}

			/**
			 * @return string
			 */
			public function getName(): string {
				return 'Test';
			}

			/**
			 * @return int
			 */
			public function getPriority(): int {
				return 50;
			}

			/**
			 * @return IL10N
			 */
			protected function l10n(): IL10N {
				return $this->translator;
			}
		};
	}//end setting()

	/**
	 * @return void
	 */
	public function testGroupIsPipelinqAndItsNameIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('Pipelinq')->willReturn('Pipelinq (nl)');
		$setting = $this->setting($l10n);

		$this->assertSame('pipelinq', $setting->getGroupIdentifier());
		$this->assertSame('Pipelinq (nl)', $setting->getGroupName());
	}//end testGroupIsPipelinqAndItsNameIsTranslated()

	/**
	 * @return void
	 */
	public function testStreamIsOnByDefaultAndMailIsOffButChangeable(): void {
		$setting = $this->setting($this->createStub(IL10N::class));

		$this->assertTrue($setting->canChangeStream());
		$this->assertTrue($setting->isDefaultEnabledStream());
		$this->assertTrue($setting->canChangeMail());
		$this->assertFalse($setting->isDefaultEnabledMail());
	}//end testStreamIsOnByDefaultAndMailIsOffButChangeable()
}//end class
