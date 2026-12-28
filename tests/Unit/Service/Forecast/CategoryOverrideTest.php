<?php

/**
 * Unit tests for CategoryOverride.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Forecast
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

namespace OCA\Pipelinq\Tests\Unit\Service\Forecast;

use Error;
use OCA\Pipelinq\Service\Forecast\CategoryOverride;
use PHPUnit\Framework\TestCase;

/**
 * A category override names the category and its override row, or none.
 */
class CategoryOverrideTest extends TestCase {

	/**
	 * The override keeps the category and the row it was given.
	 *
	 * @return void
	 */
	public function testKeepsTheCategoryAndTheRow(): void {
		$row      = ['category' => 'commit', 'amount' => 1200.0];
		$override = new CategoryOverride(category: 'commit', row: $row);

		$this->assertSame(expected: 'commit', actual: $override->category);
		$this->assertSame(expected: $row, actual: $override->row);
	}//end testKeepsTheCategoryAndTheRow()

	/**
	 * A category without an override carries a null row.
	 *
	 * @return void
	 */
	public function testACategoryWithoutAnOverrideHasNoRow(): void {
		$override = new CategoryOverride(category: 'pipeline', row: null);

		$this->assertNull(actual: $override->row);
	}//end testACategoryWithoutAnOverrideHasNoRow()

	/**
	 * The category cannot be changed.
	 *
	 * @return void
	 */
	public function testTheCategoryCannotBeChanged(): void {
		$override = new CategoryOverride(category: 'commit', row: null);

		$this->expectException(exception: Error::class);
		$override->category = 'best-case';
	}//end testTheCategoryCannotBeChanged()
}//end class
