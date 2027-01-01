<?php

/**
 * Tests for ProspectLens.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Service\ProspectLens;
use PHPUnit\Framework\TestCase;

/**
 * The lenses keep the prospects the list view kept in the browser.
 */
class ProspectLensTest extends TestCase {

	/**
	 * The prospects every test reads, by name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function prospects(): array {
		return [
			['name' => 'fit', 'fitScore' => 71, 'registrationDate' => '2026-01-01'],
			['name' => 'edge', 'fitScore' => 70, 'registrationDate' => '2026-12-31'],
			['name' => 'new', 'fitScore' => 10, 'registrationDate' => '2026-12-26T12:00:00+00:00'],
			['name' => 'future', 'fitScore' => 10, 'registrationDate' => '2027-01-03'],
			['name' => 'nodate', 'fitScore' => 90],
			['name' => 'baddate', 'fitScore' => 0, 'registrationDate' => 'not a date'],
		];
	}//end prospects()

	/**
	 * The names of the prospects a lens keeps.
	 *
	 * @param string $lens The lens.
	 *
	 * @return array<int, string>
	 */
	private static function kept(string $lens): array {
		$now = new DateTimeImmutable(datetime: '2027-01-02T12:00:00+00:00');

		return array_column(array: (new ProspectLens(lens: $lens, now: $now))->apply(prospects: self::prospects()), column_key: 'name');
	}//end kept()

	/**
	 * Good fit keeps a score above 70, not 70 itself.
	 *
	 * @return void
	 */
	public function testGoodFitKeepsScoresAboveSeventy(): void {
		$this->assertSame(expected: ['fit', 'nodate'], actual: self::kept(lens: 'good-fit'));
	}//end testGoodFitKeepsScoresAboveSeventy()

	/**
	 * New keeps a registration in the seven days up to now, not one in the future or without a readable date.
	 *
	 * @return void
	 */
	public function testNewKeepsTheLastSevenDays(): void {
		$this->assertSame(expected: ['edge', 'new'], actual: self::kept(lens: 'new'));
	}//end testNewKeepsTheLastSevenDays()

	/**
	 * No lens, or one the list does not know, keeps every prospect in order.
	 *
	 * @return void
	 */
	public function testAnyOtherLensKeepsEveryProspect(): void {
		$all = ['fit', 'edge', 'new', 'future', 'nodate', 'baddate'];
		$this->assertSame(expected: $all, actual: self::kept(lens: ''));
		$this->assertSame(expected: $all, actual: self::kept(lens: 'everything'));
	}//end testAnyOtherLensKeepsEveryProspect()

	/**
	 * Narrowing recounts the total over every match, then cuts to the limit.
	 *
	 * @return void
	 */
	public function testNarrowCountsEveryMatchThenCutsToTheLimit(): void {
		$lens   = new ProspectLens(lens: 'good-fit', now: new DateTimeImmutable(datetime: '2027-01-02T12:00:00+00:00'));
		$result = ['prospects' => self::prospects(), 'total' => 6, 'displayed' => 6];

		$cut = $lens->narrow(result: $result, limit: 1);
		$this->assertSame(expected: 2, actual: $cut['total']);
		$this->assertSame(expected: 1, actual: $cut['displayed']);
		$this->assertSame(expected: ['fit'], actual: array_column(array: $cut['prospects'], column_key: 'name'));

		$all = $lens->narrow(result: $result, limit: 0);
		$this->assertSame(expected: 2, actual: $all['displayed']);
	}//end testNarrowCountsEveryMatchThenCutsToTheLimit()
}
