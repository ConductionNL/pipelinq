<?php

/**
 * An IL10N that answers the source text with its parameters filled in, so a
 * test reads the English key a refusal is written in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude test support: no requirement owns a stand-in translator
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Support;

use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Builds the source-text translator.
 *
 * @spec exclude test support: no requirement owns a stand-in translator
 */
final class SourceL10n {
	/**
	 * The translator for a test.
	 *
	 * @param TestCase $test The test that owns the mock.
	 *
	 * @return IL10N The translator.
	 */
	public static function for(TestCase $test): IL10N {
		$l10n = (new \PHPUnit\Framework\MockObject\MockBuilder($test, IL10N::class))->getMock();
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => vsprintf($text, (array)$parameters)
		);

		return $l10n;
	}//end for()
}//end class
