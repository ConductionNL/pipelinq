<?php

/**
 * Scenario tests for the prospect fit score, using the exact figures from the spec.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-fit-scoring
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ProspectScoringService;
use PHPUnit\Framework\TestCase;

/**
 * The high-, partial- and low-fit scenarios of the Prospect Fit Scoring requirement.
 */
class ProspectFitScenarioTest extends TestCase {

	/**
	 * The ICP criteria shared by the three scenarios.
	 *
	 * @var array<string, mixed>
	 */
	private const CRITERIA = [
		'sbiCodes'         => ['62'],
		'employeeCountMin' => 10,
		'employeeCountMax' => 100,
		'provinces'        => ['Noord-Holland'],
		'legalForms'       => ['BV'],
	];


	/**
	 * A 6201 BV with 45 employees in Noord-Holland scores 100.
	 *
	 * @return void
	 */
	public function testHighFitProspectScoresHundred(): void {
		$result = (new ProspectScoringService())->score(
			prospect: [
				'sbiCode'       => '6201',
				'employeeCount' => 45,
				'address'       => ['city' => 'Amsterdam', 'province' => 'Noord-Holland'],
				'legalForm'     => 'BV',
				'isActive'      => true,
			],
			criteria: self::CRITERIA
		);

		$this->assertSame(
			expected: ['sbiMatch' => 30, 'employeeMatch' => 25, 'locationMatch' => 20, 'legalFormMatch' => 15, 'activeMatch' => 10],
			actual: $result['fitBreakdown']
		);
		$this->assertSame(expected: 100, actual: $result['fitScore']);
	}//end testHighFitProspectScoresHundred()


	/**
	 * A 6209 BV with 200 employees in Utrecht scores 55.
	 *
	 * @return void
	 */
	public function testPartialFitProspectScoresFiftyFive(): void {
		$result = (new ProspectScoringService())->score(
			prospect: [
				'sbiCode'       => '6209',
				'employeeCount' => 200,
				'address'       => ['city' => 'Utrecht', 'province' => 'Utrecht'],
				'legalForm'     => 'BV',
				'isActive'      => true,
			],
			criteria: self::CRITERIA
		);

		$this->assertSame(
			expected: ['sbiMatch' => 30, 'employeeMatch' => 0, 'locationMatch' => 0, 'legalFormMatch' => 15, 'activeMatch' => 10],
			actual: $result['fitBreakdown']
		);
		$this->assertSame(expected: 55, actual: $result['fitScore']);
	}//end testPartialFitProspectScoresFiftyFive()


	/**
	 * A 4711 Eenmanszaak with 5 employees in Groningen scores 10.
	 *
	 * @return void
	 */
	public function testLowFitProspectScoresTen(): void {
		$result = (new ProspectScoringService())->score(
			prospect: [
				'sbiCode'       => '4711',
				'employeeCount' => 5,
				'address'       => ['city' => 'Groningen', 'province' => 'Groningen'],
				'legalForm'     => 'Eenmanszaak',
				'isActive'      => true,
			],
			criteria: self::CRITERIA
		);

		$this->assertSame(
			expected: ['sbiMatch' => 0, 'employeeMatch' => 0, 'locationMatch' => 0, 'legalFormMatch' => 0, 'activeMatch' => 10],
			actual: $result['fitBreakdown']
		);
		$this->assertSame(expected: 10, actual: $result['fitScore']);
	}//end testLowFitProspectScoresTen()
}//end class
