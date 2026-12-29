<?php

/**
 * Tests for the ConfiguredTokenTtl trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ConfiguredTokenTtl;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A token lives as many days as the admin configured, else 90, and never less than a day.
 */
#[CoversClass(ConfiguredTokenTtl::class)]
class ConfiguredTokenTtlTest extends TestCase {

	/**
	 * The configured value, and the seconds a token then lives.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function values(): array {
		return [
			'a configured number of days' => ['7', 7 * 86400],
			'one day' => ['1', 86400],
			'the default as it is stored' => ['90', 90 * 86400],
			'an empty value falls back to the default' => ['', 90 * 86400],
			'a word falls back to the default' => ['soon', 90 * 86400],
			'zero falls back to the default' => ['0', 90 * 86400],
			'a negative number falls back to the default' => ['-5', 90 * 86400],
		];
	}//end values()

	/**
	 * The seconds a token lives for a configured value.
	 *
	 * @param string $configured The stored app-config value.
	 * @param int    $seconds    The expected lifetime in seconds.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testTheLifetimeFollowsTheConfiguredDays(string $configured, int $seconds): void {
		$this->assertSame(expected: $seconds, actual: $this->resolve(configured: $configured));
	}//end testTheLifetimeFollowsTheConfiguredDays()

	/**
	 * The trait asks for its own key with the default as the fallback.
	 *
	 * @return void
	 */
	public function testItReadsItsOwnKeyWithTheDefaultAsFallback(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->expects($this->once())
			->method('getValueString')
			->with('pipelinq', 'ttl.key', '90')
			->willReturn('90');

		$this->assertSame(expected: (90 * 86400), actual: $this->host(config: $config)->ttl());
	}//end testItReadsItsOwnKeyWithTheDefaultAsFallback()

	/**
	 * Resolve the lifetime over a config that holds the given value.
	 *
	 * @param string $configured The stored value.
	 *
	 * @return int
	 */
	private function resolve(string $configured): int {
		$config = $this->createStub(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn($configured);

		return $this->host(config: $config)->ttl();
	}//end resolve()

	/**
	 * An object that uses the trait with a key and a default of 90 days.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return object
	 */
	private function host(IAppConfig $config): object {
		return new class ($config) {
			use ConfiguredTokenTtl;

			private const TTL_CONFIG_KEY = 'ttl.key';
			private const DEFAULT_TTL_DAYS = 90;

			/**
			 * Constructor.
			 *
			 * @param IAppConfig $appConfig The app config.
			 */
			public function __construct(private IAppConfig $appConfig) {
			}

			/**
			 * The resolved lifetime.
			 *
			 * @return int
			 */
			public function ttl(): int {
				return $this->resolveTtlSeconds();
			}
		};
	}//end host()
}//end class
