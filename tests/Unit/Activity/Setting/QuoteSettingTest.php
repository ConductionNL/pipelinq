<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Activity\Setting;

use OCA\Pipelinq\Activity\Setting\PipelinqActivitySetting;
use OCA\Pipelinq\Activity\Setting\QuoteSetting;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The quotes activity setting and the group defaults every Pipelinq setting shares.
 */
#[CoversClass(\OCA\Pipelinq\Activity\Setting\QuoteSetting::class)]
#[CoversClass(\OCA\Pipelinq\Activity\Setting\PipelinqActivitySetting::class)]
class QuoteSettingTest extends TestCase {
	private function setting(string $prefix = ''): QuoteSetting {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $prefix . $text);
		return new QuoteSetting($l10n);
	}

	public function testItIsAPipelinqSetting(): void {
		$this->assertInstanceOf(PipelinqActivitySetting::class, $this->setting());
	}

	public function testTheIdentifierAndPriorityAreFixed(): void {
		$this->assertSame('pipelinq_quotes', $this->setting()->getIdentifier());
		$this->assertSame(52, $this->setting()->getPriority());
	}

	public function testTheNameAndTheGroupNameAreTranslated(): void {
		$setting = $this->setting(prefix: 'nl:');
		$this->assertSame('nl:Quotes', $setting->getName());
		$this->assertSame('nl:Pipelinq', $setting->getGroupName());
	}

	public function testTheGroupIsPipelinq(): void {
		$this->assertSame('pipelinq', $this->setting()->getGroupIdentifier());
	}

	public function testStreamIsOnByDefaultAndMailIsOffButBothCanBeChanged(): void {
		$setting = $this->setting();
		$this->assertTrue($setting->isDefaultEnabledStream());
		$this->assertFalse($setting->isDefaultEnabledMail());
		$this->assertTrue($setting->canChangeStream());
		$this->assertTrue($setting->canChangeMail());
	}
}
