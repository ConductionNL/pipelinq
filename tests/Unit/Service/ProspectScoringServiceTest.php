<?php

/**
 * Unit tests for ProspectScoringService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ProspectScoringService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProspectScoringService.
 */
class ProspectScoringServiceTest extends TestCase {
	/**
	 * The service under test.
	 *
	 * @var ProspectScoringService
	 */
	private ProspectScoringService $service;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new ProspectScoringService();
	}//end setUp()

	/**
	 * A score falls in the band the list shows: high above 70, medium from 40, low below.
	 *
	 * @return void
	 */
	public function testBandBoundaries(): void {
		$this->assertSame(
			expected: ['low', 'low', 'medium', 'medium', 'medium', 'high', 'high'],
			actual: array_map(
				callback: static fn (int $score): string => ProspectScoringService::band(score: $score),
				array: [0, 39, 40, 55, 70, 71, 100]
			)
		);
	}//end testBandBoundaries()

	/**
	 * A scored prospect carries the band of its own score.
	 *
	 * @return void
	 */
	public function testScoredProspectCarriesItsBand(): void {
		$scored = $this->service->score(prospect: [], criteria: []);

		$this->assertSame(expected: ProspectScoringService::band(score: $scored['fitScore']), actual: $scored['scoreBand']);
	}//end testScoredProspectCarriesItsBand()

	/**
	 * Test that a perfect prospect gets the maximum score of 100.
	 *
	 * @return void
	 */
	public function testScorePerfectMatch(): void {
		$prospect = [
			'sbiCode' => '6201',
			'employeeCount' => 50,
			'address' => ['province' => 'Zuid-Holland'],
			'legalForm' => 'BV',
			'isActive' => true,
		];

		$criteria = [
			'sbiCodes' => ['6201'],
			'employeeCountMin' => 10,
			'employeeCountMax' => 100,
			'provinces' => ['Zuid-Holland'],
			'legalForms' => ['BV'],
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(100, $result['fitScore']);
		$this->assertSame(30, $result['fitBreakdown']['sbiMatch']);
		$this->assertSame(25, $result['fitBreakdown']['employeeMatch']);
		$this->assertSame(20, $result['fitBreakdown']['locationMatch']);
		$this->assertSame(15, $result['fitBreakdown']['legalFormMatch']);
		$this->assertSame(10, $result['fitBreakdown']['activeMatch']);
	}//end testScorePerfectMatch()

	/**
	 * Test that a prospect matching no criteria gets a score of 0.
	 *
	 * @return void
	 */
	public function testScoreNoMatch(): void {
		$prospect = [
			'sbiCode' => '9999',
			'employeeCount' => 5,
			'address' => ['province' => 'Friesland'],
			'legalForm' => 'Stichting',
			'isActive' => false,
		];

		$criteria = [
			'sbiCodes' => ['6201'],
			'employeeCountMin' => 10,
			'employeeCountMax' => 100,
			'provinces' => ['Zuid-Holland'],
			'legalForms' => ['BV'],
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(0, $result['fitScore']);
	}//end testScoreNoMatch()

	/**
	 * Test that an empty prospect against empty criteria scores 0.
	 *
	 * @return void
	 */
	public function testScoreEmptyData(): void {
		$result = $this->service->score(prospect: [], criteria: []);

		$this->assertSame(0, $result['fitScore']);
		$this->assertArrayHasKey('fitBreakdown', $result);
	}//end testScoreEmptyData()

	/**
	 * Test that SBI prefix matching works (e.g. "6201" matches target "62").
	 *
	 * @return void
	 */
	public function testScoreSbiPrefixMatch(): void {
		$prospect = [
			'sbiCode' => '6201',
			'isActive' => false,
		];

		$criteria = [
			'sbiCodes' => ['62'],
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(30, $result['fitBreakdown']['sbiMatch']);
	}//end testScoreSbiPrefixMatch()

	/**
	 * Test that employee count open-ended range (no max) works.
	 *
	 * @return void
	 */
	public function testScoreEmployeeCountNoMax(): void {
		$prospect = [
			'employeeCount' => 500,
			'isActive' => false,
		];

		$criteria = [
			'employeeCountMin' => 10,
			'employeeCountMax' => 0,
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(25, $result['fitBreakdown']['employeeMatch']);
	}//end testScoreEmployeeCountNoMax()

	/**
	 * Test that location matching is case-insensitive.
	 *
	 * @return void
	 */
	public function testScoreLocationCaseInsensitive(): void {
		$prospect = [
			'address' => ['province' => ' NOORD-HOLLAND '],
			'isActive' => false,
		];

		$criteria = [
			'provinces' => ['noord-holland'],
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(20, $result['fitBreakdown']['locationMatch']);
	}//end testScoreLocationCaseInsensitive()

	/**
	 * Test that scoreAll returns prospects sorted by fitScore descending.
	 *
	 * @return void
	 */
	public function testScoreAllSortsByFitScoreDescending(): void {
		$prospects = [
			['sbiCode' => '9999', 'isActive' => false],
			['sbiCode' => '6201', 'isActive' => true],
			['sbiCode' => '6201', 'isActive' => false],
		];

		$criteria = [
			'sbiCodes' => ['6201'],
		];

		$result = $this->service->scoreAll(prospects: $prospects, criteria: $criteria);

		$this->assertCount(3, $result);
		// First: SBI match + active = 40.
		$this->assertSame(40, $result[0]['fitScore']);
		// Second: SBI match only = 30.
		$this->assertSame(30, $result[1]['fitScore']);
		// Third: no match = 0.
		$this->assertSame(0, $result[2]['fitScore']);
	}//end testScoreAllSortsByFitScoreDescending()

	/**
	 * Test that null employeeCount yields 0 for employee match.
	 *
	 * @return void
	 */
	public function testScoreNullEmployeeCount(): void {
		$prospect = [
			'isActive' => false,
		];

		$criteria = [
			'employeeCountMin' => 10,
			'employeeCountMax' => 100,
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		$this->assertSame(0, $result['fitBreakdown']['employeeMatch']);
	}//end testScoreNullEmployeeCount()

	/**
	 * Test partial match: only some criteria match.
	 *
	 * @return void
	 */
	public function testScorePartialMatch(): void {
		$prospect = [
			'sbiCode' => '6201',
			'employeeCount' => 50,
			'address' => ['province' => 'Friesland'],
			'legalForm' => 'NV',
			'isActive' => true,
		];

		$criteria = [
			'sbiCodes' => ['6201'],
			'employeeCountMin' => 10,
			'employeeCountMax' => 100,
			'provinces' => ['Zuid-Holland'],
			'legalForms' => ['BV'],
		];

		$result = $this->service->score(prospect: $prospect, criteria: $criteria);

		// SBI (30) + employee (25) + active (10) = 65, no location or legal form.
		$this->assertSame(65, $result['fitScore']);
		$this->assertSame(0, $result['fitBreakdown']['locationMatch']);
		$this->assertSame(0, $result['fitBreakdown']['legalFormMatch']);
	}//end testScorePartialMatch()
	/**
	 * Every scoring rule at once: the breakdown keys and their order, each
	 * rule's points and its miss, trimming and case for location and legal
	 * form, a numeric SBI target, only a literal true as active, and the
	 * prospect's other fields kept.
	 *
	 * @return void
	 */
	public function testEveryScoringRule(): void {
		$criteria = ['sbiCodes' => [62, '47'], 'employeeCountMin' => 5, 'employeeCountMax' => 50, 'provinces' => [' Utrecht '], 'legalForms' => ['BV ']];
		$scored = $this->service->score(
			prospect: ['name' => 'Acme', 'sbiCode' => '6201', 'employeeCount' => 50, 'address' => ['province' => 'utrecht'], 'legalForm' => ' bv', 'isActive' => true],
			criteria: $criteria
		);
		$this->assertSame(
			['name' => 'Acme', 'sbiCode' => '6201', 'employeeCount' => 50, 'address' => ['province' => 'utrecht'], 'legalForm' => ' bv', 'isActive' => true, 'fitScore' => 100,
				'fitBreakdown' => ['sbiMatch' => 30, 'employeeMatch' => 25, 'locationMatch' => 20, 'legalFormMatch' => 15, 'activeMatch' => 10], 'scoreBand' => 'high'],
			$scored
		);

		$scored = $this->service->score(
			prospect: ['sbiCode' => '1062', 'employeeCount' => 51, 'address' => ['province' => 'Gelderland'], 'legalForm' => 'NV', 'isActive' => 1],
			criteria: $criteria
		);
		$this->assertSame(0, $scored['fitScore']);
		$this->assertSame(['sbiMatch' => 0, 'employeeMatch' => 0, 'locationMatch' => 0, 'legalFormMatch' => 0, 'activeMatch' => 0], $scored['fitBreakdown']);

		$scored = $this->service->score(prospect: ['employeeCount' => 4, 'legalForm' => 'bv'], criteria: ['employeeCountMin' => 4, 'legalForms' => ['BV']]);
		$this->assertSame(['sbiMatch' => 0, 'employeeMatch' => 25, 'locationMatch' => 0, 'legalFormMatch' => 15, 'activeMatch' => 0], $scored['fitBreakdown']);
		$this->assertSame(40, $scored['fitScore']);
	}//end testEveryScoringRule()
}//end class
