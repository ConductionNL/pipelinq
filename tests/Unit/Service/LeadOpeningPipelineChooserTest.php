<?php

/**
 * Unit tests for LeadOpeningPipelineChooser.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LeadOpeningPipelineChooser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Where the Leads list opens (REQ-RAF-021).
 */
#[CoversClass(LeadOpeningPipelineChooser::class)]
class LeadOpeningPipelineChooserTest extends TestCase {

	/**
	 * The shipped Sales default without leads next to the demo seed's default.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function pipelines(): array {
		return [
			['id' => 'sales', 'isDefault' => true],
			['id' => 'demo', 'isDefault' => true],
			['id' => 'other'],
		];
	}//end pipelines()

	/**
	 * The default pipeline with the most open leads wins over a busier non-default one.
	 *
	 * @return void
	 */
	public function testBusiestDefaultWins(): void {
		$chosen = (new LeadOpeningPipelineChooser())->choose(
			pipelines: self::pipelines(),
			openCounts: ['sales' => 0, 'demo' => 4, 'other' => 9]
		);
		$this->assertSame(expected: 'demo', actual: $chosen);
	}//end testBusiestDefaultWins()

	/**
	 * With no open lead in any default, the busiest pipeline wins.
	 *
	 * @return void
	 */
	public function testBusiestPipelineWhenDefaultsAreEmpty(): void {
		$chosen = (new LeadOpeningPipelineChooser())->choose(
			pipelines: self::pipelines(),
			openCounts: ['other' => 2]
		);
		$this->assertSame(expected: 'other', actual: $chosen);
	}//end testBusiestPipelineWhenDefaultsAreEmpty()

	/**
	 * With no open leads at all, the first default pipeline is chosen.
	 *
	 * @return void
	 */
	public function testFirstDefaultWithoutOpenLeads(): void {
		$chosen = (new LeadOpeningPipelineChooser())->choose(pipelines: self::pipelines(), openCounts: []);
		$this->assertSame(expected: 'sales', actual: $chosen);
	}//end testFirstDefaultWithoutOpenLeads()

	/**
	 * Without a default and without open leads, the first pipeline is chosen.
	 *
	 * @return void
	 */
	public function testFirstPipelineWithoutDefault(): void {
		$chosen = (new LeadOpeningPipelineChooser())->choose(
			pipelines: [['id' => ''], ['id' => 'b'], ['id' => 'c']],
			openCounts: []
		);
		$this->assertSame(expected: 'b', actual: $chosen);
	}//end testFirstPipelineWithoutDefault()

	/**
	 * A tie goes to the pipeline listed first.
	 *
	 * @return void
	 */
	public function testTieGoesToTheFirst(): void {
		$chosen = (new LeadOpeningPipelineChooser())->choose(
			pipelines: [['id' => 'a'], ['id' => 'b']],
			openCounts: ['a' => 3, 'b' => 3]
		);
		$this->assertSame(expected: 'a', actual: $chosen);
	}//end testTieGoesToTheFirst()

	/**
	 * No pipelines means nothing to open on.
	 *
	 * @return void
	 */
	public function testNoPipelines(): void {
		$this->assertSame(expected: '', actual: (new LeadOpeningPipelineChooser())->choose(pipelines: [], openCounts: []));
	}//end testNoPipelines()
}//end class
