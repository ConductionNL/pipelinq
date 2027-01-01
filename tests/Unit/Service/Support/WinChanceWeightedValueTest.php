<?php

/**
 * Behavioural tests for the WinChanceWeightedValue trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\WinChanceWeightedValue;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * The value is weighted by the clamped score, else the stage's chance, else 0.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\WinChanceWeightedValue::class)]
class WinChanceWeightedValueTest extends TestCase {

	/**
	 * @return void
	 */
	public function testBehaviour(): void {
		$host = new class {
			use WinChanceWeightedValue;

			/**
			 * @param string $method  The private method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};

		$this->assertSame(50.0, $host->call('winChanceWeightedValue', ['value' => 100, 'qualificationScore' => 50]));
		$this->assertSame(100.0, $host->call('winChanceWeightedValue', ['value' => 100, 'qualificationScore' => 150]));
		$this->assertSame(0.0, $host->call('winChanceWeightedValue', ['value' => 100, 'qualificationScore' => 'n/a']));

		// Without a score the stage's win chance weighs, clamped; a score still wins.
		$this->assertSame(30.0, $host->call('winChanceWeightedValue', ['value' => 100], 30));
		$this->assertSame(90.0, $host->call('winChanceWeightedValue', ['value' => 100, 'qualificationScore' => null], 90.0));
		$this->assertSame(100.0, $host->call('winChanceWeightedValue', ['value' => 100], 120));
		$this->assertSame(0.0, $host->call('winChanceWeightedValue', ['value' => 100], -5));
		$this->assertSame(50.0, $host->call('winChanceWeightedValue', ['value' => 100, 'qualificationScore' => 50], 90));
		$this->assertSame(0.0, $host->call('winChanceWeightedValue', ['value' => 100], null));

		// The stage chances come from pipeline.stages[].probability, keyed by pipeline id and stage name.
		$chances = $host->call('stageChances', [
			[
				'id'     => 'p1',
				'stages' => [
					['name' => 'Gekwalificeerd', 'probability' => 30],
					['name' => 'Voorstel', 'probability' => '50'],
					['name' => 'Zonder kans'],
				],
			],
			['@self' => ['id' => 'p2'], 'stages' => [['name' => 'Voorstel', 'probability' => 90]]],
			['stages' => [['name' => 'Wees', 'probability' => 10]]],
		]);
		$this->assertSame(
			['p1' => ['Gekwalificeerd' => 30.0, 'Voorstel' => 50.0], 'p2' => ['Voorstel' => 90.0]],
			$chances
		);
		$this->assertSame(90.0, $host->call('stageChanceOf', ['pipeline' => 'p2', 'stage' => 'Voorstel'], $chances));
		$this->assertNull($host->call('stageChanceOf', ['pipeline' => 'p1', 'stage' => 'Zonder kans'], $chances));
		$this->assertNull($host->call('stageChanceOf', ['stage' => 'Voorstel'], $chances));
	}//end testBehaviour()
}//end class
