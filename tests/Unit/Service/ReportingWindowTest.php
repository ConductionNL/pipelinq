<?php

/**
 * Whether a moment falls inside a reporting window, bounds included.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReportingWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The inclusive bounds of a reporting window.
 */
#[CoversClass(\OCA\Pipelinq\Service\ReportingWindow::class)]
class ReportingWindowTest extends TestCase {

	/**
	 * Both bounds belong to the window, and a moment between them is inside.
	 *
	 * @return void
	 */
	public function testTheBoundsAndTheMomentsBetweenThemAreInside(): void {
		$window = new ReportingWindow(startTs: 1000, lastTs: 2000);

		$this->assertTrue(condition: $window->contains(timestamp: 1000));
		$this->assertTrue(condition: $window->contains(timestamp: 1500));
		$this->assertTrue(condition: $window->contains(timestamp: 2000));
	}//end testTheBoundsAndTheMomentsBetweenThemAreInside()

	/**
	 * A moment just outside either bound, or no moment at all, is outside.
	 *
	 * @return void
	 */
	public function testMomentsOutsideTheBoundsAndNullAreOutside(): void {
		$window = new ReportingWindow(startTs: 1000, lastTs: 2000);

		$this->assertFalse(condition: $window->contains(timestamp: 999));
		$this->assertFalse(condition: $window->contains(timestamp: 2001));
		$this->assertFalse(condition: $window->contains(timestamp: null));
	}//end testMomentsOutsideTheBoundsAndNullAreOutside()
}//end class
