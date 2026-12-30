<?php

/**
 * Unit tests for FieldMatch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\FieldMatch;
use PHPUnit\Framework\TestCase;

/**
 * A field match names the field and the value it matched on.
 */
class FieldMatchTest extends TestCase {

	/**
	 * The match keeps the field and the value, in that order.
	 *
	 * @return void
	 */
	public function testKeepsTheFieldAndTheValue(): void {
		$match = new FieldMatch(field: 'email', value: 'info@example.com');

		$this->assertSame(expected: 'email', actual: $match->field);
		$this->assertSame(expected: 'info@example.com', actual: $match->value);
	}//end testKeepsTheFieldAndTheValue()

	/**
	 * The matched value cannot be changed.
	 *
	 * @return void
	 */
	public function testTheValueCannotBeChanged(): void {
		$match = new FieldMatch(field: 'email', value: 'info@example.com');

		$this->expectException(exception: Error::class);
		$match->value = 'other@example.com';
	}//end testTheValueCannotBeChanged()
}//end class
