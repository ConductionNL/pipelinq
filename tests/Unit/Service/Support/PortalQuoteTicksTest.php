<?php

/**
 * Behavioural tests for the PortalQuoteTicks trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

use OCA\Pipelinq\Service\Support\PortalQuoteTicks;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A ticked statement is a literal true.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\PortalQuoteTicks::class)]
#[UsesClass(\OCA\Pipelinq\Portal\PortalQuotes::class)]
class PortalQuoteTicksTest extends TestCase {

	/**
	 * Build a host over the given request.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return object The host.
	 */
	private function host(IRequest $request): object {
		return new class($request) {
			use PortalQuoteTicks;

			/**
			 * @param IRequest $request The request.
			 */
			public function __construct(private IRequest $request) {
			}

			/**
			 * @return array<int, string>
			 */
			public function callTicked(): array {
				return $this->ticked();
			}
		};
	}//end host()

	/**
	 * Only a boolean true or the string 'true' counts as ticked.
	 *
	 * @return void
	 */
	public function testTickedKeepsOnlyTrueStatements(): void {
		$params = [
			'statementRead' => true,
			'statementTerms' => 'true',
			'statementPayment' => 'yes',
			'unrelated' => true,
		];
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));

		$ticked = $this->host($request)->callTicked();

		$this->assertSame(['statementRead', 'statementTerms'], $ticked);
	}//end testTickedKeepsOnlyTrueStatements()

	/**
	 * Nothing set means nothing ticked.
	 *
	 * @return void
	 */
	public function testTickedIsEmptyWithoutParameters(): void {
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturn(null);

		$this->assertSame([], $this->host($request)->callTicked());
	}//end testTickedIsEmptyWithoutParameters()
}//end class
