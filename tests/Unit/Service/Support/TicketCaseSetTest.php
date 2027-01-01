<?php

/**
 * Behavioural tests for the TicketCaseSet trait.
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

use InvalidArgumentException;
use OCA\Pipelinq\Service\Support\TicketCaseSet;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * A contact moment is filed on a case once, and its primary case is one of them.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\TicketCaseSet::class)]
class TicketCaseSetTest extends TestCase {

	/**
	 * Check a payload through the trait.
	 *
	 * @param array<string, mixed> $payload The ticket payload.
	 *
	 * @return void
	 */
	private function check(array $payload): void {
		$host = new class {
			use TicketCaseSet;

			/**
			 * Check the payload's case set.
			 *
			 * @param array<string, mixed> $payload The ticket payload.
			 *
			 * @return void
			 */
			public function run(array $payload): void {
				$this->assertCaseSet(payload: $payload);
			}
		};

		$host->run(payload: $payload);
	}//end check()

	/**
	 * A payload without case references, or with an empty list, passes.
	 *
	 * @return void
	 */
	public function testAPayloadWithoutCaseReferencesPasses(): void {
		$this->check(payload: ['primaryCaseReference' => 'ZAAK-9']);
		$this->check(payload: ['caseReferences' => []]);
		$this->check(payload: ['caseReferences' => 'ZAAK-1']);

		$this->addToAssertionCount(count: 3);
	}//end testAPayloadWithoutCaseReferencesPasses()

	/**
	 * Distinct references pass, blanks are skipped, and the primary is one of them.
	 *
	 * @return void
	 */
	public function testDistinctReferencesWithAMemberPrimaryPass(): void {
		$this->check(payload: ['caseReferences' => ['ZAAK-1', ' ', 'ZAAK-2'], 'primaryCaseReference' => ' ZAAK-2 ']);

		$this->addToAssertionCount(count: 1);
	}//end testDistinctReferencesWithAMemberPrimaryPass()

	/**
	 * A reference filed twice, even once padded with spaces, is refused by name.
	 *
	 * @return void
	 */
	public function testARepeatedReferenceIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'caseReferences already holds ZAAK-1');

		$this->check(payload: ['caseReferences' => ['ZAAK-1', 'ZAAK-2', ' ZAAK-1']]);
	}//end testARepeatedReferenceIsRefused()

	/**
	 * A primary case outside the set is refused by name.
	 *
	 * @return void
	 */
	public function testAPrimaryOutsideTheSetIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'primaryCaseReference ZAAK-3 is not one of the cases');

		$this->check(payload: ['caseReferences' => ['ZAAK-1', 'ZAAK-2'], 'primaryCaseReference' => 'ZAAK-3']);
	}//end testAPrimaryOutsideTheSetIsRefused()
}//end class
