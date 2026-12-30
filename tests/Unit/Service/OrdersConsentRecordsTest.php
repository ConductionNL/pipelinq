<?php

/**
 * Unit tests for the OrdersConsentRecords trait.
 *
 * Covers the newest-first order of consent records by `recordedAt`, compared as
 * instants so second and microsecond resolution mix correctly, with a
 * deterministic fallback when a time cannot be read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\OrdersConsentRecords;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class OrdersConsentRecordsTest extends TestCase
{
    /**
     * Order records with a host that holds the trait.
     *
     * @param array $records The rows.
     *
     * @return array The rows, newest first.
     */
    private function order(array $records): array
    {
        $host = new class {
            use OrdersConsentRecords;

            public function run(array $rows): array
            {
                return $this->newestFirst($rows);
            }
        };

        return $host->run($records);
    }

    /**
     * The ids of the ordered rows.
     *
     * @param array $rows The rows.
     *
     * @return array<int, string>
     */
    private function ids(array $rows): array
    {
        return array_map(static fn (array $row): string => (string) $row['id'], $rows);
    }

    public function testTheNewestRecordComesFirst(): void
    {
        $rows = $this->order(
            [
                ['id' => 'old', 'recordedAt' => '2026-01-01T10:00:00Z'],
                ['id' => 'new', 'recordedAt' => '2026-03-01T10:00:00Z'],
                ['id' => 'mid', 'recordedAt' => '2026-02-01T10:00:00Z'],
            ]
        );

        $this->assertSame(['new', 'mid', 'old'], $this->ids($rows));
    }

    public function testAMicrosecondRecordBeatsAnEarlierSecondRecordInTheSameSecond(): void
    {
        // As strings 'Z' sorts after '.', which would put the older record first.
        $rows = $this->order(
            [
                ['id' => 'second', 'recordedAt' => '2026-01-01T12:00:00Z'],
                ['id' => 'micro', 'recordedAt' => '2026-01-01T12:00:00.123456Z'],
            ]
        );

        $this->assertSame(['micro', 'second'], $this->ids($rows));
    }

    public function testTimeZonesAreComparedAsInstants(): void
    {
        $rows = $this->order(
            [
                ['id' => 'earlier', 'recordedAt' => '2026-01-01T12:00:00+00:00'],
                ['id' => 'later', 'recordedAt' => '2026-01-01T12:00:00-02:00'],
            ]
        );

        $this->assertSame(['later', 'earlier'], $this->ids($rows));
    }

    public function testAnUnreadableTimeOrdersByTheStringNewestFirst(): void
    {
        $rows = $this->order(
            [
                ['id' => 'a', 'recordedAt' => 'not a time a'],
                ['id' => 'b', 'recordedAt' => 'not a time b'],
            ]
        );

        $this->assertSame(['b', 'a'], $this->ids($rows));
    }

    public function testTheSameInstantInTwoSpellingsAndAMissingTimeFallBackToTheString(): void
    {
        $tied = $this->order(
            [
                ['id' => 'a', 'recordedAt' => '2026-12-01T12:00:00+00:00'],
                ['id' => 'b', 'recordedAt' => '2026-12-01T12:00:00Z'],
            ]
        );
        $this->assertSame(['b', 'a'], $this->ids($tied));

        $unreadable = $this->order(
            [
                ['id' => 'm', 'recordedAt' => 'm not a date'],
                ['id' => 'none'],
                ['id' => 'z', 'recordedAt' => 'z not a date'],
            ]
        );
        $this->assertSame(['z', 'm', 'none'], $this->ids($unreadable));
    }

    public function testNoRecordsStayNoRecords(): void
    {
        $this->assertSame([], $this->order([]));
    }
}
