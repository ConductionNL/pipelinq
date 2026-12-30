<?php

/**
 * Coverage tests for QuoteSigningRequester::numberOf.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteSigningRequester;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Coverage tests for QuoteSigningRequester::numberOf.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteSigningRequester::class)]
class QuoteSigningRequesterCoverageTest extends TestCase {
	/**
	 * A quote without a number is named by its trimmed title; a number wins over the title.
	 *
	 * @return void
	 */
	public function testNumberFallsBackToTitle(): void {
		$this->assertSame('Zaalhuur', QuoteSigningRequester::numberOf(['number' => ' ', 'title' => ' Zaalhuur ']));
		$this->assertSame('OFF-1', QuoteSigningRequester::numberOf(['number' => 'OFF-1', 'title' => 'Zaalhuur']));
		$this->assertSame('', QuoteSigningRequester::numberOf([]));
	}//end testNumberFallsBackToTitle()
}//end class
