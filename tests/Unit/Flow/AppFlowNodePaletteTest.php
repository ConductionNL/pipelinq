<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Flow\AppFlowNodePalette;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The two node-contract methods the palette trait implements.
 */
interface PaletteContract {

	/**
	 * Test double method.
	 *
	 * @return mixed
	 */
	public function getIcon(): string;

	/**
	 * Test double method.
	 *
	 * @param mixed $scope Value.
	 *
	 * @return mixed
	 */
	public function isAvailableForScope(int $scope): bool;
}//end interface

/**
 * The palette icon and scope shared by the journey and contact-identity nodes.
 *
 * @spec exclude shared plumbing of the flow nodes that use it, no spec surface of its own.
 */
#[CoversNothing]
class AppFlowNodePaletteTest extends TestCase {

	/**
	 * The icon is the app icon as an absolute URL, and every scope is offered.
	 *
	 * @return void
	 */
	public function testIconIsTheAbsoluteAppIconAndEveryScopeIsOffered(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('imagePath')->with('pipelinq', 'app.svg')->willReturn('/img/app.svg');
		$urls->expects($this->once())->method('getAbsoluteURL')->with('/img/app.svg')->willReturn('https://nc.test/img/app.svg');

		$node = new class($urls) implements PaletteContract {
			use AppFlowNodePalette;

			/**
			 * Test double method.
			 *
			 * @param IURLGenerator $urls Value.
			 *
			 * @return mixed
			 */
			public function __construct(private IURLGenerator $urls) {
			}
		};

		$this->assertSame('https://nc.test/img/app.svg', $node->getIcon());
		$this->assertTrue($node->isAvailableForScope(0));
		$this->assertTrue($node->isAvailableForScope(2));
	}//end testIconIsTheAbsoluteAppIconAndEveryScopeIsOffered()
}//end class
