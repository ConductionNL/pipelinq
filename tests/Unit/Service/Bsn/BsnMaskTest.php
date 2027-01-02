<?php

/**
 * Unit tests for BsnMask.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Bsn
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Bsn;

use OCA\Pipelinq\Service\Bsn\BsnMask;
use OCA\Pipelinq\Service\BsnValidationService;
use PHPUnit\Framework\TestCase;

/**
 * Tests the masked form of a BSN.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */
class BsnMaskTest extends TestCase {

	/**
	 * A full BSN shows characters 4 to 7 between stars.
	 *
	 * @return void
	 */
	public function testAFullBsnShowsCharactersFourToSeven(): void {
		self::assertSame(expected: '***4567*', actual: BsnMask::of(bsnInput: '123456782'));
		self::assertSame(expected: '***5678*', actual: BsnMask::of(bsnInput: '123567892'));
	}//end testAFullBsnShowsCharactersFourToSeven()

	/**
	 * An empty input gives an empty mask and a short one only stars.
	 *
	 * @return void
	 */
	public function testEmptyAndShortInputsRevealNothing(): void {
		self::assertSame(expected: '', actual: BsnMask::of(bsnInput: ''));
		self::assertSame(expected: '**', actual: BsnMask::of(bsnInput: '12'));
		self::assertSame(expected: '****', actual: BsnMask::of(bsnInput: '1234'));
		self::assertSame(expected: '***45*', actual: BsnMask::of(bsnInput: '12345'));
	}//end testEmptyAndShortInputsRevealNothing()

	/**
	 * The validation service's mask gives the same form.
	 *
	 * @return void
	 */
	public function testTheValidationServiceMaskGivesTheSameForm(): void {
		self::assertSame(expected: BsnMask::of(bsnInput: '123456782'), actual: BsnValidationService::mask('123456782'));
	}//end testTheValidationServiceMaskGivesTheSameForm()
}//end class
