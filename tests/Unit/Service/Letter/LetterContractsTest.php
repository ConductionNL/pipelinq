<?php

/**
 * Unit tests for the split filinq letter contracts.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Letter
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

namespace OCA\Pipelinq\Tests\Unit\Service\Letter;

use OCA\Pipelinq\Kernel\Contracts\FilinqLetterAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\LetterRenderIntoInterface;
use OCA\Pipelinq\Kernel\Contracts\LetterTemplateLookupInterface;
use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The narrow letter contracts carry their own methods, and the adapter still satisfies all of them.
 */
class LetterContractsTest extends TestCase {

	/**
	 * Template lookup answers for a template and for whether filinq is there.
	 *
	 * @return void
	 */
	public function testTheLookupContractHasTheTemplateAndAvailabilityMethods(): void {
		$methods = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(LetterTemplateLookupInterface::class))->getMethods());
		sort($methods);

		$this->assertSame(expected: ['findTemplate', 'unavailableReason'], actual: $methods);
	}//end testTheLookupContractHasTheTemplateAndAvailabilityMethods()

	/**
	 * Render-into has the one method that files a copy.
	 *
	 * @return void
	 */
	public function testTheRenderIntoContractHasOneMethod(): void {
		$methods = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(LetterRenderIntoInterface::class))->getMethods());

		$this->assertSame(expected: ['renderInto'], actual: $methods);
	}//end testTheRenderIntoContractHasOneMethod()

	/**
	 * The adapter and the full contract still offer every method, through the narrow ones.
	 *
	 * @return void
	 */
	public function testTheAdapterAndFullContractSatisfyTheNarrowOnes(): void {
		$this->assertTrue(is_subclass_of(FilinqLetterAdapterInterface::class, LetterTemplateLookupInterface::class));
		$this->assertTrue(is_subclass_of(FilinqLetterAdapterInterface::class, LetterRenderIntoInterface::class));
		$this->assertTrue(is_subclass_of(FilinqLetterAdapter::class, LetterTemplateLookupInterface::class));
		$this->assertTrue(is_subclass_of(FilinqLetterAdapter::class, LetterRenderIntoInterface::class));
		$all = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(FilinqLetterAdapterInterface::class))->getMethods());
		sort($all);
		$this->assertSame(expected: ['findTemplate', 'listTemplates', 'preview', 'render', 'renderInto', 'unavailableReason'], actual: $all);
	}//end testTheAdapterAndFullContractSatisfyTheNarrowOnes()
}//end class
