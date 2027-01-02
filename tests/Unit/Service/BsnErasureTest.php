<?php

/**
 * Tests for BsnErasure.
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
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Service\BsnErasure;
use PHPUnit\Framework\TestCase;

/**
 * An approved erasure deletes the person and opt-out rows and pseudonymises the audit trail.
 */
class BsnErasureTest extends TestCase {
	private const BSN = '123456782';

	/**
	 * Every step runs once for the BSN, the audit step last, and the counts come back.
	 *
	 * @return void
	 */
	public function testErasureDeletesPersonAndOptOutThenPseudonymisesTheAudit(): void {
		$calls = [];
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->expects(self::once())->method('erase')->with(self::BSN)->willReturnCallback(
			function () use (&$calls): int {
				$calls[] = 'persons';
				return 2;
			}
		);
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$optOuts->expects(self::once())->method('erase')->with(self::BSN)->willReturnCallback(
			function () use (&$calls): int {
				$calls[] = 'optOuts';
				return 1;
			}
		);
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->expects(self::once())->method('pseudonymise')->with(self::BSN)->willReturnCallback(
			function () use (&$calls): int {
				$calls[] = 'audit';
				return 7;
			}
		);

		$result = (new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit))->erase(rawBsn: self::BSN);

		self::assertSame(['persons' => 2, 'optOuts' => 1, 'auditRecords' => 7], $result);
		self::assertSame(['persons', 'optOuts', 'audit'], $calls);
	}//end testErasureDeletesPersonAndOptOutThenPseudonymisesTheAudit()

	/**
	 * A failed delete stops the erasure before the audit trail is pseudonymised.
	 *
	 * @return void
	 */
	public function testAFailedDeleteLeavesTheAuditTrailAsItWas(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->method('erase')->willThrowException(new \RuntimeException('locked'));
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->expects(self::never())->method('pseudonymise');

		$this->expectException(\RuntimeException::class);

		(new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit))->erase(rawBsn: self::BSN);
	}//end testAFailedDeleteLeavesTheAuditTrailAsItWas()

	/**
	 * Without a pseudonym secret the erasure is refused before any row is deleted.
	 *
	 * @return void
	 */
	public function testAMissingPseudonymSecretRefusesTheErasureBeforeAnyDelete(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->expects(self::never())->method('erase');
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$optOuts->expects(self::never())->method('erase');
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->method('assertPseudonymisable')->willThrowException(new \RuntimeException('set brp.pseudonym_secret'));
		$audit->expects(self::never())->method('pseudonymise');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('brp.pseudonym_secret');

		(new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit))->erase(rawBsn: self::BSN);
	}//end testAMissingPseudonymSecretRefusesTheErasureBeforeAnyDelete()
}//end class
