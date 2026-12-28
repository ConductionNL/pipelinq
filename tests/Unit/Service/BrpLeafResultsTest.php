<?php

/**
 * Unit tests for BrpLeafResults.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/brp-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BrpLeafResults;
use PHPUnit\Framework\TestCase;

/**
 * Reading a BRP leaf answer.
 */
class BrpLeafResultsTest extends TestCase {

	/**
	 * Only a payload with a results array has a result list.
	 *
	 * @return void
	 */
	public function testOnlyAResultsArrayIsAResultList(): void {
		$leaf = new BrpLeafResults();

		$this->assertTrue(condition: $leaf->hasResultList(payload: ['results' => []]));
		$this->assertFalse(condition: $leaf->hasResultList(payload: ['results' => 'x']));
		$this->assertFalse(condition: $leaf->hasResultList(payload: ['other' => []]));
		$this->assertFalse(condition: $leaf->hasResultList(payload: 'text'));
		$this->assertFalse(condition: $leaf->hasResultList(payload: null));
	}//end testOnlyAResultsArrayIsAResultList()

	/**
	 * The asked person is the candidate with that BSN, else the first result.
	 *
	 * @return void
	 */
	public function testTheAskedPersonIsTheMatchingBsnElseTheFirst(): void {
		$leaf    = new BrpLeafResults();
		$first   = ['burgerservicenummer' => '111111110', 'naam' => 'Eerste'];
		$matched = ['burgerservicenummer' => '222222220', 'naam' => 'Gevraagd'];

		$this->assertSame(expected: $matched, actual: $leaf->askedPerson(results: [$first, $matched], bsn: '222222220'));
		$this->assertSame(expected: $first, actual: $leaf->askedPerson(results: [$first, $matched], bsn: '999999990'));
	}//end testTheAskedPersonIsTheMatchingBsnElseTheFirst()

	/**
	 * The leaf meta is copied onto the person with its defaults.
	 *
	 * @return void
	 */
	public function testTheLeafMetaIsCopiedOntoThePerson(): void {
		$leaf = new BrpLeafResults();

		$withMeta = $leaf->withLeafMeta(person: ['naam' => 'A'], payload: ['meta' => ['correlationId' => 77, 'durationMs' => '120', 'status' => 206]]);
		$bare     = $leaf->withLeafMeta(person: ['naam' => 'A'], payload: []);

		$this->assertSame(expected: ['naam' => 'A', '_correlationId' => '77', '_responseDurationMs' => 120, '_responseStatus' => 206], actual: $withMeta);
		$this->assertSame(expected: ['naam' => 'A', '_correlationId' => null, '_responseDurationMs' => 0, '_responseStatus' => 200], actual: $bare);
	}//end testTheLeafMetaIsCopiedOntoThePerson()
}//end class
