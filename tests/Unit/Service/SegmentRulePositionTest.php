<?php

/**
 * A segment rule's path grows one segment at a time and keeps its properties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SegmentRulePosition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The position of a segment rule inside its tree.
 */
#[CoversClass(\OCA\Pipelinq\Service\SegmentRulePosition::class)]
class SegmentRulePositionTest extends TestCase {

	/**
	 * A child appends its segment to the path, keeps the properties and leaves the parent unchanged.
	 *
	 * @return void
	 */
	public function testAChildAppendsItsSegmentAndKeepsTheProperties(): void {
		$properties = ['status' => ['type' => 'string']];
		$root       = new SegmentRulePosition(path: 'rules', properties: $properties);

		$child      = $root->child(segment: '[0]');
		$grandchild = $child->child(segment: '.value');

		$this->assertSame(expected: 'rules[0]', actual: $child->path);
		$this->assertSame(expected: 'rules[0].value', actual: $grandchild->path);
		$this->assertSame(expected: $properties, actual: $grandchild->properties);
		$this->assertSame(expected: 'rules', actual: $root->path);
	}//end testAChildAppendsItsSegmentAndKeepsTheProperties()
}//end class
