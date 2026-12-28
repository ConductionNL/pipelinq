<?php

/**
 * Unit tests for WatchOutcome.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Competitor
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-a-watch-event-is-written-once-per-watch-and-url
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Competitor;

use OCA\Pipelinq\Service\Competitor\WatchOutcome;
use PHPUnit\Framework\TestCase;

/**
 * The result of one watch run.
 */
class WatchOutcomeTest extends TestCase {

	/**
	 * A seen run succeeds and carries its items and state.
	 *
	 * @return void
	 */
	public function testSeenSucceedsAndCarriesItemsAndState(): void {
		$outcome = WatchOutcome::seen(items: [['url' => 'https://a.example']], state: ['etag' => 'x']);

		$this->assertTrue(condition: $outcome->succeeded());
		$this->assertSame(expected: WatchOutcome::OK, actual: $outcome->outcome);
		$this->assertSame(expected: '', actual: $outcome->reason);
		$this->assertSame(expected: [['url' => 'https://a.example']], actual: $outcome->items);
		$this->assertSame(expected: ['etag' => 'x'], actual: $outcome->state);
	}//end testSeenSucceedsAndCarriesItemsAndState()

	/**
	 * A failed run does not succeed and carries its reason and no items.
	 *
	 * @return void
	 */
	public function testFailedDoesNotSucceedAndCarriesTheReason(): void {
		$outcome = WatchOutcome::failed(outcome: 'refused', reason: 'The site answered 403.');

		$this->assertFalse(condition: $outcome->succeeded());
		$this->assertSame(expected: 'refused', actual: $outcome->outcome);
		$this->assertSame(expected: 'The site answered 403.', actual: $outcome->reason);
		$this->assertSame(expected: [], actual: $outcome->items);
		$this->assertSame(expected: [], actual: $outcome->state);
	}//end testFailedDoesNotSucceedAndCarriesTheReason()

	/**
	 * A seen run with nothing found still succeeds.
	 *
	 * @return void
	 */
	public function testSeenWithNothingFoundStillSucceeds(): void {
		$this->assertTrue(condition: WatchOutcome::seen(items: [])->succeeded());
	}//end testSeenWithNothingFoundStillSucceeds()
}//end class
