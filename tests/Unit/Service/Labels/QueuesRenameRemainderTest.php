<?php

/**
 * Unit tests for the QueuesRenameRemainder trait.
 *
 * Covers the rest of a large label rename: a background job is queued, with the
 * old name, the new name and the administrator, only while items still carry
 * the old name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Labels
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/shared-labels/spec.md#scenario-a-renamed-label-follows-its-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Labels;

use OCA\Pipelinq\BackgroundJob\LabelRenameJob;
use OCA\Pipelinq\Service\Labels\QueuesRenameRemainder;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class QueuesRenameRemainderTest extends TestCase
{
    /**
     * A host holding the trait, with a job list that records what is added.
     *
     * @param bool $carries Whether items still carry the old name.
     *
     * @return object The host; `$jobList->added` holds the queued jobs.
     */
    private function host(bool $carries): object
    {
        $jobList = new class {
            public array $added = [];

            public function add(string $job, array $argument): void
            {
                $this->added[] = [$job, $argument];
            }
        };

        return new class ($jobList, $carries) {
            use QueuesRenameRemainder;

            public array $asked = [];

            public function __construct(public object $jobList, private bool $carries)
            {
            }

            public function anyCarries(object $objects, string $name): bool
            {
                $this->asked[] = $name;
                return $this->carries;
            }

            public function queue(string $from, string $to, string $userId): bool
            {
                return $this->queueRemainder(new \stdClass(), $from, $to, $userId);
            }
        };
    }

    public function testAJobIsQueuedWhileItemsStillCarryTheOldName(): void
    {
        $host = $this->host(true);

        $this->assertTrue($host->queue('Old', 'New', 'admin'));
        $this->assertSame(['Old'], $host->asked);
        $this->assertSame(
            [[LabelRenameJob::class, ['from' => 'Old', 'to' => 'New', 'userId' => 'admin']]],
            $host->jobList->added
        );
    }

    public function testNothingIsQueuedWhenNoItemCarriesTheOldName(): void
    {
        $host = $this->host(false);

        $this->assertFalse($host->queue('Old', 'New', 'admin'));
        $this->assertSame([], $host->jobList->added);
    }
}
