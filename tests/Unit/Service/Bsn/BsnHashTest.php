<?php

/**
 * Unit tests for BsnHash.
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

use OCA\Pipelinq\Service\Bsn\BsnHash;
use OCA\Pipelinq\Service\BsnValidationService;
use PHPUnit\Framework\TestCase;

/**
 * Tests the SHA-256 digest a BSN is stored under.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */
class BsnHashTest extends TestCase {

	/**
	 * The digest is the hex SHA-256 of the input.
	 *
	 * @return void
	 */
	public function testTheDigestIsTheHexSha256OfTheInput(): void {
		self::assertSame(expected: hash('sha256', '123456782'), actual: BsnHash::of(bsnInput: '123456782'));
		self::assertSame(expected: 64, actual: strlen(BsnHash::of(bsnInput: '123456782')));
	}//end testTheDigestIsTheHexSha256OfTheInput()

	/**
	 * The same BSN gives the same digest and another BSN another one.
	 *
	 * @return void
	 */
	public function testTheDigestIsDeterministicAndDistinguishesBsns(): void {
		self::assertSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnHash::of(bsnInput: '123456782'));
		self::assertNotSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnHash::of(bsnInput: '111222333'));
	}//end testTheDigestIsDeterministicAndDistinguishesBsns()

	/**
	 * The validation service's hash gives the same digest, so stored hashes still match.
	 *
	 * @return void
	 */
	public function testTheValidationServiceHashGivesTheSameDigest(): void {
		self::assertSame(expected: BsnHash::of(bsnInput: '123456782'), actual: BsnValidationService::hash('123456782'));
	}//end testTheValidationServiceHashGivesTheSameDigest()
}//end class
