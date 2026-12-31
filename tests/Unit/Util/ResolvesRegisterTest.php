<?php

/**
 * Behavioural tests for the ResolvesRegister trait.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The trait answers the register the resolver reads from the app config, '' when none is set,
 * and reads it afresh on every call, so a changed register is seen at once.
 */
#[CoversClass(\OCA\Pipelinq\Util\ResolvesRegister::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ResolvesRegisterTest extends TestCase {

	/**
	 * A host class over the given app config.
	 *
	 * @param IAppConfig $appConfig The app config.
	 *
	 * @return object The host.
	 */
	private static function host(IAppConfig $appConfig): object {
		return new class($appConfig) {
			use ResolvesRegister;

			/**
			 * @param IAppConfig $appConfig The app config.
			 */
			public function __construct(
				private IAppConfig $appConfig,
			) {
			}

			/**
			 * @return string
			 */
			public function register(): string {
				return $this->resolvedRegisterId();
			}
		};
	}//end host()

	/**
	 * The configured register is read from the app's 'register' key.
	 *
	 * @return void
	 */
	public function testAnswersTheConfiguredRegister(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('getValueString')
			->with(AppIdentity::APP_ID, 'register', '')
			->willReturn('reg-7');

		$this->assertSame('reg-7', self::host($appConfig)->register());
	}//end testAnswersTheConfiguredRegister()

	/**
	 * An unconfigured register answers ''.
	 *
	 * @return void
	 */
	public function testAnswersEmptyWhenUnconfigured(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);

		$this->assertSame('', self::host($appConfig)->register());
	}//end testAnswersEmptyWhenUnconfigured()

	/**
	 * Nothing is cached between calls: a changed register is seen on the next read.
	 *
	 * @return void
	 */
	public function testReadsAfreshOnEveryCall(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->exactly(2))->method('getValueString')
			->willReturnOnConsecutiveCalls('reg-1', 'reg-2');
		$host = self::host($appConfig);

		$this->assertSame('reg-1', $host->register());
		$this->assertSame('reg-2', $host->register());
	}//end testReadsAfreshOnEveryCall()
}//end class
