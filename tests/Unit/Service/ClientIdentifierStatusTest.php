<?php

/**
 * Tests for ClientIdentifierStatus: the outcomes of a register check of a client's number.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/specs/client-registry-numbers/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ClientIdentifierChecks;
use OCA\Pipelinq\Service\ClientIdentifierStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/specs/client-registry-numbers/spec.md
 */
#[CoversClass(ClientIdentifierStatus::class)]
class ClientIdentifierStatusTest extends TestCase {

	/**
	 * The four outcomes keep the values that are stored on a client.
	 *
	 * @return void
	 */
	public function testTheOutcomesKeepTheirStoredValues(): void {
		$this->assertSame(expected: 'unchecked', actual: ClientIdentifierStatus::UNCHECKED);
		$this->assertSame(expected: 'valid', actual: ClientIdentifierStatus::VALID);
		$this->assertSame(expected: 'invalid', actual: ClientIdentifierStatus::INVALID);
		$this->assertSame(expected: 'unavailable', actual: ClientIdentifierStatus::UNAVAILABLE);
	}//end testTheOutcomesKeepTheirStoredValues()

	/**
	 * The constants of the combining class answer the same as the outcomes.
	 *
	 * @return void
	 */
	public function testTheCheckingClassNamesTheSameOutcomes(): void {
		$this->assertSame(expected: ClientIdentifierStatus::UNCHECKED, actual: ClientIdentifierChecks::STATUS_UNCHECKED);
		$this->assertSame(expected: ClientIdentifierStatus::VALID, actual: ClientIdentifierChecks::STATUS_VALID);
		$this->assertSame(expected: ClientIdentifierStatus::INVALID, actual: ClientIdentifierChecks::STATUS_INVALID);
		$this->assertSame(expected: ClientIdentifierStatus::UNAVAILABLE, actual: ClientIdentifierChecks::STATUS_UNAVAILABLE);
	}//end testTheCheckingClassNamesTheSameOutcomes()
}//end class
