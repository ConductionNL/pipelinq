<?php

/**
 * Unit tests for SlugMove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair\Support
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

namespace OCA\Pipelinq\Tests\Unit\Repair\Support;

use Error;
use OCA\Pipelinq\Repair\Support\SlugMove;
use PHPUnit\Framework\TestCase;

/**
 * A slug move names the old slug and the one it moves to.
 */
class SlugMoveTest extends TestCase {

	/**
	 * The move keeps the slug it starts from and the slug it ends on, in that order.
	 *
	 * @return void
	 */
	public function testKeepsTheFromAndToSlugs(): void {
		$move = new SlugMove(from: 'old-slug', to: 'new-slug');

		$this->assertSame(expected: 'old-slug', actual: $move->from);
		$this->assertSame(expected: 'new-slug', actual: $move->to);
	}

	/**
	 * A move cannot be re-targeted after it was made.
	 *
	 * @return void
	 */
	public function testTheTargetCannotBeChanged(): void {
		$move = new SlugMove(from: 'old-slug', to: 'new-slug');

		$this->expectException(exception: Error::class);
		$move->to = 'elsewhere';
	}
}
