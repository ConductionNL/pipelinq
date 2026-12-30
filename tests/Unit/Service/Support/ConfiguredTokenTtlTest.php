<?php

/**
 * Unit tests for the ConfiguredTokenTtl trait.
 *
 * Covers the lifetime read from the host's app-config key and the fall back to
 * the host's default when the stored value is empty, not a number or not
 * positive.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude unit test of shared plumbing, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ConfiguredTokenTtl;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class ConfiguredTokenTtlTest extends TestCase
{
    /**
     * A host that holds the trait with the 90 day default and a stored value.
     *
     * @param string $stored The value the app config answers.
     *
     * @return object The host, with resolveTtlSeconds() exposed as ttl().
     */
    private function host(string $stored): object
    {
        $config = new class ($stored) {
            public array $asked = [];

            public function __construct(private string $stored)
            {
            }

            public function getValueString(string $app, string $key, string $default): string
            {
                $this->asked = [$app, $key, $default];
                return $this->stored;
            }
        };

        return new class ($config) {
            use ConfiguredTokenTtl;

            private const TTL_CONFIG_KEY = 'blast.tracking_token_ttl_days';
            private const DEFAULT_TTL_DAYS = 90;

            public function __construct(public object $appConfig)
            {
            }

            public function ttl(): int
            {
                return $this->resolveTtlSeconds();
            }
        };
    }

    public static function fallbacks(): array
    {
        return [
            'empty' => [''],
            'not a number' => ['soon'],
            'zero' => ['0'],
            'negative' => ['-5'],
        ];
    }

    #[DataProvider('fallbacks')]
    public function testAnUnusableValueFallsBackToTheDefault(string $stored): void
    {
        $this->assertSame(90 * 86400, $this->host($stored)->ttl());
    }

    public function testAConfiguredNumberOfDaysBecomesSeconds(): void
    {
        $this->assertSame(7 * 86400, $this->host('7')->ttl());
    }

    public function testANumericStringWithAFractionIsTruncatedToWholeDays(): void
    {
        $this->assertSame(2 * 86400, $this->host('2.9')->ttl());
    }

    public function testAFractionBelowOneDayFallsBackToTheDefault(): void
    {
        $this->assertSame(90 * 86400, $this->host('0.5')->ttl());
    }

    public function testTheAppsOwnKeyAndTheDefaultAreAsked(): void
    {
        $host = $this->host('7');
        $host->ttl();

        $this->assertSame(['pipelinq', 'blast.tracking_token_ttl_days', '90'], $host->appConfig->asked);
    }
}
