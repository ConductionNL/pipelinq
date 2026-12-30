<?php

/**
 * Behavioural tests for the TrimmedRequestText trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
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

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\TrimmedRequestText;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request parameter reads as trimmed text, and anything that is not a string reads as empty.
 */
#[CoversClass(\OCA\Pipelinq\Controller\Support\TrimmedRequestText::class)]
class TrimmedRequestTextTest extends TestCase {

	/**
	 * Text is trimmed, and anything that is not a string reads as empty.
	 *
	 * @return void
	 */
	public function testTextTrimsStringsAndRejectsOthers(): void {
		$params = ['name' => '  Sanne de Vries ', 'number' => 12, 'list' => ['a']];
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));
		$host = new class($request) {
			use TrimmedRequestText;

			/**
			 * @param IRequest $request The request.
			 */
			public function __construct(private IRequest $request) {
			}

			/**
			 * @param string $name Parameter name.
			 *
			 * @return string
			 */
			public function callText(string $name): string {
				return $this->text($name);
			}
		};

		$this->assertSame('Sanne de Vries', $host->callText('name'));
		$this->assertSame('', $host->callText('number'));
		$this->assertSame('', $host->callText('list'));
		$this->assertSame('', $host->callText('missing'));
	}//end testTextTrimsStringsAndRejectsOthers()
}//end class
