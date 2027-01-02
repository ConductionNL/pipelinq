<?php

/**
 * Unit tests for BsnMask.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BsnMask;
use OCA\Pipelinq\Service\BsnValidationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A masked BSN shows only its middle digits, whatever the input length.
 */
#[CoversClass(BsnMask::class)]
#[UsesClass(BsnValidationService::class)]
class BsnMaskTest extends TestCase {

	/**
	 * Nine digits keep the four in the middle.
	 *
	 * @return void
	 */
	public function testANineDigitBsnKeepsItsMiddleFour(): void {
		$this->assertSame(expected: '***4567*', actual: BsnMask::of(bsnInput: '123456782'));
		$this->assertSame(expected: '***5678*', actual: BsnMask::of(bsnInput: '123567892'));
	}//end testANineDigitBsnKeepsItsMiddleFour()

	/**
	 * A short input is starred out completely and an empty one stays empty.
	 *
	 * @return void
	 */
	public function testAShortInputIsFullyStarredAndEmptyStaysEmpty(): void {
		$this->assertSame(expected: '**', actual: BsnMask::of(bsnInput: '12'));
		$this->assertSame(expected: '', actual: BsnMask::of(bsnInput: ''));
	}//end testAShortInputIsFullyStarredAndEmptyStaysEmpty()

	/**
	 * The validation service still answers with the same mask.
	 *
	 * @return void
	 */
	public function testTheValidationServiceMasksTheSame(): void {
		$this->assertSame(expected: BsnMask::of(bsnInput: '123456782'), actual: BsnValidationService::mask('123456782'));
	}//end testTheValidationServiceMasksTheSame()
}//end class
