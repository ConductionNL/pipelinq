<?php

/**
 * Unit tests for the time rules of the BRP cache.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\Support\BrpCacheTimes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Entries expire after their time to live and the latest unexpired row wins.
 */
#[CoversClass(BrpCacheTimes::class)]
#[UsesClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class BrpCacheTimesTest extends TestCase {
	/**
	 * A stamp sets the fetch time once and expires the entry after the time to live, at least an hour.
	 *
	 * @return void
	 */
	public function testStampedSetsFetchAndRetentionTimes(): void {
		$times = new BrpCacheTimes();
		$stamped = $times->stamped(person: ['bsn' => '1'], ttlHours: 24);
		$kept = $times->stamped(person: ['fetchedOn' => '2026-01-01T00:00:00+00:00'], ttlHours: 0);

		$hours = (new DateTimeImmutable($stamped['retentionTo']))->getTimestamp() - (new DateTimeImmutable($stamped['fetchedOn']))->getTimestamp();
		$this->assertEqualsWithDelta(expected: 86400, actual: $hours, delta: 2);
		$this->assertSame(expected: '2026-01-01T00:00:00+00:00', actual: $kept['fetchedOn']);
		$this->assertGreaterThan(minimum: time(), actual: (new DateTimeImmutable($kept['retentionTo']))->getTimestamp());
	}//end testStampedSetsFetchAndRetentionTimes()

	/**
	 * The expired marker is a moment already behind us.
	 *
	 * @return void
	 */
	public function testExpiredAtIsInThePast(): void {
		$expired = (new DateTimeImmutable((new BrpCacheTimes())->expiredAt()))->getTimestamp();

		$this->assertLessThan(maximum: time(), actual: $expired);
	}//end testExpiredAtIsInThePast()

	/**
	 * Expired rows and rows without a retention time are dropped; the most recently fetched survivor wins.
	 *
	 * @return void
	 */
	public function testTheLatestUnexpiredRowWins(): void {
		$soon = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format(DATE_ATOM);
		$gone = (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format(DATE_ATOM);
		$rows = [
			['id' => 'old', 'fetchedOn' => '2026-01-01', 'retentionTo' => $soon],
			['id' => 'new', 'fetchedOn' => '2026-02-01', 'retentionTo' => $soon],
			['id' => 'expired', 'fetchedOn' => '2026-03-01', 'retentionTo' => $gone],
			['id' => 'unstamped', 'fetchedOn' => '2026-04-01'],
		];

		$this->assertSame(expected: 'new', actual: (new BrpCacheTimes())->latestUnexpired(results: $rows)['id']);
		$this->assertNull(actual: (new BrpCacheTimes())->latestUnexpired(results: [$rows[2], $rows[3]]));
		$this->assertNull(actual: (new BrpCacheTimes())->latestUnexpired(results: null));
	}//end testTheLatestUnexpiredRowWins()

	/**
	 * The retention moment is the parsed date in UTC, and null when absent or unparsable.
	 *
	 * @return void
	 */
	public function testRetentionMomentParsesOrReturnsNull(): void {
		$times = new BrpCacheTimes();
		$moment = $times->retentionMoment(row: ['retentionTo' => '2026-05-01T12:00:00+02:00']);

		$this->assertSame(expected: '2026-05-01T10:00:00+00:00', actual: $moment->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM));
		$this->assertNull(actual: $times->retentionMoment(row: []));
		$this->assertNull(actual: $times->retentionMoment(row: ['retentionTo' => '']));
		$this->assertNull(actual: $times->retentionMoment(row: ['retentionTo' => 'not a date']));
	}//end testRetentionMomentParsesOrReturnsNull()
}//end class
