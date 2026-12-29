<?php

/**
 * Unit tests for the ReadsCarriedPageState trait.
 *
 * Covers the preferences and settings a page carries for the library: the
 * stored preferences as a JSON object (an empty map too), the settings answer,
 * and null whenever the source is absent, answers nothing or throws, so the
 * library asks the endpoint instead.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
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

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\ReadsCarriedPageState;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversNothing]
class ReadsCarriedPageStateTest extends TestCase
{
    /**
     * A host holding the trait with the given preferences and settings sources.
     *
     * @param object|null $preferences The preferences source.
     * @param object|null $settings    The settings source.
     *
     * @return object The host, exposing both reads.
     */
    private function host(?object $preferences, ?object $settings): object
    {
        return new class ($preferences, $settings) {
            use ReadsCarriedPageState;

            public function __construct(private ?object $preferences, private ?object $settings)
            {
            }

            public function prefs(): ?array
            {
                return $this->userPreferences();
            }

            public function settingsRead(): ?array
            {
                return $this->settingsAnswer();
            }
        };
    }

    /**
     * A source whose single method answers or throws.
     *
     * @param string $method The method name.
     * @param mixed  $answer The answer, or an exception to throw.
     *
     * @return object
     */
    private function source(string $method, mixed $answer): object
    {
        return new class ($method, $answer) {
            public function __construct(private string $method, private mixed $answer)
            {
            }

            public function __call(string $name, array $args): mixed
            {
                if ($name !== $this->method) {
                    throw new RuntimeException('unexpected call ' . $name);
                }

                if ($this->answer instanceof RuntimeException) {
                    throw $this->answer;
                }

                return $this->answer;
            }
        };
    }

    public function testStoredPreferencesAreCarriedAsAnObject(): void
    {
        $host = $this->host($this->source('storedPreferences', ['theme' => 'dark']), null);

        $result = $host->prefs();

        $this->assertIsObject($result['values']);
        $this->assertSame('dark', $result['values']->theme);
    }

    public function testNoStoredPreferencesStillCarryAnEmptyObject(): void
    {
        $host = $this->host($this->source('storedPreferences', []), null);

        $this->assertSame('{}', json_encode($host->prefs()['values']));
    }

    public function testPreferencesAreNullWhenTheSourceIsAbsentEmptyOrThrows(): void
    {
        $this->assertNull($this->host(null, null)->prefs());
        $this->assertNull($this->host($this->source('storedPreferences', null), null)->prefs());
        $this->assertNull($this->host($this->source('storedPreferences', new RuntimeException('down')), null)->prefs());
    }

    public function testTheSettingsAnswerIsPassedThrough(): void
    {
        $answer = ['config' => ['a' => 1], 'isAdmin' => true];

        $this->assertSame($answer, $this->host(null, $this->source('pageAnswer', $answer))->settingsRead());
    }

    public function testTheSettingsAnswerIsNullWhenTheSourceIsAbsentOrThrows(): void
    {
        $this->assertNull($this->host(null, null)->settingsRead());
        $this->assertNull($this->host(null, $this->source('pageAnswer', new RuntimeException('down')))->settingsRead());
    }
}
