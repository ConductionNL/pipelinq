<?php

/**
 * Unit tests for BsnHash.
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

use OCA\Pipelinq\Service\BsnHash;
use OCA\Pipelinq\Service\BsnValidationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A hashed BSN is a stable SHA-256 digest, so it can be an index key without keeping the number.
 */
#[CoversClass(BsnHash::class)]
#[UsesClass(BsnValidationService::class)]
class BsnHashTest extends TestCase {

	/**
	 * The digest is the 64-character SHA-256 of the input, the same every time.
	 *
	 * @return void
	 */
	public function testTheDigestIsTheSha256OfTheInput(): void {
		$this->assertSame(expected: hash('sha256', '123456782'), actual: BsnHash::of(bsnInput: '123456782'));
		$this->assertSame(expected: 64, actual: strlen(BsnHash::of(bsnInput: '123456782')));
		$this->assertSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnHash::of(bsnInput: '123456782'));
	}//end testTheDigestIsTheSha256OfTheInput()

	/**
	 * Two different BSNs give different digests.
	 *
	 * @return void
	 */
	public function testDifferentBsnsGiveDifferentDigests(): void {
		$this->assertNotSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnHash::of(bsnInput: '111222333'));
	}//end testDifferentBsnsGiveDifferentDigests()

	/**
	 * The validation service still answers with the same digest.
	 *
	 * @return void
	 */
	public function testTheValidationServiceHashesTheSame(): void {
		$this->assertSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnValidationService::hash('123456782'));
	}//end testTheValidationServiceHashesTheSame()
}//end class
