<?php

/**
 * ProspectRanking tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ExistingClientNames;
use OCA\Pipelinq\Service\ProspectRanking;
use OCA\Pipelinq\Service\ProspectScoringService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * How prospects are ranked: existing clients out, scored, inactive ones dropped.
 */
#[CoversClass(\OCA\Pipelinq\Service\ProspectRanking::class)]
class ProspectRankingTest extends TestCase {

	/**
	 * A ranking whose client filter and scorer pass the prospects through as given.
	 *
	 * @param array $scored The list the scorer answers with.
	 *
	 * @return ProspectRanking
	 */
	private function ranking(array $scored): ProspectRanking {
		$clients = $this->createMock(originalClassName: ExistingClientNames::class);
		$clients->method('exclude')->willReturnCallback(static fn (array $prospects): array => $prospects);
		$scoring = $this->createMock(originalClassName: ProspectScoringService::class);
		$scoring->method('scoreAll')->willReturn($scored);

		return new ProspectRanking(scoring: $scoring, clients: $clients);
	}//end ranking()

	/**
	 * Inactive prospects are dropped by default and the scored order is kept, re-indexed.
	 *
	 * @return void
	 */
	public function testInactiveProspectsAreDroppedByDefault(): void {
		$ranked = $this->ranking(
			scored: [
				['tradeName' => 'A', 'isActive' => false],
				['tradeName' => 'B', 'isActive' => true],
				['tradeName' => 'C'],
			]
		)->rank(prospects: [], criteria: []);

		$this->assertSame(expected: ['B', 'C'], actual: array_column($ranked, 'tradeName'));
		$this->assertSame(expected: [0, 1], actual: array_keys($ranked));
	}//end testInactiveProspectsAreDroppedByDefault()

	/**
	 * Turning excludeInactive off keeps every scored prospect.
	 *
	 * @return void
	 */
	public function testInactiveProspectsStayWhenTheCriteriaAllowIt(): void {
		$scored = [['tradeName' => 'A', 'isActive' => false], ['tradeName' => 'B', 'isActive' => true]];

		$ranked = $this->ranking(scored: $scored)->rank(prospects: [], criteria: ['excludeInactive' => false]);

		$this->assertSame(expected: $scored, actual: $ranked);
	}//end testInactiveProspectsStayWhenTheCriteriaAllowIt()

	/**
	 * Existing clients are removed before scoring, and the criteria reach the scorer.
	 *
	 * @return void
	 */
	public function testClientsAreRemovedBeforeScoring(): void {
		$all      = [['tradeName' => 'Client'], ['tradeName' => 'Prospect']];
		$filtered = [['tradeName' => 'Prospect']];
		$criteria = ['sector' => 'bouw'];

		$clients = $this->createMock(originalClassName: ExistingClientNames::class);
		$clients->expects($this->once())->method('exclude')->with($all)->willReturn($filtered);
		$scoring = $this->createMock(originalClassName: ProspectScoringService::class);
		$scoring->expects($this->once())->method('scoreAll')->with($filtered, $criteria)->willReturn($filtered);

		$ranked = (new ProspectRanking(scoring: $scoring, clients: $clients))->rank(prospects: $all, criteria: $criteria);

		$this->assertSame(expected: $filtered, actual: $ranked);
	}//end testClientsAreRemovedBeforeScoring()

	/**
	 * withoutClients only asks the client filter and does not score.
	 *
	 * @return void
	 */
	public function testWithoutClientsOnlyFiltersTheClients(): void {
		$all      = [['tradeName' => 'Client'], ['tradeName' => 'Prospect']];
		$clients  = $this->createMock(originalClassName: ExistingClientNames::class);
		$clients->method('exclude')->with($all)->willReturn([['tradeName' => 'Prospect']]);
		$scoring = $this->createMock(originalClassName: ProspectScoringService::class);
		$scoring->expects($this->never())->method('scoreAll');

		$result = (new ProspectRanking(scoring: $scoring, clients: $clients))->withoutClients(prospects: $all);

		$this->assertSame(expected: [['tradeName' => 'Prospect']], actual: $result);
	}//end testWithoutClientsOnlyFiltersTheClients()
}//end class
