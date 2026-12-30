<?php

/**
 * Tests for the WorkRequestCheck.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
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

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use OCA\Pipelinq\Service\Worklist\WorkRequestCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\Pipelinq\Service\Worklist\WorkFilters;
use PHPUnit\Framework\TestCase;

/**
 * The worklist knows its three lists, the grouped view and no bucket at all; it refuses an unknown priority.
 */
#[CoversClass(WorkRequestCheck::class)]
#[UsesClass(WorkFilters::class)]
class WorkRequestCheckTest extends TestCase {
	public function testItKnowsTheListsTheGroupedViewAndTheEmptyBucket(): void {
		$check = new WorkRequestCheck();

		foreach (['', 'answer-today', 'waiting-on-me', 'waiting-on-customer', 'grouped'] as $bucket) {
			$this->assertTrue(condition: $check->knowsBucket(bucket: $bucket), message: $bucket);
		}

		$this->assertFalse(condition: $check->knowsBucket(bucket: 'someday'));
	}

	public function testItAcceptsKnownPrioritiesAndRefusesAnUnknownOne(): void {
		$check = new WorkRequestCheck();

		$this->assertTrue(condition: $check->acceptsFilters(priorities: 'urgent,high', pipeline: ''));
		$this->assertTrue(condition: $check->acceptsFilters(priorities: '', pipeline: ''));
		$this->assertFalse(condition: $check->acceptsFilters(priorities: 'urgent,nonsense', pipeline: ''));
	}
}//end class
