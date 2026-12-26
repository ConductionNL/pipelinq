<?php

/**
 * Unit tests for the TicketCaseSet trait: a case reference is filed once and the primary is one of them.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support trait of the ticket work, the ticket specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use InvalidArgumentException;
use OCA\Pipelinq\Service\Support\TicketCaseSet;
use PHPUnit\Framework\TestCase;

/**
 * The case-set rules of a contact moment.
 */
class TicketCaseSetTest extends TestCase {

	/**
	 * A host exposing the trait's check.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class () {
			use TicketCaseSet;

			public function check(array $payload): void {
				$this->assertCaseSet(payload: $payload);
			}
		};
	}

	public function testNoCaseReferencesPasses(): void {
		$this->host()->check(['primaryCaseReference' => 'anything']);
		$this->host()->check(['caseReferences' => []]);
		$this->addToAssertionCount(1);
	}

	public function testDistinctReferencesWithPrimaryInSetPass(): void {
		$this->host()->check(['caseReferences' => ['A-1', ' B-2 ', ''], 'primaryCaseReference' => 'B-2']);
		$this->addToAssertionCount(1);
	}

	public function testDuplicateReferenceIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('caseReferences already holds A-1');
		$this->host()->check(['caseReferences' => ['A-1', 'B-2', ' A-1']]);
	}

	public function testPrimaryOutsideTheSetIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('primaryCaseReference C-3 is not one of');
		$this->host()->check(['caseReferences' => ['A-1'], 'primaryCaseReference' => 'C-3']);
	}

	public function testEmptyPrimaryIsNotChecked(): void {
		$this->host()->check(['caseReferences' => ['A-1'], 'primaryCaseReference' => '  ']);
		$this->addToAssertionCount(1);
	}
}
