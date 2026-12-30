<?php

/**
 * Rule tests for ActivityTimelineService's type filter, type labels, date range, save shapes and durations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/activity-timeline/spec.md#req-001-activity-type-filter-must-normalise-to-a-closed-allow-list
 * @spec openspec/specs/activity-timeline/spec.md#req-002-internal-source-types-must-map-to-public-activity-type-labels
 * @spec openspec/specs/activity-timeline/spec.md#req-003-schema-queries-must-tolerate-openregister-result-shape-variance
 * @spec openspec/specs/activity-timeline/spec.md#req-004-date-range-filtering-must-be-inclusive-with-end-of-day-handling
 * @spec openspec/specs/activity-timeline/spec.md#req-005-worklog-totals-must-round-trip-via-iso-8601-duration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityItemNormalizer;
use OCA\Pipelinq\Service\ActivityTimelineReader;
use OCA\Pipelinq\Service\ActivityTimelineService;
use OCA\Pipelinq\Service\DateBounds;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The small private rules the timeline and worklog are built from.
 */
#[CoversClass(\OCA\Pipelinq\Service\ActivityTimelineService::class)]
#[UsesClass(\OCA\Pipelinq\Service\DateBounds::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ActivityTimelineRulesTest extends TestCase {

	/**
	 * Call one private method of a service built over mocks.
	 *
	 * @param string            $method    The private method name.
	 * @param array<int, mixed> $arguments The arguments, in order.
	 *
	 * @return mixed The method's return value.
	 */
	private function call(string $method, array $arguments): mixed {
		$service = new ActivityTimelineService(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			ticketService: $this->createMock(originalClassName: TicketService::class),
			reader: $this->createMock(originalClassName: ActivityTimelineReader::class),
			itemNormalizer: $this->createMock(originalClassName: ActivityItemNormalizer::class),
			registerResolver: new RegisterResolverService(appConfig: $this->createMock(originalClassName: IAppConfig::class)),
		);

		$reflection = new ReflectionMethod($service, $method);
		return $reflection->invokeArgs($service, $arguments);
	}//end call()

	/**
	 * A comma-separated types string is trimmed, lower-cased and stripped of unknown values.
	 *
	 * @return void
	 */
	public function testTypesStringIsSplitAndLowerCased(): void {
		$this->assertSame(expected: ['task', 'email'], actual: $this->call(method: 'normaliseTypes', arguments: ['Task, Email, unknown']));
	}//end testTypesStringIsSplitAndLowerCased()

	/**
	 * Empty string, null and an empty list all mean no type filter.
	 *
	 * @return void
	 */
	public function testEmptyTypesDisableTheFilter(): void {
		$this->assertNull(actual: $this->call(method: 'normaliseTypes', arguments: ['']));
		$this->assertNull(actual: $this->call(method: 'normaliseTypes', arguments: [null]));
		$this->assertNull(actual: $this->call(method: 'normaliseTypes', arguments: [[]]));
	}//end testEmptyTypesDisableTheFilter()

	/**
	 * Internal source keys map to public labels; unmapped keys pass through.
	 *
	 * @return void
	 */
	public function testSourceTypesMapToPublicLabels(): void {
		$labels = array_map(
			fn (string $source): string => $this->call(method: 'sourceToActivityType', arguments: [$source]),
			['emailLink', 'calendarLink', 'contactmoment', 'worklog']
		);

		$this->assertSame(expected: ['email', 'calendar', 'contactmoment', 'worklog'], actual: $labels);
	}//end testSourceTypesMapToPublicLabels()

	/**
	 * A save result is a plain array whether it is an entity, an array or another object.
	 *
	 * @return void
	 */
	public function testSaveResultsBecomePlainArrays(): void {
		$entity = new class () {
			/**
			 * A payload without an id.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['title' => 'Belafspraak'];
			}//end getObject()

			/**
			 * The entity uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'u-7';
			}//end getUuid()
		};
		$plain = new class () {
			/**
			 * A public field.
			 *
			 * @var string
			 */
			public string $id = 'p-1';
		};

		$this->assertSame(expected: ['title' => 'Belafspraak', 'id' => 'u-7'], actual: $this->call(method: 'extractObjectArray', arguments: [$entity]));
		$this->assertSame(expected: ['id' => 'a-1'], actual: $this->call(method: 'extractObjectArray', arguments: [['id' => 'a-1']]));
		$this->assertSame(expected: ['id' => 'p-1'], actual: $this->call(method: 'extractObjectArray', arguments: [$plain]));
	}//end testSaveResultsBecomePlainArrays()

	/**
	 * Without bounds every item passes, dated, undated or unparseable.
	 *
	 * @return void
	 */
	public function testNoBoundsLetEverythingPass(): void {
		$bounds = new DateBounds(from: null, to: null);
		foreach (['2026-05-24T18:00:00Z', null, 'not-a-date'] as $date) {
			$this->assertTrue(condition: $this->call(method: 'withinDateRange', arguments: [$date, $bounds]));
		}
	}//end testNoBoundsLetEverythingPass()

	/**
	 * A bare to-date covers its whole day; from is inclusive.
	 *
	 * @return void
	 */
	public function testBoundsAreInclusive(): void {
		$to = new DateBounds(from: null, to: '2026-05-24');
		$this->assertTrue(condition: $this->call(method: 'withinDateRange', arguments: ['2026-05-24T18:00:00Z', $to]));
		$from = new DateBounds(from: '2026-05-01T00:00:00Z', to: null);
		$this->assertTrue(condition: $this->call(method: 'withinDateRange', arguments: ['2026-05-01T00:00:00Z', $from]));
	}//end testBoundsAreInclusive()

	/**
	 * A last-30-days filter keeps the recent entries and drops the old ones.
	 *
	 * @return void
	 */
	public function testEntriesOutsideTheRangeAreDropped(): void {
		$bounds = new DateBounds(from: '2026-05-01T00:00:00Z', to: '2026-05-31');
		$kept = [];
		foreach (['2024-05-24T18:00:00Z', '2026-04-30T23:59:59Z', '2026-05-10T09:00:00Z', '2026-06-01T00:00:00Z'] as $date) {
			if ($this->call(method: 'withinDateRange', arguments: [$date, $bounds]) === true) {
				$kept[] = $date;
			}
		}

		$this->assertSame(expected: ['2026-05-10T09:00:00Z'], actual: $kept);
	}//end testEntriesOutsideTheRangeAreDropped()

	/**
	 * Undated and unparseable items are excluded once any bound is set.
	 *
	 * @return void
	 */
	public function testUndatedAndUnparseableItemsAreExcluded(): void {
		foreach ([new DateBounds(from: '2026-05-01', to: null), new DateBounds(from: null, to: '2026-05-31')] as $bounds) {
			$this->assertFalse(condition: $this->call(method: 'withinDateRange', arguments: [null, $bounds]));
			$this->assertFalse(condition: $this->call(method: 'withinDateRange', arguments: ['', $bounds]));
			$this->assertFalse(condition: $this->call(method: 'withinDateRange', arguments: ['not-a-date', $bounds]));
		}
	}//end testUndatedAndUnparseableItemsAreExcluded()

	/**
	 * Durations parse to seconds; empty and garbage input count as zero.
	 *
	 * @return void
	 */
	public function testDurationsParseToSeconds(): void {
		$this->assertSame(expected: 9000, actual: $this->call(method: 'isoDurationToSeconds', arguments: ['PT2H30M']));
		$this->assertSame(expected: 0, actual: $this->call(method: 'isoDurationToSeconds', arguments: ['']));
		$this->assertSame(expected: 0, actual: $this->call(method: 'isoDurationToSeconds', arguments: ['not-a-duration']));
	}//end testDurationsParseToSeconds()

	/**
	 * Seconds format as compact durations: zero components dropped, PT0S for nothing, S kept alone.
	 *
	 * @return void
	 */
	public function testSecondsFormatAsDurations(): void {
		$this->assertSame(expected: 'PT2H30M', actual: $this->call(method: 'secondsToIsoDuration', arguments: [9000]));
		$this->assertSame(expected: 'PT0S', actual: $this->call(method: 'secondsToIsoDuration', arguments: [0]));
		$this->assertSame(expected: 'PT0S', actual: $this->call(method: 'secondsToIsoDuration', arguments: [-5]));
		$this->assertSame(expected: 'PT45S', actual: $this->call(method: 'secondsToIsoDuration', arguments: [45]));
		$this->assertSame(expected: 'PT1H5S', actual: $this->call(method: 'secondsToIsoDuration', arguments: [3605]));
		$this->assertSame(expected: 'PT1M1S', actual: $this->call(method: 'secondsToIsoDuration', arguments: [61]));
	}//end testSecondsFormatAsDurations()
}//end class
