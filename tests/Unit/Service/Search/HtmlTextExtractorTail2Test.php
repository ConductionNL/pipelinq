<?php

/**
 * Tail tests for HtmlTextExtractor: the defensive helpers the public path never feeds odd input.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Search
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Search;

use DOMText;
use OCA\Pipelinq\Service\Search\HtmlTextExtractor;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The private helpers called directly: the selector grammar keeps quotes and empty steps
 * out, and the DOM only hands elements and valid UTF-8, so these branches need reflection.
 */
#[CoversClass(\OCA\Pipelinq\Service\Search\HtmlTextExtractor::class)]
final class HtmlTextExtractorTail2Test extends TestCase {

	/**
	 * Call a private method.
	 *
	 * @param string $method The method.
	 * @param mixed  $arg    Its one named argument's value.
	 * @param string $name   Its one argument's name.
	 *
	 * @return mixed
	 */
	private function call(string $method, mixed $arg, string $name): mixed {
		return (new ReflectionMethod(HtmlTextExtractor::class, $method))->invoke(new HtmlTextExtractor(), ...[$name => $arg]);
	}//end call()

	/**
	 * An empty step is refused.
	 *
	 * @return void
	 */
	public function testEmptyStepIsRefused(): void {
		$this->assertNull($this->call('step', '', 'part'));
		$this->assertSame('div', $this->call('step', 'DIV', 'part'));
	}//end testEmptyStepIsRefused()

	/**
	 * A value with a double quote becomes an XPath concat().
	 *
	 * @return void
	 */
	public function testQuotedLiteralBecomesConcat(): void {
		$this->assertSame("concat('a', '\"', 'b')", $this->call('literal', 'a"b', 'value'));
		$this->assertSame('"ab"', $this->call('literal', 'ab', 'value'));
	}//end testQuotedLiteralBecomesConcat()

	/**
	 * A text node yields its collapsed text; something without text yields nothing.
	 *
	 * @return void
	 */
	public function testNonElementNodes(): void {
		$this->assertSame('a b', $this->call('textOf', new DOMText("  a \n\t b "), 'node'));
		$this->assertSame('', $this->call('textOf', 'not a node', 'node'));
		$this->assertSame('', $this->call('textOf', new \stdClass(), 'node'));
	}//end testNonElementNodes()

	/**
	 * Invalid UTF-8 makes the /u pattern fail, and the value is kept, only trimmed.
	 *
	 * @return void
	 */
	public function testInvalidUtf8IsKeptAsIs(): void {
		$this->assertSame("a\xff  b", $this->call('collapse', "  a\xff  b ", 'value'));
	}//end testInvalidUtf8IsKeptAsIs()
}//end class
