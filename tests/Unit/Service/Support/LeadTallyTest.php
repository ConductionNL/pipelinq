<?php

/**
 * Unit tests for the lead tally behind lead rotation.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/pipeline-lead-rotation/specs/lead-rotation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use JsonSerializable;
use OCA\Pipelinq\Service\Support\LeadTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only leads created at or after the cutoff are counted, newest time reported in UTC.
 */
#[CoversClass(LeadTally::class)]
class LeadTallyTest extends TestCase {
	/**
	 * Build a lead row created at a time.
	 *
	 * @param string $created The creation time, or '' for none.
	 *
	 * @return array<string, mixed>
	 */
	private function lead(string $created): array {
		return ['@self' => ['created' => $created]];
	}//end lead()

	/**
	 * Old, unreadable and undated leads are skipped; the latest counted time is given in UTC.
	 *
	 * @return void
	 */
	public function testOnlyRecentLeadsCountAndTheLatestIsInUtc(): void {
		$leads = [
			$this->lead('2026-12-01T10:00:00+00:00'),
			$this->lead('2026-12-20T12:00:00+02:00'),
			$this->lead('2026-12-20T09:00:00+00:00'),
			$this->lead('not a date'),
			$this->lead(''),
			['no' => 'self block'],
		];

		[$count, $last] = (new LeadTally())->since(leads: $leads, cutoff: new DateTimeImmutable('2026-12-10T00:00:00+00:00'));

		$this->assertSame(expected: 2, actual: $count);
		$this->assertSame(expected: '2026-12-20T10:00:00+00:00', actual: $last);
	}//end testOnlyRecentLeadsCountAndTheLatestIsInUtc()

	/**
	 * A serialisable entity is read through its serialised form; nothing recent gives zero and an empty marker.
	 *
	 * @return void
	 */
	public function testSerialisableLeadsAreReadAndNothingGivesZero(): void {
		$entity = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['@self' => ['created' => '2026-12-25T08:00:00+00:00']];
			}
		};
		$cutoff = new DateTimeImmutable('2026-12-10T00:00:00+00:00');

		$this->assertSame(expected: [1, '2026-12-25T08:00:00+00:00'], actual: (new LeadTally())->since(leads: [$entity], cutoff: $cutoff));
		$this->assertSame(expected: [0, ''], actual: (new LeadTally())->since(leads: [], cutoff: $cutoff));
	}//end testSerialisableLeadsAreReadAndNothingGivesZero()
}//end class
