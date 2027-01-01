<?php

/**
 * Unit tests for SegmentNarrowing.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-03-segment-groups-its-rules/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\ListQueryWhereCapability;
use OCA\Pipelinq\Service\Marketing\SegmentNarrowing;
use OCA\Pipelinq\Service\Marketing\SegmentQueryCompiler;
use OCA\Pipelinq\Service\Marketing\SegmentRuleValidator;
use OCA\Pipelinq\Service\Marketing\SegmentSignalService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The `_where` a segment's rules narrow its rows with, and when there is none.
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\SegmentNarrowing::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\SegmentQueryCompiler::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\SegmentRuleValidator::class)]
class SegmentNarrowingTest extends TestCase {

	/**
	 * Signals where only `engagementScore` is a derived field.
	 *
	 * @return SegmentSignalService The signals.
	 */
	private function signals(): SegmentSignalService {
		$signals = $this->createMock(SegmentSignalService::class);
		$signals->method('isSignalField')->willReturnCallback(static fn (string $field): bool => $field === 'engagementScore');
		return $signals;
	}//end signals()

	/**
	 * A capability that answers the given availability.
	 *
	 * @param bool $available Whether OpenRegister takes `_where`.
	 *
	 * @return ListQueryWhereCapability The capability.
	 */
	private function capability(bool $available): ListQueryWhereCapability {
		$capability = $this->createMock(ListQueryWhereCapability::class);
		$capability->method('isAvailable')->willReturn($available);
		return $capability;
	}//end capability()

	/**
	 * Without OpenRegister's `_where` there is no narrowing and nothing is compiled.
	 *
	 * @return void
	 */
	public function testNoNarrowingWithoutTheCapability(): void {
		$compiler = $this->createMock(SegmentQueryCompiler::class);
		$compiler->expects($this->never())->method('where');

		$withoutCapability = new SegmentNarrowing(signals: $this->signals(), compiler: $compiler);
		$unavailable       = new SegmentNarrowing(signals: $this->signals(), whereCapability: $this->capability(available: false), compiler: $compiler);

		$this->assertFalse($withoutCapability->available());
		$this->assertFalse($unavailable->available());
		$this->assertNull($withoutCapability->where(rules: ['field' => 'city'], properties: []));
		$this->assertNull($unavailable->where(rules: ['field' => 'city'], properties: []));
	}//end testNoNarrowingWithoutTheCapability()

	/**
	 * Without rules there is no narrowing.
	 *
	 * @return void
	 */
	public function testNoNarrowingWithoutRules(): void {
		$narrowing = new SegmentNarrowing(signals: $this->signals(), whereCapability: $this->capability(available: true));

		$this->assertTrue($narrowing->available());
		$this->assertNull($narrowing->where(rules: null, properties: ['city' => ['type' => 'string']]));
	}//end testNoNarrowingWithoutRules()

	/**
	 * The rules are compiled against the stored columns only; a derived signal is left out.
	 *
	 * @return void
	 */
	public function testCompilesAgainstStoredColumnsOnly(): void {
		$rules    = ['field' => 'city', 'operator' => 'eq', 'value' => 'Utrecht'];
		$compiler = $this->createMock(SegmentQueryCompiler::class);
		$compiler->expects($this->once())->method('where')
			->with($rules, ['city' => 'string', 'employees' => 'integer'])
			->willReturn(['city' => 'Utrecht']);

		$narrowing = new SegmentNarrowing(
			signals: $this->signals(),
			whereCapability: $this->capability(available: true),
			compiler: $compiler,
			validator: new SegmentRuleValidator()
		);

		$where = $narrowing->where(
			rules: $rules,
			properties: [
				'city'            => ['type' => 'string'],
				'employees'       => ['type' => 'integer'],
				'engagementScore' => ['type' => 'number'],
			]
		);

		$this->assertSame(['city' => 'Utrecht'], $where);
	}//end testCompilesAgainstStoredColumnsOnly()
}//end class
