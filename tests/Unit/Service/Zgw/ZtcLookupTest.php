<?php

/**
 * Unit tests for ZtcLookup.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Service\Zgw\ZtcLookup;
use PHPUnit\Framework\TestCase;

/**
 * A catalogue lookup by description.
 */
class ZtcLookupTest extends TestCase {

	/**
	 * The query asks for the description and only final versions.
	 *
	 * @return void
	 */
	public function testTheQueryAsksForDefinitiveVersionsOnly(): void {
		$lookup = new ZtcLookup(resourceType: 'zaaktypen', omschrijving: 'Bezwaar');

		$this->assertSame(expected: ['omschrijving' => 'Bezwaar', 'status' => 'definitief'], actual: $lookup->query());
	}//end testTheQueryAsksForDefinitiveVersionsOnly()

	/**
	 * Extra query parameters are added and can override the status.
	 *
	 * @return void
	 */
	public function testExtraQueryIsMergedAndMayOverrideTheStatus(): void {
		$lookup = new ZtcLookup(resourceType: 'zaaktypen', omschrijving: 'Bezwaar', extraQuery: ['catalogus' => 'c-1', 'status' => 'concept']);

		$this->assertSame(expected: ['omschrijving' => 'Bezwaar', 'status' => 'concept', 'catalogus' => 'c-1'], actual: $lookup->query());
	}//end testExtraQueryIsMergedAndMayOverrideTheStatus()

	/**
	 * The cache key separates lookups that differ only by their extra query.
	 *
	 * @return void
	 */
	public function testTheCacheKeyDiffersWithTheExtraQuery(): void {
		$plain = new ZtcLookup(resourceType: 'zaaktypen', omschrijving: 'Bezwaar');
		$scoped = new ZtcLookup(resourceType: 'zaaktypen', omschrijving: 'Bezwaar', extraQuery: ['catalogus' => 'c-1']);

		$this->assertSame(expected: 'Bezwaar|[]', actual: $plain->cacheKey());
		$this->assertSame(expected: 'Bezwaar|{"catalogus":"c-1"}', actual: $scoped->cacheKey());
	}//end testTheCacheKeyDiffersWithTheExtraQuery()
}//end class
